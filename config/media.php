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
    | Same format whitelist as the cover (JPEG / PNG). Avatars
    | are SQUARE (1:1) so the JS cropper locks the aspect
    | ratio and the server-side resize downsizes to the
    | `output_width` below (longest side; the image keeps
    | its aspect ratio and the file is stored as JPEG with
    | the quality below).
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

        // Resized to 1024x1024 on upload. Large enough
        // for retina; small enough to keep the file
        // under ~150 KB after JPEG compression.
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
    | aspect ratio (6:1) matches the profile hero's rendered
    | shape -- the JS cropper locks this ratio so the user
    | drags the focus point of the original image inside a
    | 6:1 viewport. The server-side resize downsizes to
    | `output_width` (longest side, keeping the aspect
    | ratio) and stores as JPEG.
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

        // Resized to 2480x413 on upload. 2480 is the
        // standard 2x retina width for a 1240-wide hero
        // (the page is capped at 1240px max-width).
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
