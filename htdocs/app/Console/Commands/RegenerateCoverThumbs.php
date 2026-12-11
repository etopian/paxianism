<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Track;
use App\Support\CoverThumbs;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Rebuild the cover DERIVATIVES of every track -- the 512x512
 * thumbnail AND the 1024x1024 large variant.
 *
 * The thumbnail is the SQUARE derivative the card-sized artwork
 * surfaces render (`App\Support\CoverThumbs`). It used to be
 * "fitted" (the source's aspect ratio was kept: a 512x340 thumb
 * for a landscape cover), which left a NON-SQUARE picture in the
 * square frame of the track card -- the artwork was cropped again
 * on the screen, and a cover that was not square looked stretched.
 * The thumb is now a square crop, but the files that were written
 * before that change are still the old shape.
 *
 * The LARGE variant is the one the cover lightbox shows (the
 * overlay blows the picture up to the size of the screen). The
 * tracks whose covers were stored before it existed have no such
 * file -- the lightbox falls back to the full cover until this
 * command has built it.
 *
 * This command re-derives them from the stored cover (the cover is
 * the source of truth; a derivative's path is derived from the
 * cover's path, so nothing else has to be touched).
 *
 * Usage
 * -----
 *   php artisan covers:regenerate-thumbs
 *   php artisan covers:regenerate-thumbs --dry-run
 *   php artisan covers:regenerate-thumbs --only=square      # only the non-square thumbs
 *
 * The command NEVER deletes anything: it writes the derivative at
 * its own path (so an old file is replaced) and updates the
 * track's `cover_thumb_path` / `cover_large_path`. A track whose
 * cover is gone from the disk is reported and skipped.
 */
class RegenerateCoverThumbs extends Command
{
    protected $signature = 'covers:regenerate-thumbs
        {--dry-run : Report what would be rebuilt without writing anything.}
        {--only= : Only rebuild the thumbnails that are not square yet (pass "square").}';

    protected $description = 'Rebuild the square cover derivatives (512px thumbnail, 1024px large variant) of every track.';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        // The option has NO default value on purpose: `--only=square`
        // in a Laravel signature means "the default value is square",
        // and the command would then skip every square thumbnail --
        // and every thumbnail it had just rebuilt.
        $onlySquare = $this->option('only') === 'square';

        $tracks = Track::query()
            ->whereNotNull('cover_image_path')
            ->orderBy('id')
            ->get();

        if ($tracks->isEmpty()) {
            $this->info('No track has a cover.');

            return self::SUCCESS;
        }

        $rebuilt = 0;
        $skipped = 0;
        $failed = 0;
        $largeBuilt = 0;

        foreach ($tracks as $track) {
            $coverPath = (string) $track->cover_image_path;

            if (! Storage::disk('public')->exists($coverPath)) {
                $skipped++;
                $this->warn("Track {$track->id}: the cover file is missing ({$coverPath}).");

                continue;
            }

            $thumbPath = CoverThumbs::pathForCover($coverPath);

            if ($onlySquare && $this->thumbIsSquare($thumbPath)) {
                $skipped++;

                continue;
            }

            // The LARGE variant (the lightbox's picture): it is
            // built when it is not there yet. An existing one is
            // left alone -- it was written by the same code, so it
            // is already the right shape.
            $largePath = CoverThumbs::largePathForCover($coverPath);
            $largeExists = $largePath !== null && Storage::disk('public')->exists($largePath);

            if ($dryRun) {
                $rebuilt++;
                $this->line("Track {$track->id}: would rebuild {$thumbPath} from {$coverPath}.");

                if (! $largeExists) {
                    $largeBuilt++;
                    $this->line("Track {$track->id}: would build {$largePath}.");
                }

                continue;
            }

            $newPath = CoverThumbs::generate($coverPath);

            if ($newPath === null) {
                $failed++;
                $this->error("Track {$track->id}: the thumbnail could not be generated.");

                continue;
            }

            // The path is derived from the cover's path, so it is
            // the same one the track already carries -- but a track
            // whose column was never filled (an old row) gets it
            // here.
            if ($track->cover_thumb_path !== $newPath) {
                $track->forceFill(['cover_thumb_path' => $newPath])->save();
            }

            $rebuilt++;
            $this->line("Track {$track->id}: rebuilt {$newPath}.");

            if (! $largeExists) {
                $newLargePath = CoverThumbs::generateLarge($coverPath);

                if ($newLargePath === null) {
                    $failed++;
                    $this->error("Track {$track->id}: the large variant could not be generated.");

                    continue;
                }

                $track->forceFill(['cover_large_path' => $newLargePath])->save();
                $largeBuilt++;
                $this->line("Track {$track->id}: built {$newLargePath}.");
            }
        }

        $this->newLine();
        $this->info(sprintf(
            '%d rebuilt, %d large variants built, %d skipped, %d failed (%d tracks with a cover).',
            $rebuilt,
            $largeBuilt,
            $skipped,
            $failed,
            $tracks->count(),
        ));

        if ($dryRun) {
            $this->comment('Dry run: nothing was written.');
        }

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }

    /**
     * Whether the thumbnail on the disk is already a square.
     */
    private function thumbIsSquare(?string $thumbPath): bool
    {
        if ($thumbPath === null || ! Storage::disk('public')->exists($thumbPath)) {
            return false;
        }

        $size = @getimagesize(Storage::disk('public')->path($thumbPath));

        if ($size === false) {
            return false;
        }

        return $size[0] === $size[1];
    }
}
