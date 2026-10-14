<?php

declare(strict_types=1);

namespace App\Support;

use ColorThief\ColorThief;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Extract TWO colors from a cover image -- both
 * actual pixels from the image, not synthetic
 * variants -- for the track-page hero gradient
 * and the WaveSurfer waveform bars.
 *
 * Previously this work was done client-side via the
 * `colorthief` npm package, and the server-side
 * version (the prior iteration of this class)
 * extracted ONE dominant color and then DERIVED a
 * light variant (mixed 60% toward white) and a
 * dark variant (darkened 20%) from it. The derived
 * colors were not in the image -- they were math
 * operations on the dominant.
 *
 * The user asked: "the gradient on the track
 * should be between two colors found in the image,
 * both should be storeed." So the extractor now
 * pulls a 2-color palette via
 * `ColorThief::getPalette($image, 2)`, which asks
 * the MMCQ quantizer to cluster the image's pixels
 * into 2 representative colors and returns them
 * sorted by population (most prominent first). The
 * two returned colors are real clusters of pixels
 * from the image -- no derivation, no math, no
 * mix / darken helpers.
 *
 * The hero gradient is then:
 *
 *   linear-gradient(180deg,
 *     color_one XX 0%,
 *     color_two XX 50%,
 *     transparent 100%)
 *
 * A real "two-color tint" between two real colors.
 *
 * The WaveSurfer waveform bars use the same two
 * colors: `waveColor = color_one` (unplayed bars)
 * and `progressColor = color_two` (played bars).
 * This keeps the played portion of the waveform
 * visually consistent with the second gradient
 * stop.
 *
 * Why move from client-side (colorthief npm) to
 * server-side (this class)?
 *
 *   1. The colors are extracted ONCE (at upload
 *      / update time) and saved to the DB, not
 *      on every page load. A track with 10,000
 *      listens used to recompute its palette
 *      10,000 times in the browser; now it
 *      computes once.
 *
 *   2. The hero gradient renders immediately on
 *      first paint because the colors are
 *      server-rendered into the `:style` binding.
 *      With client-side extraction, the hero was
 *      plain white / zinc for ~1-2 seconds while
 *      the cover image loaded and colorthief
 *      quantized it.
 *
 *   3. No canvas taint / CORS risk. Client-side
 *      extraction reads pixels from a `<canvas>`
 *      drawn from the cover `<img>`. Same-origin
 *      covers worked; a future CDN-backed cover
 *      would need `crossorigin="anonymous"` and a
 *      permissive CORS header. Server-side
 *      extraction reads from a local file path on
 *      the public disk, no CORS.
 *
 *   4. No client-side JS dependency. The
 *      `colorthief` npm package added ~6 KB to
 *      the `app.js` bundle. Removing it trims the
 *      bundle back to the WaveSurfer-only size.
 *
 * Returns `null` on failure (missing file,
 * unsupported format, GD not loaded, image too
 * small to sample, etc). The caller is expected
 * to leave the track's `cover_color_one` /
 * `cover_color_two` columns as NULL in that case
 * so the Blade view's `:style` binding falls
 * through to the empty string and the hero uses
 * its default background.
 */
final class CoverColorExtractor
{
    /**
     * Extract a 2-color palette from a cover image
     * stored on the public disk. Both colors are
     * actual clusters of pixels from the image, in
     * order of population (most prominent first).
     *
     * @param  string  $coverPath  The path on the
     *                             public disk (e.g. `covers/abc.jpg`), as
     *                             stored in `Track.cover_image_path`. NOT a
     *                             URL -- we read the file directly from
     *                             `Storage::disk('public')`.
     * @return array{color_one: string, color_two: string}|null
     */
    public static function extract(string $coverPath): ?array
    {
        if ($coverPath === '') {
            return null;
        }

        $absolutePath = Storage::disk('public')->path($coverPath);

        if (! is_file($absolutePath) || ! is_readable($absolutePath)) {
            return null;
        }

        try {
            $colorThief = new ColorThief;
            // Request exactly 2 colors. The
            // library sorts by population, so
            // [0] is the most prominent cluster
            // and [1] is the second most
            // prominent. Both are real pixel
            // clusters from the image.
            $palette = $colorThief->getPalette($absolutePath, 2);
        } catch (\Throwable $e) {
            // Catch every exception the
            // ksubileau/color-thief-php package
            // can throw -- its `NotSupportedException`
            // (no image adapter available),
            // `InvalidArgumentException` (corrupt
            // image, bad colorCount), `NotReadableException`
            // (unreadable file), and
            // `RuntimeException` (adapter-specific
            // failure) all extend `\RuntimeException`
            // or `\InvalidArgumentException`, both
            // of which implement `\Throwable`. We
            // catch the root interface so this stays
            // robust against future exception
            // additions in the package (e.g. a
            // hypothetical `\ColorThief\Exception\
            // TimeoutException` for very large
            // images).
            //
            // Logged at `warning` level so a deploy
            // with a missing image extension surfaces
            // in Sentry / Papertrail but doesn't fail
            // the upload (the track itself is still
            // valid -- only the hero gradient is
            // degraded).
            Log::warning('Cover color extraction failed', [
                'cover_path' => $coverPath,
                'exception' => $e::class,
                'message' => $e->getMessage(),
            ]);

            return null;
        }

        if ($palette->count() < 2) {
            // The image is too small, all-transparent,
            // or otherwise un-sampleable (e.g. a 1x1
            // transparent PNG, or a near-monochrome
            // image that quantizes to a single
            // cluster). We need BOTH colors to build
            // the gradient; a single-color "palette"
            // is useless.
            return null;
        }

        $colorOne = $palette[0];
        $colorTwo = $palette[1];

        return [
            'color_one' => self::rgbToHex([$colorOne->red(), $colorOne->green(), $colorOne->blue()]),
            'color_two' => self::rgbToHex([$colorTwo->red(), $colorTwo->green(), $colorTwo->blue()]),
        ];
    }

    /**
     * Convert an [r, g, b] triplet to a CSS hex
     * string (`#rrggbb`, lowercase). WaveSurfer's
     * `waveColor` / `progressColor` options accept
     * both `#rrggbb` and `rgb(...)`, but hex is
     * what the previous client-side implementation
     * produced so we keep parity.
     *
     * @param  array{int, int, int}  $rgb
     */
    private static function rgbToHex(array $rgb): string
    {
        return sprintf(
            '#%02x%02x%02x',
            max(0, min(255, $rgb[0])),
            max(0, min(255, $rgb[1])),
            max(0, min(255, $rgb[2])),
        );
    }
}
