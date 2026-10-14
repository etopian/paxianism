<?php

declare(strict_types=1);

namespace App\Support;

use ColorThief\ColorThief;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Extract TWO base colors from a cover image
 * (real pixel clusters, not synthetic
 * variants) and derive a LIGHT and a DARK
 * variant of each.
 *
 * The user asked: "now switch to 4 colors.
 * 2 light colors for the dark mode. 2 dark
 * versions of colors for light mode. also
 * add a dark and light mode."
 *
 * Output shape:
 *
 *   [
 *     'color_one_light' => '#rrggbb',
 *     'color_one_dark'  => '#rrggbb',
 *     'color_two_light' => '#rrggbb',
 *     'color_two_dark'  => '#rrggbb',
 *   ]
 *
 * The two BASE colors (the most prominent
 * and the second most prominent pixel
 * clusters in the image) come from
 * `ColorThief::getPalette($image, 2)`, the
 * same MMCQ quantizer we used before. What's
 * new is the four-derivative split:
 *
 *   - `color_one_light` = the first base
 *     color mixed 60% toward white. Used as
 *     the hero gradient's TOP stop in
 *     DARK mode (the page background is
 *     `#191919` so a light tint reads
 *     against it).
 *   - `color_one_dark`  = the first base
 *     color darkened 20% toward black. Used
 *     as the hero gradient's TOP stop in
 *     LIGHT mode (the page background is
 *     white so a darker tint reads against
 *     it).
 *   - `color_two_light` / `color_two_dark`
 *     = same two derivations applied to the
 *     second base color. These become the
 *     hero gradient's MIDDLE stop in the
 *     respective modes.
 *
 * The light / dark math is intentionally
 * simple (multiply + add toward white or
 * black). It matches the previous single-
 * pair implementation bit-for-bit, so
 * upgrading a track from the old two-column
 * shape to the new four-column shape
 * produces visually identical tints.
 *
 * Why move the whole pipeline from the
 * client to the server in the first place
 * (still relevant for the 4-color variant):
 *
 *   1. The colors are extracted ONCE (at
 *      upload / update time) and saved to
 *      the DB, not on every page load.
 *   2. The hero gradient renders
 *      immediately on first paint because
 *      the colors are server-rendered into
 *      the `:style` binding.
 *   3. No canvas taint / CORS risk.
 *   4. No client-side JS dependency.
 *
 * Returns `null` on failure (missing file,
 * unsupported format, GD not loaded, image
 * too small to sample, etc). The caller is
 * expected to leave the track's four
 * `cover_color_*` columns as NULL in that
 * case so the Blade view's `:style`
 * binding falls through to the empty string
 * and the hero uses its default background.
 */
final class CoverColorExtractor
{
    /**
     * Extract a 2-color palette from a cover
     * image stored on the public disk and
     * derive light + dark variants of each.
     * The four derivatives are real colors
     * used in pairs by the hero gradient --
     * the light pair in dark mode, the dark
     * pair in light mode.
     *
     * @param  string  $coverPath  The path on
     *                             the public disk (e.g.
     *                             `covers/abc.jpg`), as
     *                             stored in
     *                             `Track.cover_image_path`.
     *                             NOT a URL -- we read the
     *                             file directly from
     *                             `Storage::disk('public')`.
     * @return array{color_one_light: string, color_one_dark: string, color_two_light: string, color_two_dark: string}|null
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
            // Request exactly 2 base colors.
            // The library sorts by population,
            // so [0] is the most prominent
            // cluster and [1] is the second
            // most prominent. Both are real
            // pixel clusters from the image.
            $palette = $colorThief->getPalette($absolutePath, 2);
        } catch (\Throwable $e) {
            // Catch every exception the
            // ksubileau/color-thief-php package
            // can throw -- its typed
            // exceptions all extend
            // `\RuntimeException` or
            // `\InvalidArgumentException`,
            // both of which implement
            // `\Throwable`. We catch the root
            // interface so this stays robust
            // against future exception
            // additions.
            Log::warning('Cover color extraction failed', [
                'cover_path' => $coverPath,
                'exception' => $e::class,
                'message' => $e->getMessage(),
            ]);

            return null;
        }

        if ($palette->count() < 2) {
            // The image is too small,
            // all-transparent, or otherwise
            // un-sampleable. We need BOTH
            // base colors to build the
            // gradient; a single-cluster
            // image is useless.
            return null;
        }

        $colorOneRgb = [$palette[0]->red(), $palette[0]->green(), $palette[0]->blue()];
        $colorTwoRgb = [$palette[1]->red(), $palette[1]->green(), $palette[1]->blue()];

        return [
            'color_one_light' => self::rgbToHex(self::mixWithWhite($colorOneRgb, 0.6)),
            'color_one_dark' => self::rgbToHex(self::darken($colorOneRgb, 0.2)),
            'color_two_light' => self::rgbToHex(self::mixWithWhite($colorTwoRgb, 0.6)),
            'color_two_dark' => self::rgbToHex(self::darken($colorTwoRgb, 0.2)),
        ];
    }

    /**
     * Mix an [r, g, b] color toward white by
     * `amount` (0..1). `amount=0` returns the
     * original color; `amount=1` returns pure
     * white. Used for the `*_light` variants
     * (the hero gradient's top / middle stops
     * in dark mode, where the page background
     * is dark and a light tint reads against
     * it).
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
     * Darken an [r, g, b] color by `amount`
     * (0..1). `amount=0` returns the original
     * color; `amount=1` returns pure black.
     * Used for the `*_dark` variants (the
     * hero gradient's top / middle stops in
     * light mode, where the page background
     * is white and a darker tint reads against
     * it).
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
     * Convert an [r, g, b] triplet to a CSS
     * hex string (`#rrggbb`, lowercase).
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
