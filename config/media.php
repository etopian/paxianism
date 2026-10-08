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

        // 2 MB
        'max_bytes' => 2 * 1024 * 1024,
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
