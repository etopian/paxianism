<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Typesense server
    |--------------------------------------------------------------------------
    |
    | The settings of the Typesense server the platform searches through
    | (Laravel Scout's Typesense driver). They are read from the
    | environment, so the same code runs against a local server, a
    | container and a hosted cluster without a change.
    |
    | `api-address` is the address the server BINDS to -- `0.0.0.0`
    | means "every interface". The client does not connect to it; it
    | connects to `host` below.
    |
    | The first five keys are the SERVER's own settings (they belong
    | in the Typesense server's configuration file); the last three
    | are the CLIENT's. The client settings are ALSO read in
    | `config/scout.php` -- with `env()`, because the config files
    | are loaded in alphabetical order and `config('typesense.*')`
    | would not be resolved yet when `scout.php` is read.
    |
    */

    'api-address' => env('TYPESENSE_API_ADDRESS', '0.0.0.0'),

    'api-port' => env('TYPESENSE_API_PORT', 8108),

    'data-dir' => env('TYPESENSE_DATA_DIR', '/var/lib/typesense'),

    'api-key' => env('TYPESENSE_API_KEY', 'change-me'),

    'log-dir' => env('TYPESENSE_LOG_DIR', '/var/log/typesense'),

    /*
    |--------------------------------------------------------------------------
    | Client address
    |--------------------------------------------------------------------------
    |
    | The address the CLIENT (the application) connects to. On the same
    | machine that is the loopback -- the server's `0.0.0.0` is the
    | bind address, not a destination.
    |
    */

    'host' => env('TYPESENSE_HOST', '127.0.0.1'),

    'port' => env('TYPESENSE_PORT', '8108'),

    'protocol' => env('TYPESENSE_PROTOCOL', 'http'),

];
