<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Application Name
    |--------------------------------------------------------------------------
    |
    | This value is the name of your application, which will be used when the
    | framework needs to place the application's name in a notification or
    | other UI elements where an application name needs to be displayed.
    |
    */

    'name' => env('APP_NAME', 'Paxianism'),

    /*
    |--------------------------------------------------------------------------
    | Application Environment
    |--------------------------------------------------------------------------
    |
    | This value determines the "environment" your application is currently
    | running in. This may determine how you prefer to configure various
    | services the application utilizes. Set this in your ".env" file.
    |
    */

    'env' => env('APP_ENV', 'production'),

    /*
    |--------------------------------------------------------------------------
    | Application Debug Mode
    |--------------------------------------------------------------------------
    |
    | When your application is in debug mode, detailed error messages with
    | stack traces will be shown on every error that occurs within your
    | application. If disabled, a simple generic error page is shown.
    |
    */

    'debug' => (bool) env('APP_DEBUG', false),

    /*
    |--------------------------------------------------------------------------
    | Application URL
    |--------------------------------------------------------------------------
    |
    | This URL is used by the console to properly generate URLs when using
    | the Artisan command line tool. You should set this to the root of
    | the application so that it's available within Artisan commands.
    |
    */

    'url' => env('APP_URL', 'http://localhost'),

    /*
    |--------------------------------------------------------------------------
    | Embedded Player
    |--------------------------------------------------------------------------
    |
    | The `frame-ancestors` value of the Content-Security-Policy that
    | the embeddable player (`/embed/{track}`) is served with. It
    | decides which sites may put the player in an iframe:
    |
    |   '*'                              -- any site may embed it (default)
    |   'https://blog.example.com'      -- one site only
    |   "'self' https://blog.example.com" -- a list
    |
    | See docs/EMBEDDING.md in the repository root for the webserver
    | configuration that goes with it.
    |
    */

    'embed_frame_ancestors' => env('EMBED_FRAME_ANCESTORS', '*'),

    /*
    |--------------------------------------------------------------------------
    | Content Security Policy
    |--------------------------------------------------------------------------
    |
    | The response headers every page carries. The policy is the
    | backstop that limits what a successful XSS injection can do,
    | so it is applied by `App\Http\Middleware\SecurityHeaders`.
    |
    | The directives are deliberately permissive about INLINE scripts
    | and styles (`'unsafe-inline'`): the app ships inline Alpine
    | expressions, inline `x-bind:style` rules and Livewire's inline
    | bootstrap script. Everything else is locked to the app's own
    | origin.
    |
    | `frame-ancestors 'self'` keeps the app unframable (the same
    | rule as Laravel's `X-Frame-Options: SAMEORIGIN`). The embed
    | route replaces it with a permissive value -- see
    | `App\Http\Middleware\AllowEmbedding`.
    |
    | Set `CSP_ENABLED=false` to turn the policy off. The local
    | development server needs it off: the Vite dev server serves
    | its assets from another origin and uses inline eval for the
    | hot module replacement.
    |
    */

    'csp' => [
        'enabled' => env('CSP_ENABLED', true),

        // Extra origins allowed in `connect-src`, on top of the
        // broadcaster's own socket (which `SecurityHeaders` adds at
        // request time). Space or comma separated, e.g.
        // `CSP_CONNECT_SRC="wss://ws.paxianism.com"`.
        'connect_src_extra' => env('CSP_CONNECT_SRC', ''),

        'directives' => [
            'default-src' => "'self'",
            // The nonce of the request is added by the
            // `SecurityHeaders` middleware -- the inline scripts
            // of the page (the anti-flicker script, Flux's
            // appearance script, Livewire's bootstrap script) carry
            // it, so `'unsafe-inline'` is not needed.
            'script-src' => "'self' https://challenges.cloudflare.com",
            // The inline STYLE attributes (Alpine's `x-bind:style`)
            // still need `'unsafe-inline'`: a nonce in this
            // directive would switch `'unsafe-inline'` off.
            'style-src' => "'self' 'unsafe-inline'",
            'img-src' => "'self' data: blob: https:",
            'media-src' => "'self' blob:",
            'font-src' => "'self' data:",
            // The WebSocket origin of the broadcaster (Laravel Reverb)
            // is appended by `SecurityHeaders` at REQUEST time -- see
            // the note there: this file is loaded before
            // broadcasting.php / reverb.php (alphabetical order), so
            // computing it here would always yield 'self' alone.
            'connect-src' => "'self'",
            // Cloudflare Turnstile (docs/TURNSTILE.md): the widget
            // renders INSIDE a Cloudflare-hosted iframe, so its
            // origin must be allowed here even though the page
            // itself is never framed.
            'frame-src' => "'self' https://challenges.cloudflare.com",
            'object-src' => "'none'",
            'base-uri' => "'self'",
            'form-action' => "'self'",
            'frame-ancestors' => "'self'",
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Application Timezone
    |--------------------------------------------------------------------------
    |
    | Here you may specify the default timezone for your application, which
    | will be used by the PHP date and date-time functions. The timezone
    | is set to "UTC" by default as it is suitable for most use cases.
    |
    */

    'timezone' => 'UTC',

    /*
    |--------------------------------------------------------------------------
    | Application Locale Configuration
    |--------------------------------------------------------------------------
    |
    | The application locale determines the default locale that will be used
    | by Laravel's translation / localization methods. This option can be
    | set to any locale for which you plan to have translation strings.
    |
    */

    'locale' => env('APP_LOCALE', 'en'),

    'fallback_locale' => env('APP_FALLBACK_LOCALE', 'en'),

    'faker_locale' => env('APP_FAKER_LOCALE', 'en_US'),

    /*
    |--------------------------------------------------------------------------
    | Encryption Key
    |--------------------------------------------------------------------------
    |
    | This key is utilized by Laravel's encryption services and should be set
    | to a random, 32 character string to ensure that all encrypted values
    | are secure. You should do this prior to deploying the application.
    |
    */

    'cipher' => 'AES-256-CBC',

    'key' => env('APP_KEY'),

    'previous_keys' => [
        ...array_filter(
            explode(',', (string) env('APP_PREVIOUS_KEYS', '')),
        ),
    ],

    /*
    |--------------------------------------------------------------------------
    | Maintenance Mode Driver
    |--------------------------------------------------------------------------
    |
    | These configuration options determine the driver used to determine and
    | manage Laravel's "maintenance mode" status. The "cache" driver will
    | allow maintenance mode to be controlled across multiple machines.
    |
    | Supported drivers: "file", "cache", "array"
    |
    */

    'maintenance' => [
        'driver' => env('APP_MAINTENANCE_DRIVER', 'file'),
        'store' => env('APP_MAINTENANCE_STORE', 'database'),
    ],

];
