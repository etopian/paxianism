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

    public function test_extract_returns_two_distinct_hex_strings_for_a_bi_tonal_image(): void
    {
        // The contract the user asked for:
        // "the gradient on the track should
        // be between two colors found in the
        // image, both should be storeed."
        //
        // We build a 100x100 PNG that is
        // EXACTLY two solid colors: red on
        // the left half, blue on the right
        // half. After quantization, the
        // library must return two
        // DISTINCT colors (not one color
        // twice, not a mix / darken
        // variant of one color).
        //
        // We assert that:
        //
        //   - the return value is NOT null
        //     (extraction succeeded)
        //   - the shape is exactly
        //     `{ color_one, color_two }`
        //     (not the previous
        //     `{ dominant, light, dark }`)
        //   - both values are valid 7-char
        //     lowercase hex strings
        //   - the two values are DIFFERENT
        //     (we painted two distinct
        //     colors; the extractor must
        //     surface both)
        //   - both values fall inside the
        //     red/blue color spaces (rounds
        //     out the "found in the image"
        //     contract: the returned
        //     colors are clearly derived
        //     from the source pixels, not
        //     from a synthetic palette).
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
            ['color_one', 'color_two'],
            array_keys($result),
            'Extractor must return a { color_one, color_two } shape (not the old { dominant, light, dark })',
        );
        $this->assertMatchesRegularExpression(
            '/^#[0-9a-f]{6}$/',
            $result['color_one'],
            'color_one must be a 7-char lowercase hex string',
        );
        $this->assertMatchesRegularExpression(
            '/^#[0-9a-f]{6}$/',
            $result['color_two'],
            'color_two must be a 7-char lowercase hex string',
        );
        $this->assertNotSame(
            $result['color_one'],
            $result['color_two'],
            'color_one and color_two must be different for a bi-tonal image (both are real pixel clusters in the image, not synthetic variants)',
        );

        // Both returned colors must be
        // recognisably red-ish OR
        // blue-ish. We allow a generous
        // tolerance for MMCQ's
        // quantisation (the library
        // clusters the image into 2
        // representative colors but may
        // pick slightly off-center values
        // for the cluster centroids). The
        // red must be in the warm half of
        // the color wheel (R > B) and the
        // blue must be in the cool half
        // (B > R) -- that proves the
        // colors were actually pulled from
        // the image we painted, not from
        // a generic palette.
        [$r1, $g1, $b1] = sscanf($result['color_one'], '#%02x%02x%02x');
        [$r2, $g2, $b2] = sscanf($result['color_two'], '#%02x%02x%02x');

        $colorOneIsWarm = $r1 > $b1;
        $colorOneIsCool = $b1 > $r1;
        $colorTwoIsWarm = $r2 > $b2;
        $colorTwoIsCool = $b2 > $r2;

        $this->assertTrue(
            $colorOneIsWarm xor $colorOneIsCool,
            "color_one ({$result['color_one']}) must be either warm (R > B) or cool (B > R) — not neutral",
        );
        $this->assertTrue(
            $colorTwoIsWarm xor $colorTwoIsCool,
            "color_two ({$result['color_two']}) must be either warm (R > B) or cool (B > R) — not neutral",
        );
        $this->assertNotSame(
            $colorOneIsWarm,
            $colorTwoIsWarm,
            'color_one and color_two must be on opposite sides of the warm/cool axis (the test image is red on one half and blue on the other — the two returned colors must reflect that)',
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
