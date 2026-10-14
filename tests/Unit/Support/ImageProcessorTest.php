<?php

declare(strict_types=1);

namespace Tests\Unit\Support;

use App\Support\ImageProcessor;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class ImageProcessorTest extends TestCase
{
    public function test_processes_avatar_to_configured_output_dimensions(): void
    {
        // A 2000x2000 PNG (a typical high-res
        // avatar) is processed down to the
        // configured 1024x1024 output. The
        // processor uses `scaleDown`, so the
        // image keeps its aspect ratio and the
        // longest side is capped at the
        // configured output width.
        $file = UploadedFile::fake()->image('avatar.png', 2000, 2000);

        $result = (new ImageProcessor)->process($file, 'avatar');

        $this->assertSame('jpg', $result['extension']);
        $this->assertNotEmpty($result['bytes']);

        // Write the bytes to a temp file so we
        // can read them back through the GD
        // driver and confirm the dimensions are
        // actually 1024x1024.
        $tmp = tempnam(sys_get_temp_dir(), 'avatar_');
        file_put_contents($tmp, $result['bytes']);
        $size = getimagesize($tmp);
        unlink($tmp);

        $this->assertNotFalse($size);
        $this->assertSame(1024, $size[0]);
        $this->assertSame(1024, $size[1]);
    }

    public function test_processes_banner_to_configured_output_dimensions(): void
    {
        // A 3000x500 PNG (6:1, matches the
        // banner aspect ratio) is processed
        // down to fit within the configured
        // 2480x413 banner cap. The result is
        // not exactly 2480x413 because 2480/413
        // is not exactly 6:1 -- the closest
        // integer fit is 2478x413. We assert
        // the result is within 2 pixels of the
        // cap on each dimension so a future
        // tweak to the cap is caught (the cap
        // IS the contract; a one-off rounding
        // is allowed).
        $file = UploadedFile::fake()->image('banner.png', 3000, 500);

        $result = (new ImageProcessor)->process($file, 'banner');

        $this->assertSame('jpg', $result['extension']);
        $this->assertNotEmpty($result['bytes']);

        $tmp = tempnam(sys_get_temp_dir(), 'banner_');
        file_put_contents($tmp, $result['bytes']);
        $size = getimagesize($tmp);
        unlink($tmp);

        $this->assertNotFalse($size);
        $this->assertEqualsWithDelta(2480, $size[0], 2, 'banner width should be within 2px of 2480');
        $this->assertEqualsWithDelta(413, $size[1], 2, 'banner height should be within 2px of 413');
    }

    public function test_processed_jpeg_is_smaller_than_a_photo_like_png(): void
    {
        // The GD fake's PNG is a solid colour,
        // so it's tiny (~3 KB) and not a
        // representative comparison. Real
        // photos compress poorly as PNG (a 5
        // MB JPEG of a landscape can balloon
        // to 50+ MB as PNG). Build a noisier
        // source by drawing random pixels, so
        // the test mirrors the photo case
        // (the case the processor actually has
        // to handle in production).
        $path = tempnam(sys_get_temp_dir(), 'avatar_').'.png';
        $img = imagecreatetruecolor(2000, 2000);
        for ($y = 0; $y < 2000; $y++) {
            for ($x = 0; $x < 2000; $x++) {
                imagesetpixel($img, $x, $y, imagecolorallocate(
                    $img,
                    random_int(0, 255),
                    random_int(0, 255),
                    random_int(0, 255),
                ));
            }
        }
        imagepng($img, $path);
        imagedestroy($img);

        $file = new UploadedFile($path, 'avatar.png', 'image/png', null, true);

        $originalSize = filesize($file->getRealPath());
        $result = (new ImageProcessor)->process($file, 'avatar');
        $processedSize = strlen($result['bytes']);

        unlink($path);

        $this->assertGreaterThan(
            100_000,
            $originalSize,
            'A noisy 2000x2000 PNG should be at least 100 KB',
        );
        $this->assertLessThan(
            $originalSize,
            $processedSize,
            'The re-encoded JPEG should be smaller than the noisy PNG',
        );
    }

    public function test_unknown_slot_returns_original_bytes(): void
    {
        // If the slot isn't in the config, the
        // processor should return the file as-is
        // so the caller can still store it. The
        // extension follows the file's original
        // extension (so the path stays
        // recognisable in the storage dir).
        $file = UploadedFile::fake()->image('mystery.png', 800, 600);
        $originalBytes = file_get_contents($file->getRealPath());

        $result = (new ImageProcessor)->process($file, 'unknown-slot');

        $this->assertSame($originalBytes, $result['bytes']);
    }

    public function test_processed_jpeg_starts_with_jpeg_magic_bytes(): void
    {
        // The JPEG signature is FF D8 FF.
        // Pinning the magic bytes guards
        // against a future change to a
        // different encoder format silently
        // changing the output file type
        // (e.g. switching to WebP, which has
        // different magic bytes).
        $file = UploadedFile::fake()->image('avatar.png', 200, 200);

        $result = (new ImageProcessor)->process($file, 'avatar');

        $this->assertSame("\xFF\xD8\xFF", substr($result['bytes'], 0, 3));
    }
}
