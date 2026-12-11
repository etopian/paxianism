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
 * The cover's DERIVATIVES: the thumbnail and the LARGE variant.
 *
 * Both are SQUARE, re-encoded JPEGs derived from the stored cover:
 * the same basename, one directory deeper (`covers/AbC12.jpg` ->
 * `covers/thumbs/AbC12.jpg` and `covers/large/AbC12.jpg`).
 * "Square" means the artwork is scaled to FILL the configured box
 * and cropped from the center -- a derivative is always exactly
 * its box, whatever the source's aspect ratio is. Every artwork
 * surface is a square (the track card's cover, the playlist row,
 * the community card, the lightbox), so a square derivative is
 * what they need: a square box around a non-square picture would
 * crop it again on the screen, and a non-square derivative in a
 * square box distorts it.
 *
 * The derivation is the whole design: a derivative's lifetime is
 * bound to the cover's, so replacing or removing a cover finds the
 * derivatives from the cover path ALONE -- the callers never have
 * to remember a second column when they delete files.
 *
 * Where they are used:
 *   - `App\Livewire\Tracks\Upload` (the initial upload) and
 *     `App\Livewire\Actions\UpdateTrack` (the edit modal's cropper)
 *     both generate the derivatives right after the cover lands on
 *     the public disk;
 *   - `UpdateTrack` and `App\Livewire\Actions\DeleteTrack` delete
 *     them with the cover (the old cover on a replacement, the
 *     current one on an explicit removal);
 *   - the card-sized Blade consumers (`x-track-card-cover`, the
 *     playlist row, the community track card) render the 512px
 *     THUMBNAIL via `Track::coverThumbUrl()`; the cover LIGHTBOX
 *     renders the 1024px LARGE variant via `Track::coverLargeUrl()`
 *     (the overlay blows the picture up to the size of the screen,
 *     so the card's thumbnail would be soft there); the track page
 *     hero and the og:image keep the FULL cover.
 *
 * Failure handling mirrors `ImageProcessor`: a derivative that
 * cannot be generated is logged and skipped -- the track keeps
 * `cover_thumb_path = null` (and `cover_large_path = null`) and
 * every consumer falls back to the full cover. A broken GD or a
 * corrupt image must never block the cover itself.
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
     * The LARGE variant's path for a cover path (or null when there
     * is no cover). The same derivation as the thumbnail's, in its
     * own directory.
     */
    public static function largePathForCover(?string $coverPath): ?string
    {
        if ($coverPath === null || $coverPath === '') {
            return null;
        }

        $basename = pathinfo($coverPath, PATHINFO_FILENAME);
        $directory = (string) config('media.cover_large.directory', 'covers/large');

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
        return self::generateVariant($coverPath, 'cover_thumb', 512, 'thumbnail');
    }

    /**
     * Generate (or regenerate) the LARGE variant (1024x1024) of a
     * stored cover -- the one the cover LIGHTBOX shows.
     *
     * Returns the variant's path, or null when generation failed
     * (logged; the caller stores null and the UI falls back to the
     * full cover).
     */
    public static function generateLarge(string $coverPath): ?string
    {
        return self::generateVariant($coverPath, 'cover_large', 1024, 'large variant');
    }

    /**
     * Generate one of the cover's derivatives.
     *
     * @param  string  $configKey  the `config/media.php` block that
     *                             holds the variant's size, quality
     *                             and directory (`cover_thumb` or
     *                             `cover_large`).
     * @param  int  $fallbackSize  the size used when the config
     *                             block says nothing.
     * @param  string  $label  the name used in the log messages.
     */
    private static function generateVariant(string $coverPath, string $configKey, int $fallbackSize, string $label): ?string
    {
        $disk = Storage::disk('public');

        if (! $disk->exists($coverPath)) {
            Log::warning('CoverThumbs: cover file missing, no '.$label.' generated', [
                'cover_path' => $coverPath,
            ]);

            return null;
        }

        $path = $configKey === 'cover_large'
            ? self::largePathForCover($coverPath)
            : self::pathForCover($coverPath);

        if ($path === null) {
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
            // `cover()` scales the artwork to FILL the box and
            // crops the excess from the center, so the thumb is
            // always exactly the configured square (512x512). The
            // old `scaleDown()` kept the source's aspect ratio
            // ("512x*"), which left a non-square picture in a
            // square frame on every card.
            $image->cover(
                (int) config('media.'.$configKey.'.output_width', $fallbackSize),
                (int) config('media.'.$configKey.'.output_height', $fallbackSize),
            );

            $encoded = $image->encode(new JpegEncoder(
                quality: (int) config('media.'.$configKey.'.output_quality', 82),
            ));

            $disk->put($path, $encoded->toString());

            return $path;
        } catch (Throwable $e) {
            Log::warning('CoverThumbs: failed to generate the '.$label.', falling back to the full cover', [
                'cover_path' => $coverPath,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * Delete the derivatives that belong to a cover path -- the
     * thumbnail AND the large variant. Safe to call with a null /
     * unknown path (a cover from before the feature has no
     * derivative; a derivative that is already gone is fine).
     */
    public static function deleteForCover(?string $coverPath): void
    {
        if ($coverPath === null || $coverPath === '') {
            return;
        }

        $disk = Storage::disk('public');

        // BOTH derivatives die with the cover: their paths are
        // derived from the cover's, so the cover is the only thing
        // the caller has to know.
        foreach ([self::pathForCover($coverPath), self::largePathForCover($coverPath)] as $path) {
            if ($path === null) {
                continue;
            }

            if ($disk->exists($path)) {
                $disk->delete($path);
            }
        }
    }
}
