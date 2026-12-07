<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Track;
use Illuminate\Console\Command;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;

/**
 * Moves the track audio (and the waveform peaks derived from it)
 * off the public disk and onto the private `tracks` disk.
 *
 * WHY THIS EXISTS
 * ---------------
 * The audio used to be stored on the public disk, which the web
 * server serves directly (`public/storage` is a symlink into
 * `storage/app/public`). The file names are random 40-character
 * hashes, so the path is unguessable -- but "unguessable" is not
 * "access control": anybody who learns the path (a log line, a
 * backup, a screenshot) could download a PRIVATE track's audio
 * without going through the visibility check that
 * `AudioStreamController` enforces.
 *
 * The audio now lives on the private `tracks` disk and is only
 * reachable through the controller. This command moves the files
 * that were uploaded before that change.
 *
 * SAFETY
 * ------
 * The move is copy -> verify -> delete, in that order:
 *
 *   1. the file is copied to the private disk,
 *   2. the copy's size is compared with the original's,
 *   3. only then is the original removed.
 *
 * A failed copy or a size mismatch leaves the ORIGINAL IN PLACE and
 * aborts the move for that file -- the audio is never lost. The
 * command is idempotent: re-running it only moves what is left.
 *
 * USAGE
 * -----
 *   php artisan tracks:migrate-audio-to-private            # dry run
 *   php artisan tracks:migrate-audio-to-private --execute  # do it
 */
class MigrateAudioToPrivateDisk extends Command
{
    protected $signature = 'tracks:migrate-audio-to-private
        {--execute : Actually move the files. Without it the command only reports what it would do.}';

    protected $description = 'Move track audio + waveform peaks from the public disk to the private "tracks" disk.';

    public function handle(): int
    {
        $execute = (bool) $this->option('execute');

        // Every track -- including the ones that are still being
        // processed (the `processed` global scope hides them).
        $tracks = Track::withoutGlobalScope('processed')->withoutGlobalScope('persona_not_blocked')->orderBy('id')->get();

        if ($tracks->isEmpty()) {
            $this->info('No tracks in the database.');

            return self::SUCCESS;
        }

        $public = Storage::disk('public');
        $private = Storage::disk('tracks');

        $this->line(sprintf(
            'Checking %d track(s) — moving from "%s" to "%s"%s…',
            $tracks->count(),
            'public',
            'tracks',
            $execute ? '' : ' (dry run)',
        ));

        $moved = 0;
        $skipped = 0;
        $failed = 0;

        foreach ($tracks as $track) {
            foreach ($this->pathsFor($track) as $path) {
                $result = $this->move($public, $private, $path);

                match ($result) {
                    'moved' => $moved++,
                    'skipped' => $skipped++,
                    default => $failed++,
                };
            }
        }

        $this->newLine();
        $this->info(sprintf(
            '%s: %d file(s) %s, %d already in place, %d failed.',
            $execute ? 'Done' : 'Dry run',
            $moved,
            $execute ? 'moved' : 'would be moved',
            $skipped,
            $failed,
        ));

        if (! $execute && $moved > 0) {
            $this->line('Re-run with --execute to perform the move.');
        }

        if ($failed > 0) {
            $this->warn('Some files could not be moved. Their originals were left untouched.');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    /**
     * The storage paths of a track that live on the audio disk:
     * the audio file itself and the waveform peaks JSON.
     *
     * @return list<string>
     */
    private function pathsFor(Track $track): array
    {
        return array_values(array_filter([
            $track->audio_path,
            $track->waveform_path,
        ]));
    }

    /**
     * Move one file from the public disk to the private disk.
     *
     * @return string 'moved' | 'skipped' | 'failed'
     */
    private function move(
        Filesystem $public,
        Filesystem $private,
        string $path,
    ): string {
        $onPublic = $public->exists($path);

        if (! $onPublic) {
            // Nothing on the public disk: either the file was
            // already moved, or it is missing on both disks (a
            // pre-existing problem -- see `tracks:check-audio`).
            return 'skipped';
        }

        if ($private->exists($path)) {
            // The file is on both disks (a partially completed
            // earlier run). The private copy is authoritative, so
            // the public one is removed -- but only when the two
            // are byte-for-byte the same size. A mismatch means
            // one of them is corrupt: keep both and report it.
            if ((int) $public->size($path) !== (int) $private->size($path)) {
                $this->error(sprintf('  %s — exists on both disks with different sizes; nothing was changed.', $path));

                return 'failed';
            }

            if (! $this->option('execute')) {
                return 'moved';
            }

            $public->delete($path);

            return 'moved';
        }

        if (! $this->option('execute')) {
            // Dry run: report only. The real run below copies the
            // file, verifies its size and only then removes the
            // original -- a dry run must not touch a single byte.
            return 'moved';
        }

        $sourceSize = (int) $public->size($path);

        $copied = $private->put(
            $path,
            (string) $public->get($path),
        );

        if ($copied === false) {
            $this->error(sprintf('  %s — copy failed, original left in place.', $path));

            return 'failed';
        }

        $copiedSize = (int) $private->size($path);

        if ($copiedSize !== $sourceSize) {
            // The copy is incomplete: remove it and leave the original
            // alone. The audio must never be lost.
            $private->delete($path);
            $this->error(sprintf('  %s — copy is %d bytes, expected %d; original left in place.', $path, $copiedSize, $sourceSize));

            return 'failed';
        }

        $public->delete($path);

        return 'moved';
    }
}
