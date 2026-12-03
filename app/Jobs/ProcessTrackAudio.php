<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\Track;
use App\Support\PeakGenerator;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\Process\Exception\ProcessFailedException;
use Symfony\Component\Process\Process;

/**
 * Background processor for newly uploaded tracks.
 *
 * Runs on the default queue. Two things happen:
 *
 *  1. `ffprobe` extracts the audio's duration in milliseconds.
 *  2. `ffmpeg` decodes the audio to mono 16-bit LE PCM, which we bucket
 *     into peaks via `App\Support\PeakGenerator` and persist alongside
 *     the original audio file. WaveSurfer.js will load the resulting
 *     `peaks.json` in Phase 3.
 *
 * On any failure we throw — the queue worker will mark the job as failed
 * (visible in `php artisan queue:failed`). The track row remains in the
 * database with `duration_ms` and `waveform_path` still null; Phase 3's
 * track page surfaces that state and offers a retry button.
 *
 * We don't auto-retry inside the job (tries = 1) — the same upload
 * repeatedly hammering an unhelpful input just wastes queue time.
 */
class ProcessTrackAudio implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    /** No automatic retries — Phase 3 will provide a manual retry button. */
    public int $tries = 1;

    public function __construct(public int $trackId) {}

    public function handle(): void
    {
        // The `processed` global scope hides the tracks whose
        // waveform is not ready -- and this track is exactly one
        // of them (the job is what makes it ready). The scope is
        // dropped so the job can find it.
        $track = Track::withoutGlobalScope('processed')->find($this->trackId);

        // The track was deleted between upload and processing. Quietly exit
        // — nothing to do.
        if ($track === null) {
            return;
        }

        // The audio lives on the PRIVATE `tracks` disk (see
        // `config/filesystems.php`); the peaks are derived from it
        // and live next to it.
        $absolutePath = Storage::disk('tracks')->path($track->audio_path);

        if (! is_file($absolutePath)) {
            // Fallback for tracks uploaded before the audio moved
            // off the public disk -- `tracks:migrate-audio-to-private`
            // moves them over.
            $legacyPath = Storage::disk('public')->path($track->audio_path);

            if (! is_file($legacyPath)) {
                throw new RuntimeException(sprintf(
                    'Audio file not found on disk for track %d at path %s',
                    $track->id,
                    $track->audio_path,
                ));
            }

            $absolutePath = $legacyPath;
        }

        $durationMs = $this->probeDuration($absolutePath);
        $peaks = $this->generatePeaks($absolutePath);

        $peaksRelativePath = sprintf('audio/%d/peaks.json', $track->id);
        Storage::disk('tracks')->put(
            $peaksRelativePath,
            json_encode(
                [
                    'duration_ms' => $durationMs,
                    'bucket_count' => config('media.peaks.bucket_count'),
                    'peaks' => $peaks,
                ],
                JSON_THROW_ON_ERROR,
            ),
        );

        $track->forceFill([
            'duration_ms' => $durationMs,
            'waveform_path' => $peaksRelativePath,
        ])->save();
    }

    /**
     * Use ffprobe to read the container's reported duration. Returns null
     * if the binary is missing or returns unparseable output.
     */
    private function probeDuration(string $absolutePath): ?int
    {
        $binary = (string) config('media.ffmpeg.ffprobe_binary', 'ffprobe');

        $process = new Process([
            $binary,
            '-v', 'error',
            '-show_entries', 'format=duration',
            '-of', 'default=noprint_wrappers=1:nokey=1',
            $absolutePath,
        ]);

        try {
            $process->mustRun();
        } catch (ProcessFailedException) {
            return null;
        }

        $output = trim($process->getOutput());

        if ($output === '' || ! is_numeric($output)) {
            return null;
        }

        return (int) round(((float) $output) * 1000);
    }

    /**
     * Decode the audio to mono 16-bit LE PCM via ffmpeg and bucket into
     * peaks. Throws on ffmpeg failure — the caller lets the exception
     * bubble up to the queue.
     *
     * @return array<int, float>
     */
    private function generatePeaks(string $absolutePath): array
    {
        $binary = (string) config('media.ffmpeg.binary', 'ffmpeg');
        $bucketCount = (int) config('media.peaks.bucket_count', 512);
        $sampleRate = (int) config('media.peaks.sample_rate', 8000);

        $process = new Process([
            $binary,
            '-v', 'error',
            '-i', $absolutePath,
            '-ac', '1', // mono
            '-ar', (string) $sampleRate,
            '-f', 's16le',
            '-acodec', 'pcm_s16le',
            'pipe:1',
        ]);

        $process->mustRun();

        return PeakGenerator::fromPcmBytes($process->getOutput(), $bucketCount);
    }
}
