<?php

declare(strict_types=1);

namespace App\Support;

use ColorThief\ColorThief;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Extract the dominant color from a cover image and
 * derive a light / dark variant for the track-page
 * hero gradient and the WaveSurfer waveform bars.
 *
 * Previously this work was done client-side via the
 * `colorthief` npm package. It was moved server-side
 * because:
 *
 *   1. The colors are now extracted ONCE (at upload
 *      / update time) and saved to the DB, not on
 *      every page load. A track with 10,000 listens
 *      used to recompute the dominant color 10,000
 *      times in the browser; now it computes once.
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
 *      `colorthief` npm package added ~6 KB to the
 *      `app.js` bundle. Removing it trims the
 *      bundle back to the WaveSurfer-only size.
 *
 * The three returned colors are:
 *   - `dominant` -- the raw dominant color
 *     extracted from the cover (hex, e.g.
 *     `#3b82f6`).
 *   - `light` -- dominant mixed 60% toward white.
 *     Used in the hero gradient's top stop (15%
 *     alpha) and as the WaveSurfer `waveColor`
 *     for the unplayed bars. Light enough to read
 *     on the page's white / zinc background.
 *   - `dark` -- dominant darkened by 20%. Used as
 *     the WaveSurfer `progressColor` for the
 *     played bars. Dark enough to stand out from
 *     the unplayed `light` bars but not so dark
 *     that it fails contrast against the page's
 *     text.
 *
 * The mix / darken factors match the previous
 * client-side implementation exactly, so the
 * gradient and waveform colors are visually
 * identical to what users saw before. (Pinning
 * this is important -- a future "let's tweak the
 * mix to 70%" change should be intentional, not
 * accidental.)
 *
 * Returns `null` on failure (missing file,
 * unsupported format, GD not loaded, etc). The
 * caller is expected to leave the track's
 * `cover_*_color` columns as NULL in that case
 * so the Blade view's `:style` binding falls
 * through to the empty string and the hero uses
 * its default background.
 */
final class CoverColorExtractor
{
    /**
     * Extract the dominant color from a cover image
     * stored on the public disk and derive the light
     * / dark variants.
     *
     * @param  string  $coverPath  The path on the
     *                             public disk (e.g. `covers/abc.jpg`), as
     *                             stored in `Track.cover_image_path`. NOT a
     *                             URL -- we read the file directly from
     *                             `Storage::disk('public')`.
     * @return array{dominant: string, light: string, dark: string}|null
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
            $dominant = $colorThief->getColor($absolutePath);
        } catch (\Throwable $e) {
            // Catch every exception the
            // ksubileau/color-thief-php package
            // can throw -- its `NotSupportedException`
            // (no image adapter available),
            // `InvalidArgumentException` (corrupt
            // image), `NotReadableException`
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

        if ($dominant === null) {
            // The image is too small, all-transparent,
            // or otherwise un-sampleable (e.g. a 1x1
            // transparent PNG).
            return null;
        }

        $dominantRgb = [$dominant->red(), $dominant->green(), $dominant->blue()];

        return [
            'dominant' => self::rgbToHex($dominantRgb),
            'light' => self::rgbToHex(self::mixWithWhite($dominantRgb, 0.6)),
            'dark' => self::rgbToHex(self::darken($dominantRgb, 0.2)),
        ];
    }

    /**
     * Mix an [r, g, b] color toward white by `amount`
     * (0..1). `amount=0` returns the original color;
     * `amount=1` returns pure white. Used for the
     * hero gradient's top stop and the WaveSurfer
     * `waveColor` (unplayed bars).
     *
     * @param  array{int, int, int}  $rgb
     * @return array{int, int, int}
     */
    private static function mixWithWhite(array $rgb, float $amount): array
    {
        return [
            (int) round($rgb[0] + (255 - $rgb[0]) * $amount),
            (int) round($rgb[1] + (255 - $rgb[1]) * $amount),
            (int) round($rgb[2] + (255 - $rgb[2]) * $amount),
        ];
    }

    /**
     * Darken an [r, g, b] color by `amount` (0..1).
     * `amount=0` returns the original color;
     * `amount=1` returns pure black. Used for the
     * WaveSurfer `progressColor` (played bars).
     *
     * @param  array{int, int, int}  $rgb
     * @return array{int, int, int}
     */
    private static function darken(array $rgb, float $amount): array
    {
        return [
            (int) round($rgb[0] * (1 - $amount)),
            (int) round($rgb[1] * (1 - $amount)),
            (int) round($rgb[2] * (1 - $amount)),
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
