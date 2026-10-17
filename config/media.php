<?php

declare(strict_types=1);

return [
    /*
    |--------------------------------------------------------------------------
    | Allowed audio MIME types
    |--------------------------------------------------------------------------
    |
    | Subset of audio formats the browser can play natively. We serve the
    | original file as-is (no transcoding in MVP), so the upload's MIME has
    | to match what the <audio> element can render.
    |
    */
    'audio' => [
        'mimes' => [
            'audio/mpeg',
            'audio/mp4',
            'audio/ogg',
            'audio/wav',
            'audio/x-wav',
            'audio/webm',
            'audio/flac',
        ],

        // 50 MB
        'max_bytes' => 50 * 1024 * 1024,
    ],

    /*
    |--------------------------------------------------------------------------
    | Allowed cover-image MIME types
    |--------------------------------------------------------------------------
    |
    | Kept narrow for the MVP. JPEG and PNG cover everything musicians
    | actually use today.
    |
    */
    'cover' => [
        'mimes' => [
            'image/jpeg',
            'image/png',
        ],

        // 50 MB
        //
        // Matches the audio cap so users who
        // upload a high-resolution cover (e.g.
        // a 5000x5000px album-art image
        // straight out of Photoshop) aren't
        // rejected. The image is downscaled
        // client-side / sized down by the
        // browser before it's stored, so the
        // large original rarely lands in the
        // DB -- but the user shouldn't have
        // to pre-shrink their cover to fit
        // a 2 MB cap. Note that PHP's default
        // `upload_max_filesize` (2M) and
        // `post_max_size` (8M) still apply at
        // the SAPI layer; bump them in php.ini
        // (or via `php -d upload_max_filesize=50M
        // -d post_max_size=60M artisan serve`
        // during local dev) the same way you
        // would for the audio file. See
        // `.env.example` for the recommended
        // values.
        'max_bytes' => 50 * 1024 * 1024,
    ],

    /*
    |--------------------------------------------------------------------------
    | Profile avatar image (used on the public profile page header)
    |--------------------------------------------------------------------------
    |
    | Same format whitelist as the cover (JPEG / PNG). The avatar is
    | SQUARE (1:1) and matches SoundCloud's circular avatar shape.
    |
    | The "expected size" of the stored file is defined as:
    |
    |   - `output_size` (1024) is the longest side in pixels
    |   - `output_width` and `output_height` are the explicit
    |     pixel dimensions of the stored file (1024x1024, the
    |     1:1 square that `output_size` describes)
    |   - `output_quality` is the JPEG quality (85)
    |
    | The Cropt.js cropper exports the cropped image at exactly
    | `output_size` (longest side) with the aspect ratio derived
    | from `viewport_width` / `viewport_height`. The server-side
    | `App\Support\ImageProcessor` re-validates the same
    | dimensions so a hand-crafted request can't bypass the
    | cropper.
    |
    */
    'avatar' => [
        'mimes' => [
            'image/jpeg',
            'image/png',
        ],

        // 50 MB -- large enough to let the JS cropper
        // extract a high-quality crop from the original
        // (the cropper works in the browser, so the full
        // file doesn't need to land on disk). The
        // component rule's `max:` is derived from this
        // in KB (51200).
        'max_bytes' => 50 * 1024 * 1024,

        // Square (1:1) -- matches SoundCloud's circular
        // avatar.
        'aspect_ratio' => 1.0,

        // On-screen crop box size (in pixels). The
        // viewport's `width / height` ratio is the
        // aspect ratio the user is locked to. 250x250
        // fits comfortably inside the 480px-wide modal
        // content area.
        'viewport_width' => 250,
        'viewport_height' => 250,

        // The Cropt "stage" the image is shown
        // inside (the `boundary`). MUST be at
        // least as big as the viewport in both
        // dimensions -- otherwise the crop box
        // can't be panned over the image. 320x320
        // is the Cropt CSS default and gives
        // 70px of panning room around the 250x250
        // viewport.
        'boundary_width' => 320,
        'boundary_height' => 320,

        // Longest side of the OUTPUT file in pixels.
        // Cropt.js uses this as the `size` argument to
        // `toBlob(size, type, quality)` -- the
        // resulting Blob is `(size, size/aspect_ratio)`
        // (or `(size*aspect_ratio, size)` if the
        // viewport is taller than wide). For 1:1, both
        // sides end up at 1024.
        'output_size' => 1024,

        // Explicit output dimensions of the stored
        // file. These MUST match what Cropt's toBlob
        // produces for the configured `output_size`
        // and `aspect_ratio`:
        //
        //   - 1:1 -> 1024x1024 (output_size, output_size)
        'output_width' => 1024,
        'output_height' => 1024,
        'output_quality' => 85,
    ],

    /*
    |--------------------------------------------------------------------------
    | Profile banner image (used on the public profile page hero)
    |--------------------------------------------------------------------------
    |
    | Same format whitelist as the cover (JPEG / PNG). The
    | banner is WIDE (6:1) and matches the profile hero's
    | rendered shape on desktop.
    |
    | The "expected size" of the stored file is defined as:
    |
    |   - `output_size` (2480) is the longest side in pixels
    |   - `output_width` and `output_height` are the explicit
    |     pixel dimensions of the stored file (2480x413, the
    |     6.006:1 rectangle that `output_size` and the
    |     6:1 viewport produce -- 2480 / 6 = 413.33,
    |     canvas rounds down to 413)
    |   - `output_quality` is the JPEG quality (85)
    |
    | 2480 is the standard 2x retina width for a 1240-wide
    | hero (the page is capped at 1240px max-width). The
    | Cropt.js cropper exports the cropped image at exactly
    | `output_size` (longest side) with the aspect ratio
    | derived from `viewport_width` / `viewport_height`.
    |
    | The cap is 50 MB so the user can drag-crop a high-
    | resolution original (e.g. a 5000x3000 landscape
    | photo) before the cropped result is sent to the
    | server. The temp-upload cap in
    | `config/livewire.php` is 50 MB, so the banner cap
    | matches. Note that PHP's SAPI default
    | `upload_max_filesize` (2M) and `post_max_size` (8M)
    | still apply at the request layer; bump them in
    | `php.ini` (or via `php -d upload_max_filesize=50M
    | -d post_max_size=60M artisan serve` during local
    | dev) the same way you would for a 50 MB audio file.
    | See `.env.example` for the recommended values.
    |
    */
    'banner' => [
        'mimes' => [
            'image/jpeg',
            'image/png',
        ],

        // 50 MB -- large enough to let the JS cropper
        // extract a high-quality crop from the original
        // (the cropper works in the browser, so the full
        // file doesn't need to land on disk).
        'max_bytes' => 50 * 1024 * 1024,

        // 6:1 -- the hero is wide and short, so the
        // user positions the focus point of the original
        // image inside a 6:1 viewport. Matches the
        // rendered shape of the hero on desktop.
        'aspect_ratio' => 6.0,

        // On-screen crop box size (in pixels). The
        // viewport's `width / height` ratio is the
        // aspect ratio the user is locked to. 432x72
        // fills almost all of the 480px-wide modal
        // content area at 6:1.
        'viewport_width' => 432,
        'viewport_height' => 72,

        // The Cropt "stage" the image is shown
        // inside (the `boundary`). MUST be at
        // least as big as the viewport in both
        // dimensions -- otherwise the crop box
        // can't be panned over the image. The
        // Cropt CSS hardcodes the boundary to
        // 320x320 (square), which is too narrow
        // for a 6:1 banner. We override it to
        // 480x96: fills the 480px modal content
        // width AND gives 24px of vertical
        // panning room above the 72px viewport.
        'boundary_width' => 480,
        'boundary_height' => 96,

        // Longest side of the OUTPUT file in pixels.
        // Cropt.js uses this as the `size` argument to
        // `toBlob(size, type, quality)` -- the
        // resulting Blob is `(size, size/aspect_ratio)`
        // for a wider-than-tall viewport. For 6:1,
        // that's `(2480, 413)` (the canvas rounds
        // 413.33 down to 413).
        'output_size' => 2480,

        // Explicit output dimensions of the stored
        // file. These MUST match what Cropt's toBlob
        // produces for the configured `output_size`
        // and `aspect_ratio`:
        //
        //   - 6:1 -> 2480x413 (output_size, round(output_size / 6))
        'output_width' => 2480,
        'output_height' => 413,
        'output_quality' => 85,
    ],

    /*
    |--------------------------------------------------------------------------
    | Community avatar image (used on the public community page header)
    |--------------------------------------------------------------------------
    |
    | Same shape as the user avatar: JPEG / PNG, 1:1
    | aspect ratio, stored at deterministic paths
    | (`community-avatars/{id}.{ext}`). The
    | SoundCloud-style community header renders the
    | avatar as a small square at the bottom-left
    | of the banner overlay (or in the no-banner
    | stacked layout).
    |
    */
    'community_avatar' => [
        'mimes' => [
            'image/jpeg',
            'image/png',
        ],

        'max_bytes' => 50 * 1024 * 1024,
        'aspect_ratio' => 1.0,

        'viewport_width' => 250,
        'viewport_height' => 250,
        'boundary_width' => 320,
        'boundary_height' => 320,

        'output_size' => 1024,
        'output_width' => 1024,
        'output_height' => 1024,
        'output_quality' => 85,
    ],

    /*
    |--------------------------------------------------------------------------
    | Community banner image (used on the public community page hero)
    |--------------------------------------------------------------------------
    |
    | Same shape as the user banner: 6:1, JPEG / PNG,
    | 2480x413 stored output. Renders as the
    | background of the community header on the
    | feed page.
    |
    */
    'community_banner' => [
        'mimes' => [
            'image/jpeg',
            'image/png',
        ],

        'max_bytes' => 50 * 1024 * 1024,
        'aspect_ratio' => 6.0,

        'viewport_width' => 432,
        'viewport_height' => 72,
        'boundary_width' => 480,
        'boundary_height' => 96,

        'output_size' => 2480,
        'output_width' => 2480,
        'output_height' => 413,
        'output_quality' => 85,
    ],

    /*
    |--------------------------------------------------------------------------
    | ffmpeg / ffprobe
    |--------------------------------------------------------------------------
    |
    | Binary paths. Override via MEDIA_FFMPEG_PATH / MEDIA_FFPROBE_PATH env
    | variables (e.g., on macOS via Homebrew, or when packaging a specific
    | version of ffmpeg in a Docker image).
    |
    */
    'ffmpeg' => [
        'binary' => env('MEDIA_FFMPEG_PATH', 'ffmpeg'),
        'ffprobe_binary' => env('MEDIA_FFPROBE_PATH', 'ffprobe'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Waveform peaks
    |--------------------------------------------------------------------------
    |
    | The ProcessTrackAudio job decodes uploaded audio to mono PCM at the
    | configured sample rate, then bucketed into peaks_bucket_count peaks.
    | WaveSurfer.js renders these in the player.
    |
    */
    'peaks' => [
        'bucket_count' => 512,
        'sample_rate' => 8000,
    ],
];
