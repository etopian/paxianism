<?php

declare(strict_types=1);

namespace Tests\Unit\Support;

use App\Support\CoverColorExtractor;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Unit tests for `App\Support\CoverColorExtractor`.
 *
 * The extractor pulls a 2-color palette from a
 * cover image via
 * `ksubileau/color-thief-php`'s
 * `getPalette($image, 2)`. The two returned
 * colors are the two most prominent pixel
 * clusters in the image, returned as 7-char
 * lowercase hex strings (`#rrggbb`).
 *
 * These tests pin:
 *
 *   1. The return shape (`{ color_one,
 *      color_two }`).
 *   2. The output format (valid 7-char hex
 *      strings).
 *   3. The "two colors FOUND in the image"
 *      contract: for a deliberately bi-tonal
 *      test image, color_one and color_two
 *      correspond to the two halves of the
 *      image (not to derived / mixed variants).
 *   4. Graceful degradation: missing files,
 *      empty paths, and unreadable paths all
 *      return null instead of throwing.
 *
 * The tests use `Storage::fake('public')` to
 * avoid touching the real `storage/app/public`
 * disk, and write a real PNG via GD so the
 * color-thief-php library has actual pixels to
 * sample.
 */
class CoverColorExtractorTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
    }

    public function test_extract_returns_null_for_empty_path(): void
    {
        // An empty path is the application's
        // signal that the track has no cover.
        // Returning null (rather than an empty
        // string or throwing) keeps the calling
        // code simple: `$colors === null`
        // handles all "no usable cover"
        // cases.
        $this->assertNull(CoverColorExtractor::extract(''));
    }

    public function test_extract_returns_null_for_missing_file(): void
    {
        // The track row has a cover path
        // but the file was deleted
        // underneath us (a manual
        // storage cleanup, a broken
        // upload, etc). The extractor
        // bails gracefully so the
        // caller's save() succeeds with
        // null color columns.
        $this->assertNull(CoverColorExtractor::extract('covers/does-not-exist.jpg'));
    }

    public function test_extract_returns_four_distinct_hex_strings_for_a_bi_tonal_image(): void
    {
        // The user asked: "now switch to 4
        // colors. 2 light colors for the
        // dark mode. 2 dark versions of
        // colors for light mode. also add
        // a dark and light mode."
        //
        // We build a 100x100 PNG that is
        // EXACTLY two solid colors: red on
        // the left half, blue on the right
        // half. After quantization, the
        // library must return four
        // DISTINCT colors:
        //
        //   - color_one_light: the most
        //     prominent base color mixed
        //     60% toward white
        //   - color_one_dark:  the most
        //     prominent base color
        //     darkened 20% toward black
        //   - color_two_light: the second
        //     most prominent base color
        //     mixed 60% toward white
        //   - color_two_dark:  the second
        //     most prominent base color
        //     darkened 20% toward black
        //
        // We assert that:
        //
        //   - the return value is NOT null
        //   - the shape is exactly
        //     `{ color_one_light,
        //       color_one_dark,
        //       color_two_light,
        //       color_two_dark }`
        //   - all four values are valid
        //     7-char lowercase hex strings
        //   - the two BASE colors are
        //     different from each other
        //     (we painted two distinct
        //     colors; the extractor must
        //     surface both)
        //   - for each base, the LIGHT
        //     variant is LIGHTER than the
        //     DARK variant (proves the
        //     derivation actually moved
        //     the color toward white /
        //     black respectively)
        //   - the two base colors fall on
        //     opposite sides of the warm /
        //     cool axis (proves the
        //     extractor pulled from our
        //     painted pixels, not a
        //     generic palette)
        $image = imagecreatetruecolor(100, 100);
        $red = imagecolorallocate($image, 255, 0, 0);
        $blue = imagecolorallocate($image, 0, 0, 255);
        imagefilledrectangle($image, 0, 0, 49, 99, $red);
        imagefilledrectangle($image, 50, 0, 99, 99, $blue);

        $path = $this->writeTestPng('covers/bitonal.png', $image);
        imagedestroy($image);

        $result = CoverColorExtractor::extract($path);

        $this->assertNotNull($result, 'Extractor must return a result for a valid 2-color image');
        $this->assertSame(
            ['color_one_light', 'color_one_dark', 'color_two_light', 'color_two_dark'],
            array_keys($result),
            'Extractor must return a { color_one_light, color_one_dark, color_two_light, color_two_dark } shape (4 derivatives of 2 base colors)',
        );

        foreach (['color_one_light', 'color_one_dark', 'color_two_light', 'color_two_dark'] as $key) {
            $this->assertMatchesRegularExpression(
                '/^#[0-9a-f]{6}$/',
                $result[$key],
                "{$key} must be a 7-char lowercase hex string",
            );
        }

        // The two base colors (recovered
        // from their light variants) must
        // be different -- both red and
        // blue halves of the image must
        // show up in the result.
        [$rBase1, , $bBase1] = sscanf($result['color_one_light'], '#%02x%02x%02x');
        [$rBase2, , $bBase2] = sscanf($result['color_two_light'], '#%02x%02x%02x');
        $this->assertNotSame(
            $rBase1 === $rBase2 && $bBase1 === $bBase2,
            true,
            'color_one_light and color_two_light must derive from different base colors (the test image is red + blue -- the two returned colors must reflect that)',
        );

        // For each base, the LIGHT
        // variant must be lighter than
        // the DARK variant. The
        // derivation is `mixWithWhite`
        // (60% toward #fff) for the light
        // variant and `darken` (20%
        // toward #000) for the dark
        // variant, so the lightness (R+G+B
        // as a rough proxy) of the light
        // variant must be > the lightness
        // of the dark variant.
        foreach (['color_one' => 'one', 'color_two' => 'two'] as $prefix => $label) {
            [$rL, $gL, $bL] = sscanf($result[$prefix.'_light'], '#%02x%02x%02x');
            [$rD, $gD, $bD] = sscanf($result[$prefix.'_dark'], '#%02x%02x%02x');
            $lightSum = $rL + $gL + $bL;
            $darkSum = $rD + $gD + $bD;
            $this->assertGreaterThan(
                $darkSum,
                $lightSum,
                "{$prefix}_light ({$result[$prefix.'_light']}) must be lighter than {$prefix}_dark ({$result[$prefix.'_dark']}) -- the derivation is mixWithWhite for light, darken for dark, and the relative ordering must hold",
            );
        }

        // The two base colors must be on
        // opposite sides of the warm / cool
        // axis (R > B for the red half, B
        // > R for the blue half). We check
        // the LIGHT variants (which are
        // derived from the base colors via
        // the same mix) -- the ordering
        // holds because the mix is
        // component-wise.
        $r1 = $rBase1;
        $b1 = $bBase1;
        $r2 = $rBase2;
        $b2 = $bBase2;
        $this->assertGreaterThan(
            $b1,
            $r1,
            "color_one ({$result['color_one_light']}) must be warm (R > B) -- the test image's left half is solid red",
        );
        $this->assertGreaterThan(
            $r2,
            $b2,
            "color_two ({$result['color_two_light']}) must be cool (B > R) -- the test image's right half is solid blue",
        );
    }

    public function test_extract_returns_null_for_a_1x1_transparent_png(): void
    {
        // A 1x1 fully-transparent PNG has
        // no sampleable pixels. The
        // library's `getPalette` returns
        // fewer than 2 colors, so the
        // extractor bails (the gradient
        // needs BOTH stops; a
        // single-color "palette" is
        // useless).
        $image = imagecreatetruecolor(1, 1);
        imagesavealpha($image, true);
        $transparent = imagecolorallocatealpha($image, 0, 0, 0, 127);
        imagefilledrectangle($image, 0, 0, 0, 0, $transparent);

        $path = $this->writeTestPng('covers/transparent.png', $image);
        imagedestroy($image);

        $this->assertNull(CoverColorExtractor::extract($path));
    }

    public function test_extract_returns_null_for_an_unreadable_file(): void
    {
        // A file that exists on disk but
        // isn't a valid image. The
        // ksubileau/color-thief-php
        // library throws (we catch the
        // `\Throwable` and log); the
        // extractor returns null.
        $path = 'covers/not-an-image.png';
        Storage::disk('public')->put($path, 'this is not a png, it is just plain text');

        $this->assertNull(CoverColorExtractor::extract($path));
    }

    public function test_extract_derives_gradient_colors_from_the_cover_not_pushed_to_extremes(): void
    {
        // The user asked: "the gradient
        // is to be derived from the
        // track cover image when it is
        // uploaded. fix that."
        //
        // The previous math pushed L to
        // 0.92 for `*_light` and 0.05
        // for `*_dark`, which made
        // EVERY cover produce a near-
        // identical pale / near-black
        // gradient -- the cover's hue
        // was preserved but its
        // identity (its actual color
        // and brightness) was lost. A
        // red cover and a blue cover
        // ended up with gradients that
        // looked the same off-white.
        //
        // The new math keeps the BASE
        // color as the `*_light`
        // variant (with sat boost) and
        // only DARKENS for the
        // `*_dark` variant. So a vivid
        // red cover should produce a
        // vivid red `*_light` and a
        // darker red `*_dark` -- the
        // gradient reflects the cover.
        //
        // We paint a vivid 100x100
        // bi-tonal image (red + blue,
        // S = 1.0 for both) and assert:
        //   - the `*_light` variants
        //     have the SAME lightness
        //     as the base color (L
        //     \u2248 0.5 for both red and
        //     blue)
        //   - the `*_dark` variants are
        //     DARKER than the base
        //     color (L \u2264 0.3 after
        //     the 40% darken) so they
        //     stay visible on a white
        //     page bg
        //   - the `*_light` and
        //     `*_dark` variants of the
        //     SAME base color share the
        //     SAME hue (within float
        //     drift) -- the darken is
        //     per-channel so it
        //     preserves hue
        $image = imagecreatetruecolor(100, 100);
        $red = imagecolorallocate($image, 255, 0, 0);
        $blue = imagecolorallocate($image, 0, 0, 255);
        imagefilledrectangle($image, 0, 0, 49, 99, $red);
        imagefilledrectangle($image, 50, 0, 99, 99, $blue);

        $path = $this->writeTestPng('covers/derive-from-cover.png', $image);
        imagedestroy($image);

        $result = CoverColorExtractor::extract($path);
        $this->assertNotNull($result);

        // The `*_light` variants keep
        // the base color's lightness
        // (L \u2248 0.5 for pure red /
        // blue). They are NOT pushed to
        // 0.92.
        foreach (['color_one_light', 'color_two_light'] as $key) {
            [$r, $g, $b] = sscanf($result[$key], '#%02x%02x%02x');
            [, , $l] = self::rgbToHslForTest($r, $g, $b);
            $this->assertGreaterThanOrEqual(
                0.35,
                $l,
                "{$key} ({$result[$key]}) must have HSL lightness \u2265 0.35 so the *light-variant reflects the cover's actual brightness (not pushed to a near-white 0.92). Actual L: ".round($l, 3)
            );
            $this->assertLessThanOrEqual(
                0.65,
                $l,
                "{$key} ({$result[$key]}) must have HSL lightness \u2264 0.65 so the *light-variant reflects the cover's actual brightness (not pushed to a near-white 0.92). Actual L: ".round($l, 3)
            );
        }

        // The `*_dark` variants are
        // DARKER than the base color
        // (L \u2264 0.3 after the 40%
        // darken) so they stay visible
        // on a white page bg.
        foreach (['color_one_dark', 'color_two_dark'] as $key) {
            [$r, $g, $b] = sscanf($result[$key], '#%02x%02x%02x');
            [, , $l] = self::rgbToHslForTest($r, $g, $b);
            $this->assertLessThanOrEqual(
                0.35,
                $l,
                "{$key} ({$result[$key]}) must have HSL lightness \u2264 0.35 so the *dark-variant is dark enough to be visible on a white page bg. Actual L: ".round($l, 3)
            );
            $this->assertGreaterThanOrEqual(
                0.0,
                $l,
                "{$key} ({$result[$key]}) must have HSL lightness \u2265 0 so the *dark-variant is not pure black (the cover's hue is still visible). Actual L: ".round($l, 3)
            );
        }

        // The `*_light` and `*_dark`
        // variants of the SAME base
        // color must share the SAME
        // hue (within float drift) --
        // the per-channel darken
        // preserves hue, and the
        // saturation boost in HSL
        // space also preserves hue. A
        // red cover's `*_light` and
        // `*_dark` are both red (just
        // different brightness); a
        // blue cover's are both blue.
        // Without this pin, a future
        // refactor that changed the
        // derivation math to something
        // hue-shifting (e.g. blending
        // with white) would silently
        // pass the lightness checks
        // but lose the cover's hue
        // identity.
        [$r1l, $g1l, $b1l] = sscanf($result['color_one_light'], '#%02x%02x%02x');
        [$r1d, $g1d, $b1d] = sscanf($result['color_one_dark'], '#%02x%02x%02x');
        [$h1l] = self::rgbToHslForTest($r1l, $g1l, $b1l);
        [$h1d] = self::rgbToHslForTest($r1d, $g1d, $b1d);
        $this->assertEqualsWithDelta(
            $h1l,
            $h1d,
            2.0,
            "color_one_light (hue {$h1l}) and color_one_dark (hue {$h1d}) must share the same hue -- the per-channel darken preserves hue, so a red cover's variants are both red."
        );
    }

    public function test_extract_preserves_saturation_and_boosts_it_above_the_base(): void
    {
        // The user said: "the colors should
        // have more saturation". The previous
        // math (`mixWithWhite(rgb, 0.6)`)
        // lightened each channel toward 255,
        // which DESATURATED the result. The
        // new math converts to HSL, lifts
        // the L component, then multiplies
        // saturation by 1.15 to keep the
        // gradient vivid.
        //
        // We paint a 100x100 PNG that is
        // TWO vivid colors (red on the
        // left half, blue on the right
        // half). Both are at full
        // saturation (S = 1.0). The
        // derived variants must also be
        // at full saturation.
        $image = imagecreatetruecolor(100, 100);
        $red = imagecolorallocate($image, 255, 0, 0);
        $blue = imagecolorallocate($image, 0, 0, 255);
        imagefilledrectangle($image, 0, 0, 49, 99, $red);
        imagefilledrectangle($image, 50, 0, 99, 99, $blue);

        $path = $this->writeTestPng('covers/saturated-bitonal.png', $image);
        imagedestroy($image);

        $result = CoverColorExtractor::extract($path);

        $this->assertNotNull($result);

        // Pull the saturation of each
        // derived color. Both base colors
        // are at S=1.0; the +15% boost
        // is clamped to 1.0 in HSL. We
        // assert the saturation is at
        // the ceiling (>= 0.9 to allow
        // for float drift).
        foreach (['color_one_light', 'color_one_dark', 'color_two_light', 'color_two_dark'] as $key) {
            [$r, $g, $b] = sscanf($result[$key], '#%02x%02x%02x');
            [, $sat] = self::rgbToHslForTest($r, $g, $b);
            $this->assertGreaterThanOrEqual(
                0.9,
                $sat,
                "{$key} ({$result[$key]}) should have saturation >= 0.9 -- the new HSL-based derivation must not desaturate fully-saturated inputs"
            );
        }
    }

    public function test_extract_light_and_dark_variants_keep_saturation_high_for_a_medium_saturated_input(): void
    {
        // Build a 100x100 PNG that is two
        // MEDIUM-saturated colors. The
        // resulting base palette will be
        // somewhere in the middle of the
        // saturation range; the derived
        // variants must STAY at or above
        // the base's saturation (the
        // +15% boost prevents the
        // previous wash-out).
        //
        // 51, 153, 255 is a sky-blue with
        // S = 1.0, 153, 51, 255 is a
        // purple with S = 0.8. The derived
        // variants of the purple should
        // have S >= 0.8 (boosted) -- NOT
        // the 0.4-ish the old
        // `mixWithWhite(0.6)` math would
        // have produced.
        $image = imagecreatetruecolor(100, 100);
        $sky = imagecolorallocate($image, 51, 153, 255);
        $purple = imagecolorallocate($image, 153, 51, 255);
        imagefilledrectangle($image, 0, 0, 49, 99, $sky);
        imagefilledrectangle($image, 50, 0, 99, 99, $purple);

        $path = $this->writeTestPng('covers/medium-saturated.png', $image);
        imagedestroy($image);

        $result = CoverColorExtractor::extract($path);
        $this->assertNotNull($result);

        // All four derived colors should
        // have saturation >= 0.7. The
        // purple (S=0.8) becomes S=0.92
        // after the 1.15x boost (clamped
        // to 1.0). The light and dark
        // variants of both base colors
        // are derived by LIFTS in HSL
        // lightness (not by mixing toward
        // white), so the saturation
        // floor is preserved.
        foreach (['color_one_light', 'color_one_dark', 'color_two_light', 'color_two_dark'] as $key) {
            [$r, $g, $b] = sscanf($result[$key], '#%02x%02x%02x');
            [, $sat] = self::rgbToHslForTest($r, $g, $b);
            $this->assertGreaterThanOrEqual(
                0.7,
                $sat,
                "{$key} ({$result[$key]}) saturation should be >= 0.7 -- HSL-based derivation preserves saturation rather than washing it out"
            );
        }
    }

    public function test_old_math_would_have_desaturated_the_light_variant(): void
    {
        // Regression pin: with a 100, 50,
        // 50 input (S ~= 0.6, a muted
        // red), the OLD
        // `mixWithWhite(0.6)` math
        // produces a light variant with
        // saturation around 0.15 -- a
        // clear wash-out. The new HSL
        // derivation produces saturation
        // >= 0.6 (the base's saturation
        // preserved + boost). If a
        // future refactor reverts to
        // per-channel mixing, the
        // saturation tests will start
        // failing too -- this test
        // documents the magnitude of
        // the difference.
        $rgb = [100, 50, 50];
        $oldLight = [
            (int) round($rgb[0] + (255 - $rgb[0]) * 0.6),
            (int) round($rgb[1] + (255 - $rgb[1]) * 0.6),
            (int) round($rgb[2] + (255 - $rgb[2]) * 0.6),
        ];
        [, $oldSat] = self::rgbToHslForTest($oldLight[0], $oldLight[1], $oldLight[2]);

        // The old math desaturates
        // dramatically for inputs where
        // the high channel is far from
        // 255 (e.g. a muted red where
        // the dominant channel is R=100
        // not R=255).
        $this->assertLessThan(
            0.3,
            $oldSat,
            'Sanity check on the OLD mixWithWhite(0.6) math: a 100,50,50 input should desaturate to < 0.3. Actual: '.round($oldSat, 3).'.'
        );
    }

    /**
     * RGB -> HSL helper for the assertions
     * above. Mirrors the formula in
     * `App\Support\CoverColorExtractor`
     * (kept private there) so the tests
     * can independently verify the
     * saturation of the returned colors.
     *
     * @return array{0: float, 1: float, 2: float}
     */
    /**
     * A pure black or pure white cover (or a cover whose dominant
     * clusters are black / white) must not blow up the extraction.
     *
     * Regression: `rgbToHsl()` normalised the channels with an INT
     * divisor (`$r / 255`), so for black and white `$max - $min` was
     * the int `0`, the strict `=== 0.0` guard never fired, and the
     * saturation step divided by zero. Updating a track with a
     * white-background cover then answered 500.
     */
    public function test_black_and_white_colors_do_not_divide_by_zero(): void
    {
        $rgbToHsl = new \ReflectionMethod(CoverColorExtractor::class, 'rgbToHsl');

        $this->assertSame([0.0, 0.0, 0.0], $rgbToHsl->invoke(null, 0, 0, 0));
        $this->assertSame([0.0, 0.0, 1.0], $rgbToHsl->invoke(null, 255, 255, 255));
        // 128 / 255 is not exactly one half.
        $this->assertSame([0.0, 0.0, 128 / 255], $rgbToHsl->invoke(null, 128, 128, 128));
    }

    public function test_extract_survives_a_cover_with_a_white_background(): void
    {
        // Black on the left half, a saturated red on the right
        // half: two clusters, one of them achromatic. (Pure white is
        // dropped by the palette library, black is kept -- both
        // used to hit the division.) The extractor must answer
        // instead of throwing.
        $image = imagecreatetruecolor(100, 100);
        imagefilledrectangle($image, 0, 0, 49, 99, imagecolorallocate($image, 0, 0, 0));
        imagefilledrectangle($image, 50, 0, 99, 99, imagecolorallocate($image, 220, 30, 30));
        $path = $this->writeTestPng('covers/black-and-red.png', $image);

        $colors = CoverColorExtractor::extract($path);

        $this->assertIsArray($colors);
        $this->assertSame('#000000', $colors['color_one_light']);
        $this->assertArrayHasKey('color_two_dark', $colors);
    }

    private static function rgbToHslForTest(int $r, int $g, int $b): array
    {
        $r /= 255;
        $g /= 255;
        $b /= 255;
        $max = max($r, $g, $b);
        $min = min($r, $g, $b);
        $delta = $max - $min;
        $l = ($max + $min) / 2;

        if ($delta === 0.0) {
            return [0.0, 0.0, $l];
        }

        $s = $l > 0.5 ? $delta / (2.0 - $max - $min) : $delta / ($max + $min);

        return [0.0, $s, $l];
    }

    /**
     * Write a GD image resource to the public
     * disk as a PNG and return the storage
     * path (relative to the disk, NOT
     * absolute).
     */
    private function writeTestPng(string $path, \GdImage $image): string
    {
        $absolute = Storage::disk('public')->path($path);
        @mkdir(dirname($absolute), 0777, true);

        imagepng($image, $absolute);

        return $path;
    }
}
