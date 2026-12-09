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
 * same MMCQ quantizer we used before.
 *
 * The user asked: "the gradient is to be
 * derived from the track cover image when
 * it is uploaded." The four derivatives
 * are now DERIVED FROM the cover's actual
 * colors, not pushed to fixed lightness
 * targets:
 *
 *   - `color_one_light` = the first base
 *     color, used as-is in DARK mode (so
 *     the gradient reflects the cover's
 *     actual hue / brightness on a dark
 *     page). Saturation is boosted +20%
 *     so the gradient reads as vivid
 *     against the dark background.
 *   - `color_one_dark`  = the first base
 *     color, DARKENED 40% (per-channel
 *     multiplied by 0.6) and saturation-
 *     boosted, used as the gradient's TOP
 *     stop in LIGHT mode. The darken
 *     ensures the cover's color stays
 *     visible on a white background --
 *     a light cover on white is
 *     effectively invisible without it.
 *   - `color_two_light` / `color_two_dark`
 *     = same two derivations applied to the
 *     second base color. These become the
 *     hero gradient's MIDDLE stop in the
 *     respective modes.
 *
 * Why no fixed L target: the previous
 * math pushed L to 0.92 for `*_light` and
 * 0.05 for `*_dark`, which made EVERY
 * cover produce a near-identical pale /
 * near-black gradient -- the cover's hue
 * was preserved but its identity was
 * lost. The user asked: "the gradient is
 * to be derived from the track cover
 * image" -- so the new math keeps the
 * base color's L (the cover's actual
 * brightness in DARK mode) and only
 * darkens for LIGHT mode (where the
 * cover's color needs to be made visible
 * against a white page bg).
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
     * The four keys of the `cover_colors` column.
     *
     * @var list<string>
     */
    public const KEYS = [
        'color_one_light',
        'color_one_dark',
        'color_two_light',
        'color_two_dark',
    ];

    /**
     * The BRAND palette -- what a track without extracted colors
     * falls back to.
     *
     * The same four colors the client-side fallback uses
     * (`resources/js/cover-tint.js`, `DEFAULT_TINT`): the violet
     * and the rose of the site's logo. They are the values the
     * edit modal's color pickers show for a track whose cover has
     * no extracted colors yet, and the values a hand-picked color
     * is completed with.
     *
     * The two places MUST agree: a card without colors paints
     * itself with the client's fallback, and the pickers show the
     * server's.
     *
     * @var array<string, string>
     */
    public const DEFAULTS = [
        'color_one_light' => '#a78bfa',
        'color_one_dark' => '#4c1d95',
        'color_two_light' => '#fb7185',
        'color_two_dark' => '#881337',
    ];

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

        // DERIVE the four gradient colors
        // from the cover's actual colors.
        //
        // The `*_light` variants are the
        // base colors as-is (with
        // saturation boosted) -- used in
        // DARK mode, where the cover's
        // colors should be visible
        // against a dark page bg.
        //
        // The `*_dark` variants are the
        // base colors DARKENED 40% (with
        // saturation boosted) -- used in
        // LIGHT mode, where the cover's
        // colors need to be made
        // visible against a white page
        // bg. A light cover on white is
        // effectively invisible without
        // the darken step.
        //
        // The user asked: "the gradient
        // is to be derived from the
        // track cover image when it is
        // uploaded." The new math keeps
        // the base color's L (in dark
        // mode) so the gradient reflects
        // the cover's actual brightness,
        // not a fixed L target.
        return [
            'color_one_light' => self::rgbToHex(self::boostSaturation($colorOneRgb, 1.2)),
            'color_one_dark' => self::rgbToHex(self::boostSaturation(self::darken($colorOneRgb, 0.4), 1.2)),
            'color_two_light' => self::rgbToHex(self::boostSaturation($colorTwoRgb, 1.2)),
            'color_two_dark' => self::rgbToHex(self::boostSaturation(self::darken($colorTwoRgb, 0.4), 1.2)),
        ];
    }

    /**
     * Multiply an [r, g, b] color's HSL
     * SATURATION by `factor` (clamped to
     * [0, 1]). The hue and lightness are
     * preserved.
     *
     * Operating in HSL lets us boost
     * saturation (S) without touching the
     * hue or lightness, so the result
     * stays recognizably the cover's color
     * but reads as more vivid. A factor
     * of 1.2 means a 20% saturation boost
     * (e.g. S=0.5 -> S=0.6). Already-fully-
     * saturated inputs are clamped to 1.0.
     *
     * @param  array{int, int, int}  $rgb
     * @return array{int, int, int}
     */
    private static function boostSaturation(array $rgb, float $factor): array
    {
        [$h, $s, $l] = self::rgbToHsl($rgb[0], $rgb[1], $rgb[2]);

        $s = max(0.0, min(1.0, $s * $factor));

        return self::hslToRgb($h, $s, $l);
    }

    /**
     * Per-channel darken by `amount` (a
     * fraction in [0, 1]). Each channel is
     * multiplied by `(1 - amount)`:
     *
     *   - amount = 0.4 -> each channel x 0.6
     *     (a 40% darken)
     *   - amount = 0.0 -> identity (no change)
     *   - amount = 1.0 -> black (0, 0, 0)
     *
     * This is the standard per-channel
     * "darken" math -- it preserves the
     * hue but uniformly darkens the
     * color, which is what we want for
     * the `*_dark` gradient variants
     * (used in light mode, where a
     * saturated cover color needs to be
     * made visible against a white page
     * bg).
     *
     * @param  array{int, int, int}  $rgb
     * @return array{int, int, int}
     */
    private static function darken(array $rgb, float $amount): array
    {
        $factor = 1.0 - $amount;

        return [
            (int) round($rgb[0] * $factor),
            (int) round($rgb[1] * $factor),
            (int) round($rgb[2] * $factor),
        ];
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
        // The divisor is a FLOAT on purpose. PHP's `/` returns an
        // INT when both operands are ints and they divide evenly
        // (`255 / 255` is `1`, not `1.0`), so `$max - $min` would be
        // the int `0` -- and the strict `=== 0.0` below would not
        // catch it. A black or white cover then divided by zero.
        $rNorm = $r / 255.0;
        $gNorm = $g / 255.0;
        $bNorm = $b / 255.0;

        $max = max($rNorm, $gNorm, $bNorm);
        $min = min($rNorm, $gNorm, $bNorm);
        $delta = $max - $min;

        $l = ($max + $min) / 2;

        if ($delta == 0.0) {
            // Achromatic (grey, black, white) -- hue is
            // undefined; 0 is a safe default.
            return [0.0, 0.0, $l];
        }

        // The denominator is guarded too: an all-black or all-white
        // pixel makes it exactly zero, and a float division by zero
        // is a DivisionByZeroError in PHP 8.
        $denominator = $l > 0.5
            ? 2.0 - $max - $min
            : $max + $min;

        $s = $denominator > 0.0 ? $delta / $denominator : 0.0;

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
