<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Track;
use App\Support\CoverThumbs;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Rebuild the cover THUMBNAILS of every track.
 *
 * The thumbnail is the 512x512 SQUARE derivative the card-sized
 * artwork surfaces render (`App\Support\CoverThumbs`). It used to
 * be "fitted" (the source's aspect ratio was kept: a 512x340
 * thumb for a landscape cover), which left a NON-SQUARE picture in
 * the square frame of the track card -- the artwork was cropped
 * again on the screen, and a cover that was not square looked
 * stretched. The thumb is now a square crop, but the files that
 * were written before that change are still the old shape.
 *
 * This command re-derives them from the stored cover (the cover is
 * the source of truth; the thumb's path is derived from the cover's
 * path, so nothing else has to be touched).
 *
 * Usage
 * -----
 *   php artisan covers:regenerate-thumbs
 *   php artisan covers:regenerate-thumbs --dry-run
 *   php artisan covers:regenerate-thumbs --only=square      # only the non-square ones
 *
 * The command NEVER deletes anything: it writes the thumb next to
 * the old one (same path, so it is replaced) and updates the
 * track's `cover_thumb_path`. A track whose cover is gone from the
 * disk is reported and skipped.
 */
class RegenerateCoverThumbs extends Command
{
    protected $signature = 'covers:regenerate-thumbs
        {--dry-run : Report what would be rebuilt without writing anything.}
        {--only=square : Only rebuild the thumbnails that are not square yet.}';

    protected $description = 'Rebuild the square 512x512 cover thumbnails of every track.';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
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

            if ($dryRun) {
                $rebuilt++;
                $this->line("Track {$track->id}: would rebuild {$thumbPath} from {$coverPath}.");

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
        }

        $this->newLine();
        $this->info(sprintf(
            '%d rebuilt, %d skipped, %d failed (%d tracks with a cover).',
            $rebuilt,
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
