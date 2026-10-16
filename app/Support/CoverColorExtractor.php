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
 *     color, PUSHED in HSL lightness to
 *     0.92 (close to white) with
 *     saturation preserved, then boosted
 *     +15% to keep the gradient vivid
 *     against a dark background. Used as
 *     the hero gradient's TOP stop in
 *     DARK mode. The "white-tinted" look:
 *     the cover's hue is just a hint,
 *     the gradient reads as light/white.
 *   - `color_one_dark`  = the first base
 *     color, PUSHED in HSL lightness to
 *     0.05 (close to black) with
 *     saturation preserved and boosted
 *     +15%. Used as the hero gradient's
 *     TOP stop in LIGHT mode. The
 *     "black-tinted" look: the cover's
 *     hue is just a hint, the gradient
 *     reads as dark/black.
 *   - `color_two_light` / `color_two_dark`
 *     = same two derivations applied to the
 *     second base color. These become the
 *     hero gradient's MIDDLE stop in the
 *     respective modes.
 *
 * The user asked for "the colors should
 * have more saturation". The previous
 * math (`mixWithWhite(rgb, 0.6)`) lifted
 * each channel linearly toward 255, which
 * not only lightened the color but also
 * DESATURATED it (every channel got
 * closer to 255, dragging the saturation
 * down toward 0). The new math converts
 * to HSL, lifts the L component while
 * keeping S intact, and then boosts S by
 * 15% so the gradient is vivid without
 * looking neon.
 *
 * The user then asked: "the dark mode
 * gradient should not be blended with
 * black or darkened it should be a light
 * white tinted gradient. the light mode
 * should not be blended with white or
 * lightened it should be a dark black
 * tinted gradient. currently it is the
 * opposite." The previous `+0.20 / -0.20`
 * L shift was too SUBTLE -- the gradient
 * was still mostly the cover's original
 * color, which doesn't read as "white-
 * tinted" or "black-tinted" at all. The
 * new math pushes L directly to a target
 * (0.92 for *light, 0.05 for *dark) so
 * every gradient is unambiguously
 * white-tinted (dark mode) or black-
 * tinted (light mode), with the cover's
 * hue preserved as a subtle hint.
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

        // PUSH (not shift) the lightness to
        // an explicit target on the [0, 1]
        // scale. The previous `+0.20 / -0.20`
        // approach kept the gradient at
        // roughly the base color's brightness,
        // which the user read as "blended with
        // black" in dark mode and "blended
        // with white" in light mode -- i.e. the
        // gradient wasn't visibly tinted with
        // white or black at all. Pushing L
        // directly to 0.92 / 0.05 gives every
        // gradient a strong, unambiguous
        // "white-tinted" (dark mode) or
        // "black-tinted" (light mode) look.
        // The base color's hue is still
        // preserved as a subtle hint at the
        // boosted saturation.
        return [
            'color_one_light' => self::rgbToHex(self::shiftLightness($colorOneRgb, 0.92, 1.15)),
            'color_one_dark' => self::rgbToHex(self::shiftLightness($colorOneRgb, 0.05, 1.15)),
            'color_two_light' => self::rgbToHex(self::shiftLightness($colorTwoRgb, 0.92, 1.15)),
            'color_two_dark' => self::rgbToHex(self::shiftLightness($colorTwoRgb, 0.05, 1.15)),
        ];
    }

    /**
     * SET an [r, g, b] color's HSL LIGHTNESS
     * to `targetL` (clamped to [0, 1]) and
     * multiply its SATURATION by `satBoost`.
     * The hue is preserved.
     *
     * Why HSL: the previous
     * `mixWithWhite(rgb, amount)` lifted
     * each channel linearly toward 255.
     * That kept the hue but DESATURATED
     * the result -- every channel got
     * closer to 255, dragging the
     * saturation down toward 0. The
     * analogous `darken(rgb, amount)`
     * multiplied each channel by a scalar
     * and preserved saturation, but
     * didn't give us a way to BOOST it.
     *
     * Operating in HSL lets us set
     * lightness (L) without touching the
     * hue, then apply a saturation
     * multiplier (S *= 1.15) to make the
     * gradient more vivid. `targetL` is
     * an ABSOLUTE lightness, not a delta
     * from the base -- the caller picks
     * the target (0.92 for "white-tinted",
     * 0.05 for "black-tinted") and we set
     * L to that value directly.
     *
     * @param  array{int, int, int}  $rgb
     * @return array{int, int, int}
     */
    private static function shiftLightness(array $rgb, float $targetL, float $satBoost): array
    {
        [$h, $s, $_] = self::rgbToHsl($rgb[0], $rgb[1], $rgb[2]);

        $l = max(0.0, min(1.0, $targetL));
        $s = max(0.0, min(1.0, $s * $satBoost));

        return self::hslToRgb($h, $s, $l);
    }

    /**
     * Convert RGB (0..255) to HSL (H in
     * 0..360 degrees, S and L in 0..1).
     *
     * Standard formula from CSS Color
     * Module Level 3. The `max` / `min`
     * approach is more numerically stable
     * than the per-channel r-r/255 etc.
     * style and is the formula the W3C
     * spec uses.
     *
     * @return array{0: float, 1: float, 2: float}
     */
    private static function rgbToHsl(int $r, int $g, int $b): array
    {
        $rNorm = $r / 255;
        $gNorm = $g / 255;
        $bNorm = $b / 255;

        $max = max($rNorm, $gNorm, $bNorm);
        $min = min($rNorm, $gNorm, $bNorm);
        $delta = $max - $min;

        $l = ($max + $min) / 2;

        if ($delta === 0.0) {
            // Achromatic (grey) -- hue is
            // undefined; 0 is a safe default.
            return [0.0, 0.0, $l];
        }

        $s = $l > 0.5
            ? $delta / (2.0 - $max - $min)
            : $delta / ($max + $min);

        switch ($max) {
            case $rNorm:
                $h = (($gNorm - $bNorm) / $delta) + ($gNorm < $bNorm ? 6 : 0);
                break;
            case $gNorm:
                $h = (($bNorm - $rNorm) / $delta) + 2;
                break;
            default: // $bNorm
                $h = (($rNorm - $gNorm) / $delta) + 4;
                break;
        }

        $h *= 60;

        return [$h, $s, $l];
    }

    /**
     * Convert HSL to RGB (0..255). The
     * chroma / intermediate-x / m
     * decomposition matches the W3C
     * spec; it's the most readable form
     * and avoids the per-hue if/else
     * ladders some implementations use.
     *
     * @return array{int, int, int}
     */
    private static function hslToRgb(float $h, float $s, float $l): array
    {
        if ($s === 0.0) {
            // Achromatic.
            $v = (int) round($l * 255);

            return [$v, $v, $v];
        }

        $chroma = (1 - abs(2 * $l - 1)) * $s;
        $hPrime = $h / 60;
        $x = $chroma * (1 - abs(fmod($hPrime, 2) - 1));

        [$r1, $g1, $b1] = match ((int) floor($hPrime)) {
            0 => [$chroma, $x, 0.0],
            1 => [$x, $chroma, 0.0],
            2 => [0.0, $chroma, $x],
            3 => [0.0, $x, $chroma],
            4 => [$x, 0.0, $chroma],
            default => [$chroma, 0.0, $x],
        };

        $m = $l - $chroma / 2;

        return [
            (int) round(($r1 + $m) * 255),
            (int) round(($g1 + $m) * 255),
            (int) round(($b1 + $m) * 255),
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
