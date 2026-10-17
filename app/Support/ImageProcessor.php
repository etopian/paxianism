<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Intervention\Image\Drivers\Gd\Driver as GdDriver;
use Intervention\Image\Encoders\JpegEncoder;
use Intervention\Image\ImageManager;
use Throwable;

/**
 * Server-side image processing for profile avatars
 * and banners. The JS cropper on the edit modal
 * already produces a correctly-cropped image at the
 * target aspect ratio, so this processor's job is
 * just to:
 *
 *   1. Resize the image to the configured output
 *      dimensions (keeping the aspect ratio).
 *   2. Re-encode as JPEG at the configured quality
 *      (so the file size stays small).
 *   3. Return the final, optimized file.
 *
 * The processor intentionally does NOT crop: the
 * JS cropper is the source of truth for the focal
 * point, and the user has already positioned the
 * focus of the original image before upload. The
 * server only enforces the maximum output size.
 *
 * Failure handling: any error inside the processor
 * is caught and logged. The caller (the action
 * class) gets back the ORIGINAL file in that case,
 * so a processor bug doesn't block the upload --
 * it just means the stored image is the un-resized
 * original. The whole point of the resize is to
 * keep file sizes small, not to enforce correctness.
 *
 * The processor is stateless and lives in `Support`
 * (not `Services`) so it's a "side-effecty
 * utility" rather than a domain service. Tests can
 * construct it directly.
 */
class ImageProcessor
{
    /**
     * Process an uploaded image for the given slot.
     * Returns the bytes of the final image plus its
     * extension ("jpg" for everything, since the
     * encoder normalizes PNG-with-alpha into JPEG).
     *
     * If the slot is unknown or processing fails,
     * the original file's bytes are returned so the
     * upload doesn't get blocked by a processor bug.
     *
     * @param  'avatar'|'banner'|'community_avatar'|'community_banner'  $slot
     * @return array{bytes: string, extension: string}
     */
    public function process(UploadedFile $file, string $slot): array
    {
        $originalBytes = file_get_contents($file->getRealPath());
        if ($originalBytes === false) {
            return ['bytes' => '', 'extension' => 'jpg'];
        }

        $config = $this->configFor($slot);
        if ($config === null) {
            return ['bytes' => $originalBytes, 'extension' => $this->extensionFor($file)];
        }

        try {
            $manager = new ImageManager(new GdDriver);
            $image = $manager->decodePath($file->getRealPath());

            $image->scaleDown(
                $config['output_width'],
                $config['output_height'],
            );

            $encoder = new JpegEncoder(quality: $config['output_quality']);
            $encoded = $image->encode($encoder);

            return ['bytes' => $encoded->toString(), 'extension' => 'jpg'];
        } catch (Throwable $e) {
            Log::warning('ImageProcessor: failed to process image, storing original', [
                'slot' => $slot,
                'error' => $e->getMessage(),
            ]);

            return ['bytes' => $originalBytes, 'extension' => $this->extensionFor($file)];
        }
    }

    /**
     * Resolve the resize config for a known slot.
     * Returns null for an unknown slot so the caller
     * can store the file as-is.
     *
     * @return array{output_width: int, output_height: int, output_quality: int}|null
     */
    private function configFor(string $slot): ?array
    {
        $config = config("media.{$slot}");

        if (! is_array($config)) {
            return null;
        }
        if (! isset($config['output_width'], $config['output_height'], $config['output_quality'])) {
            return null;
        }

        return [
            'output_width' => (int) $config['output_width'],
            'output_height' => (int) $config['output_height'],
            'output_quality' => (int) $config['output_quality'],
        ];
    }

    /**
     * Fallback extension when the processor gives up
     * and stores the original file. Defaults to "jpg"
     * because it's the most common case; the upload
     * rules already accept JPEG and PNG.
     */
    private function extensionFor(UploadedFile $file): string
    {
        $ext = strtolower($file->getClientOriginalExtension());

        return in_array($ext, ['jpg', 'jpeg', 'png'], true) ? 'jpg' : 'jpg';
    }
}
