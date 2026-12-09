<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\Drivers\Gd\Driver as GdDriver;
use Intervention\Image\Encoders\JpegEncoder;
use Intervention\Image\ImageManager;
use Throwable;

/**
 * Track cover THUMBNAILS.
 *
 * A thumbnail is a fitted, re-encoded JPEG derived from the stored
 * cover: same basename, one directory deeper (`covers/AbC12.jpg`
 * -> `covers/thumbs/AbC12.jpg`). "Fitted" means the image is scaled
 * to fit WITHIN the configured 512x512 box -- the width is capped
 * at 512 and the height follows the aspect ratio ("512x*") -- and
 * a source that is already SMALLER than the box is kept at its own
 * size: a thumbnail is never scaled up. The derivation is the whole
 * design: the thumb's lifetime is bound to the cover's, so
 * replacing or removing a cover finds the thumb from the cover path
 * ALONE -- the callers never have to remember a second column when
 * they delete files.
 *
 * Where it is used:
 *   - `App\Livewire\Tracks\Upload` (the initial upload) and
 *     `App\Livewire\Actions\UpdateTrack` (the edit modal's cropper)
 *     both generate the thumb right after the cover lands on the
 *     public disk;
 *   - `UpdateTrack` and `App\Livewire\Actions\DeleteTrack` delete
 *     the thumb with the cover (the old cover on a replacement, the
 *     current one on an explicit removal);
 *   - the card-sized Blade consumers (`x-track-card-cover`, the
 *     playlist row, the community track card) render the thumb via
 *     `Track::coverThumbUrl()` -- the track page hero and the
 *     og:image keep the FULL cover.
 *
 * Failure handling mirrors `ImageProcessor`: a thumbnail that
 * cannot be generated is logged and skipped -- the track keeps
 * `cover_thumb_path = null` and every consumer falls back to the
 * full cover. A broken GD or a corrupt image must never block the
 * cover itself.
 */
class CoverThumbs
{
    /**
     * The thumbnail path for a cover path (or null when there is
     * no cover). The extension is normalised to `.jpg` because the
     * encoder always writes JPEG.
     */
    public static function pathForCover(?string $coverPath): ?string
    {
        if ($coverPath === null || $coverPath === '') {
            return null;
        }

        $basename = pathinfo($coverPath, PATHINFO_FILENAME);
        $directory = (string) config('media.cover_thumb.directory', 'covers/thumbs');

        return $directory.'/'.$basename.'.jpg';
    }

    /**
     * Generate (or regenerate) the thumbnail for a stored cover.
     * Returns the thumbnail path, or null when generation failed
     * (logged; the caller stores null and the UI falls back to the
     * full cover).
     */
    public static function generate(string $coverPath): ?string
    {
        $disk = Storage::disk('public');

        if (! $disk->exists($coverPath)) {
            Log::warning('CoverThumbs: cover file missing, no thumbnail generated', [
                'cover_path' => $coverPath,
            ]);

            return null;
        }

        $thumbPath = self::pathForCover($coverPath);
        if ($thumbPath === null) {
            return null;
        }

        try {
            $manager = new ImageManager(new GdDriver);
            // `decodeStream` (NOT `read` -- this Intervention
            // install exposes the decode* verbs, the same API
            // `App\Support\ImageProcessor` uses) accepts a
            // resource, so the cover never has to be pulled into
            // a PHP string first.
            $image = $manager->decodeStream($disk->readStream($coverPath));
            $image->scaleDown(
                (int) config('media.cover_thumb.output_width', 512),
                (int) config('media.cover_thumb.output_height', 512),
            );

            $encoded = $image->encode(new JpegEncoder(
                quality: (int) config('media.cover_thumb.output_quality', 82),
            ));

            $disk->put($thumbPath, $encoded->toString());

            return $thumbPath;
        } catch (Throwable $e) {
            Log::warning('CoverThumbs: failed to generate thumbnail, falling back to the full cover', [
                'cover_path' => $coverPath,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * Delete the thumbnail that belongs to a cover path. Safe to
     * call with a null / unknown path (a cover from before the
     * feature has no thumb; a thumb that is already gone is fine).
     */
    public static function deleteForCover(?string $coverPath): void
    {
        $thumbPath = self::pathForCover($coverPath);
        if ($thumbPath === null) {
            return;
        }

        $disk = Storage::disk('public');
        if ($disk->exists($thumbPath)) {
            $disk->delete($thumbPath);
        }
    }
}
