<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default Filesystem Disk
    |--------------------------------------------------------------------------
    |
    | Here you may specify the default filesystem disk that should be used
    | by the framework. The "local" disk, as well as a variety of cloud
    | based disks are available to your application for file storage.
    |
    */

    'default' => env('FILESYSTEM_DISK', 'local'),

    /*
    |--------------------------------------------------------------------------
    | Filesystem Disks
    |--------------------------------------------------------------------------
    |
    | Below you may configure as many filesystem disks as necessary, and you
    | may even configure multiple disks for the same driver. Examples for
    | most supported storage drivers are configured here for reference.
    |
    | Supported drivers: "local", "ftp", "sftp", "s3"
    |
    */

    'disks' => [

        'local' => [
            'driver' => 'local',
            'root' => storage_path('app/private'),
            // Disabled: when `serve` is true, Laravel 11+ registers a
            // route at /storage/{path} that shadows the public disk's
            // symlink. Requests for files that exist on the public
            // disk work fine (the symlink serves them before Laravel
            // sees the request), but the moment a file is missing
            // the route kicks in, looks on the `local` disk, finds
            // nothing, and returns 403 (dev) / 404 (prod). We serve
            // the public disk via the `php artisan storage:link`
            // symlink, so the route is redundant and harmful here.
            'serve' => false,
            'throw' => false,
            'report' => false,
        ],

        'public' => [
            'driver' => 'local',
            'root' => storage_path('app/public'),
            'url' => rtrim((string) env('APP_URL', 'http://localhost'), '/').'/storage',
            'visibility' => 'public',
            'throw' => false,
            'report' => false,
        ],

        // Track audio (and the waveform peaks derived from it)
        // live here, NOT on the public disk.
        //
        // A track's `audio_path` is a 40-character random name, so
        // the file is unguessable -- but "unguessable" is not
        // "access control": anybody who learns the path (a log, a
        // backup, a screenshot) could download a PRIVATE track's
        // audio straight from the web server, bypassing the
        // visibility check that `AudioStreamController` enforces.
        //
        // This disk is NOT symlinked into `public/` and is never
        // served directly: the audio is streamed through
        // `AudioStreamController` (which 404s for private tracks
        // viewed by non-owners) and the peaks through
        // `AudioStreamController::peaks()`.
        'tracks' => [
            'driver' => 'local',
            'root' => storage_path('app/tracks'),
            'visibility' => 'private',
            'serve' => false,
            'throw' => false,
            'report' => false,
        ],

        's3' => [
            'driver' => 's3',
            'key' => env('AWS_ACCESS_KEY_ID'),
            'secret' => env('AWS_SECRET_ACCESS_KEY'),
            'region' => env('AWS_DEFAULT_REGION'),
            'bucket' => env('AWS_BUCKET'),
            'url' => env('AWS_URL'),
            'endpoint' => env('AWS_ENDPOINT'),
            'use_path_style_endpoint' => env('AWS_USE_PATH_STYLE_ENDPOINT', false),
            'throw' => false,
            'report' => false,
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Symbolic Links
    |--------------------------------------------------------------------------
    |
    | Here you may configure the symbolic links that will be created when the
    | `storage:link` Artisan command is executed. The array keys should be
    | the locations of the links and the values should be their targets.
    |
    */

    'links' => [
        public_path('storage') => storage_path('app/public'),
    ],

];
