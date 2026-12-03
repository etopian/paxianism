<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Track;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Walk every Track row and verify the audio / peaks / cover files
 * still exist on the public disk. Catches the case where the DB
 * says "this track exists" but the underlying file was lost (the
 * classic symptom: an "Audio unavailable" banner on a track page
 * that was working yesterday).
 *
 *   php artisan tracks:check-audio            # report only (default)
 *   php artisan tracks:check-audio --delete   # also delete orphan
 *                                             #   rows + their .json
 *                                             #   peaks (interactive
 *                                             #   unless --force)
 *   php artisan tracks:check-audio --delete --force
 *
 * The `--delete` flag is a safety net so you don't have to find and
 * re-upload 7 broken tracks by hand. The deletion is gated behind a
 * confirmation prompt (unless `--force`) so an accidental typo can't
 * wipe your library.
 *
 * The command NEVER touches other users' files and NEVER touches the
 * livewire-tmp/ scratch space — only the `public` disk under
 * `audio/`, `covers/`, and the per-track peaks JSON.
 */
class CheckAudioIntegrity extends Command
{
    protected $signature = 'tracks:check-audio
        {--delete : Delete orphan track rows and their files}
        {--force : Skip the confirmation prompt when --delete is set}';

    protected $description = 'Find tracks whose audio / peaks / cover files are missing on disk.';

    public function handle(): int
    {
        $delete = (bool) $this->option('delete');
        $force = (bool) $this->option('force');

        // Every track -- including the ones that are still being
        // processed (the `processed` global scope hides them).
        $tracks = Track::withoutGlobalScope('processed')->orderBy('id')->get();
        $total = $tracks->count();

        if ($total === 0) {
            $this->info('No tracks in the database.');

            return self::SUCCESS;
        }

        // The audio + peaks live on the private `tracks` disk; the
        // cover stays on the public disk.
        $audioDisk = Storage::disk('tracks');
        $publicDisk = Storage::disk('public');
        $orphans = [];

        $this->line(sprintf('Checking %d track(s) on disk "%s" (root: %s)…',
            $total,
            'tracks',
            $audioDisk->path(''),
        ));

        $rows = [];
        foreach ($tracks as $track) {
            // audio_path is non-nullable by schema; the orphan
            // condition is that the file it points at is gone.
            $audioOk = $audioDisk->exists($track->audio_path)
                // Tracks uploaded before the audio moved off the
                // public disk still live there until
                // `tracks:migrate-audio-to-private` has been run.
                || $publicDisk->exists($track->audio_path);
            $peaksOk = $track->waveform_path === null
                || $audioDisk->exists($track->waveform_path)
                || $publicDisk->exists($track->waveform_path);
            $coverOk = $track->cover_image_path === null || $publicDisk->exists($track->cover_image_path);

            $isOrphan = ! $audioOk;

            $username = $track->user->username;
            $rows[] = [
                'id' => $track->id,
                'title' => $track->title,
                'user' => $username !== '' ? $username : '?',
                'audio' => $this->cell($track->audio_path, $audioOk),
                'peaks' => $this->cell($track->waveform_path, $peaksOk),
                'cover' => $this->cell($track->cover_image_path, $coverOk),
            ];

            if ($isOrphan) {
                $orphans[] = $track;
            }
        }

        $this->table(
            ['ID', 'Title', 'User', 'Audio', 'Peaks', 'Cover'],
            $rows,
        );

        $this->newLine();
        if ($orphans === []) {
            $this->info('All tracks are intact. Nothing to do.');

            return self::SUCCESS;
        }

        $this->warn(sprintf(
            'Found %d orphan track(s) — their audio file is missing on disk. '
            .'Re-uploading is the only way to restore playback.',
            count($orphans),
        ));

        foreach ($orphans as $orphan) {
            $this->line(sprintf(
                '  #%d  %s  expected at: %s',
                $orphan->id,
                $orphan->title,
                $audioDisk->path($orphan->audio_path),
            ));
        }

        if (! $delete) {
            $this->newLine();
            $this->line('Re-run with --delete to remove these rows (and their peaks JSON).');
            $this->line('Or visit each track page in the browser, delete the track, and re-upload.');

            return self::SUCCESS;
        }

        if (! $force) {
            if (! $this->confirm(sprintf(
                'Delete %d orphan track row(s) and their peaks JSON? '
                .'Their audio file is already gone, so this is a DB-only cleanup.',
                count($orphans),
            ), false)) {
                $this->info('Aborted. No rows deleted.');

                return self::SUCCESS;
            }
        }

        $deleted = 0;
        foreach ($orphans as $orphan) {
            // Capture the peaks path before the row is gone. The audio
            // path is already known to be missing, so we don't try to
            // delete it. Cascade FKs take care of likes / comments /
            // reposts / listens, and Track::boot() decrements the
            // owner's tracks_count.
            $peaks = $orphan->waveform_path;
            $orphan->delete();
            if ($peaks !== null) {
                foreach (['tracks', 'public'] as $diskName) {
                    $disk = Storage::disk($diskName);

                    if ($disk->exists($peaks)) {
                        $disk->delete($peaks);
                    }
                }
            }
            $deleted++;
        }

        $this->info(sprintf(
            'Deleted %d orphan row(s). Re-run to confirm a clean bill of health.',
            $deleted,
        ));

        return self::SUCCESS;
    }

    private function cell(?string $path, bool $ok): string
    {
        if ($path === null) {
            return '-';
        }

        return $ok ? 'OK' : sprintf('MISSING (%s)', $path);
    }
}
