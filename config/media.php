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
    | Profile banner image (used on the public profile page hero)
    |--------------------------------------------------------------------------
    |
    | Same format whitelist as the cover (JPEG / PNG). The cap is
    | higher than the avatar's 2 MB because banners render at
    | ~1240x200 in the hero and can benefit from a bit more
    | resolution / compression headroom, but the cap is still
    | well under the SAPI defaults so a banner upload doesn't
    | require bumping `php.ini` for a local `artisan serve`.
    |
    */
    'banner' => [
        'mimes' => [
            'image/jpeg',
            'image/png',
        ],

        // 5 MB -- enough for a 1240-wide hero without
        // pushing the file into "this is a photo album"
        // territory. The component rule's `max:` is
        // derived from this in KB (5120).
        'max_bytes' => 5 * 1024 * 1024,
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
