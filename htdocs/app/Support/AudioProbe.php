<?php

declare(strict_types=1);

namespace App\Support;

use Symfony\Component\Process\Exception\ProcessFailedException;
use Symfony\Component\Process\Process;

/**
 * Read the duration of an audio file with `ffprobe`.
 *
 * The binary path comes from `config/media.php`
 * (`MEDIA_FFPROBE_PATH`), so it can be pointed at a different
 * binary in a deployment.
 *
 * The helper lives outside the queue job because TWO places need
 * the duration of a file:
 *
 *  1. `App\Jobs\ProcessTrackAudio` -- it fills in the track's
 *     `duration_ms` and builds the waveform;
 *  2. the storage quota -- the upload guard has to know how long
 *     the incoming recording is BEFORE it is stored, otherwise an
 *     account could blow past its limit with a single long file.
 */
class AudioProbe
{
    /**
     * The duration of the audio file in milliseconds, or null when
     * it cannot be read: the binary is missing, the file is not
     * audio, or ffprobe returned something unparseable.
     *
     * A null is NOT an error the caller has to handle loudly -- it
     * means "the duration is unknown", and the callers treat that
     * as "don't know, so don't block".
     */
    public static function durationMs(string $absolutePath): ?int
    {
        if ($absolutePath === '' || ! is_file($absolutePath)) {
            return null;
        }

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
}
