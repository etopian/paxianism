<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Track;
use Illuminate\Console\Command;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;

/**
 * Re-keys the audio files into their stream-key directories.
 *
 * WHY THIS EXISTS
 * ---------------
 * The audio used to be stored as `audio/<random 40 chars>.<ext>` --
 * one flat directory, one random name per file. The stream-key
 * layout is `audio/<stream key>/audio.<ext>`: the file's address on
 * the disk matches its address on the web (`/audiofile/<key>/...`),
 * so the nginx `secure_link` location can hand the bytes over
 * DIRECTLY (sendfile, range requests) and php-fpm is out of the
 * delivery path for every stream.
 *
 * The layout and the stream key move TOGETHER on purpose: when the
 * key is rotated (a public-to-private flip, a persona block) the
 * fresh key names a FRESH directory -- the new bytes go there, the
 * old directory dies with the old key. No stale content ever sits
 * under a live address.
 *
 * SAFETY
 * ------
 * The move is locate -> copy -> verify -> update column -> delete,
 * in that order: a failed copy or a size mismatch leaves the
 * ORIGINAL in place and the column untouched, so a half-run of the
 * command leaves the app pointing at a file that still exists.
 * The command is idempotent: tracks already in the layout are
 * skipped, so re-running it only moves what is left.
 *
 * The waveform peaks are NOT moved: they are keyed by track id
 * (`audio/<track id>/peaks.json`) and are only ever served through
 * PHP (`/audio/{slug}/peaks`), so their location does not affect
 * delivery. Renaming them would churn every `waveform_path` column
 * for no gain.
 *
 * USAGE
 * -----
 *   php artisan tracks:rekey-audio-dirs            # dry run
 *   php artisan tracks:rekey-audio-dirs --execute  # do it
 */
class RekeyAudioDirectories extends Command
{
    protected $signature = 'tracks:rekey-audio-dirs
        {--execute : Actually move the files. Without it the command only reports what it would do.}';

    protected $description = 'Move track audio into its stream-key directory (audio/<key>/audio.<ext>).';

    public function handle(): int
    {
        $execute = (bool) $this->option('execute');

        // Every track -- including the ones that are still being
        // processed or belong to a blocked persona (both global
        // scopes hide them).
        $tracks = Track::withoutGlobalScopes()->orderBy('id')->get();

        if ($tracks->isEmpty()) {
            $this->info('No tracks in the database.');

            return self::SUCCESS;
        }

        $public = Storage::disk('public');
        $private = Storage::disk('tracks');

        $this->line(sprintf(
            'Checking %d track(s)%s…',
            $tracks->count(),
            $execute ? '' : ' (dry run)',
        ));

        $moved = 0;
        $skipped = 0;
        $failed = 0;

        foreach ($tracks as $track) {
            $result = $this->rekey($track, $public, $private, $execute);

            match ($result) {
                'moved' => $moved++,
                'skipped' => $skipped++,
                default => $failed++,
            };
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
     * Re-key ONE track's audio file.
     *
     * @return string 'moved' | 'skipped' | 'failed'
     */
    private function rekey(
        Track $track,
        Filesystem $public,
        Filesystem $private,
        bool $execute,
    ): string {
        $currentPath = $track->audio_path;

        if ($currentPath === '') {
            // The row has no audio at all (see `tracks:check-audio`).
            return 'skipped';
        }

        $streamKey = (string) $track->stream_key;
        if ($streamKey === '') {
            $this->error(sprintf('  track #%d — no stream key; nothing was changed.', $track->id));

            return 'failed';
        }

        // The target path derives the extension from the CURRENT file
        // (what the artist uploaded is what the artist keeps) and
        // falls back to the stored MIME when the old name has none.
        $currentExtension = strtolower(pathinfo($currentPath, PATHINFO_EXTENSION));
        if ($currentExtension === '' || preg_match('/^[a-z0-9]{1,8}$/', $currentExtension) !== 1) {
            $currentExtension = Track::extensionForMime((string) $track->mime_type);
        }
        $targetPath = sprintf('audio/%s/audio.%s', $streamKey, $currentExtension);

        if ($currentPath === $targetPath) {
            // Already in the layout (every upload since the change).
            return 'skipped';
        }

        // The file lives on the private disk (new uploads) or the
        // public one (the legacy rows that predate the private-disk
        // move -- `tracks:migrate-audio-to-private` handles those
        // too, but a rekey run should not leave them behind).
        $sourceDisk = null;
        foreach (['tracks' => $private, 'public' => $public] as $diskName => $disk) {
            if ($disk->exists($currentPath)) {
                $sourceDisk = $disk;
                break;
            }
        }

        if ($sourceDisk === null) {
            $this->error(sprintf('  %s — missing on both disks; nothing was changed.', $currentPath));

            return 'failed';
        }

        $sourceSize = (int) $sourceDisk->size($currentPath);

        if ($private->exists($targetPath)) {
            if ((int) $private->size($targetPath) === $sourceSize) {
                // A copy left behind by an earlier run that crashed
                // between the copy and the column update. The copy is
                // verified -- adopt it: repoint the column, retire the
                // original, done.
                if ($execute) {
                    $track->forceFill(['audio_path' => $targetPath])->saveQuietly();
                    $sourceDisk->delete($currentPath);
                }

                return 'moved';
            }

            $this->error(sprintf(
                '  %s — target %s already exists with a different size; nothing was changed.',
                $currentPath,
                $targetPath,
            ));

            return 'failed';
        }

        if (! $execute) {
            $this->line(sprintf('  %s → %s', $currentPath, $targetPath));

            return 'moved';
        }

        // 1. copy.  2. verify the size.  3. repoint the column.  4.
        // delete the original. A failure anywhere in the first three
        // leaves the original and the column untouched. The source
        // disk may be the PUBLIC one (the legacy rows): the copy is
        // written by hand (a read stream put on the target disk)
        // instead of `Filesystem::copy`, which only copies WITHIN
        // one disk.
        $copied = $private->put($targetPath, $sourceDisk->readStream($currentPath));

        if (! $copied || (int) $private->size($targetPath) !== $sourceSize) {
            // Clean up the partial copy so a retry starts clean; the
            // original is still in place, so nothing is lost. (Reaching
            // here means the file IS there -- a failed put left
            // nothing, and a size mismatch means a full or partial
            // write landed.)
            $private->delete($targetPath);
            $this->error(sprintf('  %s — copy failed; nothing was changed.', $currentPath));

            return 'failed';
        }

        $track->forceFill(['audio_path' => $targetPath])->saveQuietly();

        $sourceDisk->delete($currentPath);

        return 'moved';
    }
}
