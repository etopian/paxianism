<?php

declare(strict_types=1);
use App\Support\GeoIp;

return [

    /*
    |--------------------------------------------------------------------------
    | The audience analytics
    |--------------------------------------------------------------------------
    |
    | The analytics answer one question for an artist: WHO listened to my
    | music? The answer is AGGREGATED -- the countries, the cities, the
    | sources -- and never a list of listeners. The platform does not
    | store an IP address (the dedupe token is a hash of it), and it
    | never stores a listener's identity next to a play.
    |
    | The geography comes from the PROXY, not from a geo database: the
    | edge (Cloudflare, CloudFront) or the reverse proxy (nginx with
    | the GeoIP module) resolves the address and passes the result in a
    | header. That keeps the app free of a MaxMind database and of a
    | paid dependency -- and it means the address never reaches PHP.
    |
    | The header names are a LIST: the first one the proxy sets wins,
    | so the same deployment works behind Cloudflare and behind nginx.
    |
    */

    'enabled' => (bool) env('ANALYTICS_ENABLED', true),

    /*
    |--------------------------------------------------------------------------
    | The geocoding database
    |--------------------------------------------------------------------------
    |
    | The GeoLite2 country database (MaxMind) ships with the project, so
    | a fresh checkout can geocode without a setup step. The file is
    | compressed; the application unpacks it once into the storage
    | directory and reads it from there.
    |
    | See resources/geoip/README.md for the source and the attribution.
    |
    */

    'geoip' => [
        'source' => env('ANALYTICS_GEOIP_SOURCE', resource_path('geoip/'.GeoIp::DATABASE_FILE)),
        'cache' => env('ANALYTICS_GEOIP_CACHE', storage_path('app/geoip/'.GeoIp::UNPACKED_DATABASE_FILE)),
    ],

    /*
    |--------------------------------------------------------------------------
    | The headers the proxy resolves the address with
    |--------------------------------------------------------------------------
    |
    | The country is an ISO 3166-1 alpha-2 code ("EG"). The header is
    | optional: when the proxy does not set it, the address is looked
    | up in the geocoding database below.
    |
    */

    'country_headers' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('ANALYTICS_COUNTRY_HEADERS', 'CF-IPCountry,X-Country-Code,X-Geo-Country,CloudFront-Viewer-Country')),
    ))),

    /*
    |--------------------------------------------------------------------------
    | The window of the analytics
    |--------------------------------------------------------------------------
    |
    | How many days the audience pages look at. The lifetime totals are
    | always shown next to the windowed ones, so a track that was played
    | a year ago is not hidden by the window.
    |
    */

    'window_days' => (int) env('ANALYTICS_WINDOW_DAYS', 28),

    /*
    |--------------------------------------------------------------------------
    | The buckets of the report
    |--------------------------------------------------------------------------
    |
    | How many rows the top-lists hold (the countries, the cities, the
    | sources, the referrers).
    |
    */

    'limit' => (int) env('ANALYTICS_LIMIT', 8),

];
