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
