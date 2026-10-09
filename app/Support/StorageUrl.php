<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\Storage;

/**
 * Helpers for building storage URLs that work regardless of which
 * hostname the user is browsing on.
 *
 * Why this exists: Laravel's `Storage::disk('public')->url($path)`
 * returns an absolute URL built from `APP_URL` (or the
 * `filesystems.disks.public.url` override). When the user is browsing
 * on a host that doesn't match `APP_URL` \u2014 a very common local-dev
 * gotcha, e.g. `http://127.0.0.1:8000` vs `APP_URL=http://localhost:8000`
 * \u2014 the browser treats the absolute URL as a different origin and
 * either:
 *
 *   - blocks `fetch()` calls with a CORS error (because there are no
 *     `Access-Control-Allow-Origin` headers on the public disk), or
 *   - silently fails to load `<img src=...>` because the request
 *     targets a host the browser is on a different site for.
 *
 * Returning a path-relative URL (e.g. `/storage/audio/3/peaks.json`)
 * lets the browser resolve it against the current page's origin,
 * so it always works without CORS configuration.
 */
final class StorageUrl
{
    /**
     * Build a path-relative URL for a file stored on the public disk.
     */
    public static function public(string $path): string
    {
        if ($path === '') {
            return '';
        }

        $absolute = Storage::disk('public')->url($path);

        // parse_url() with PHP_URL_PATH returns just the path
        // component ("/storage/audio/3/peaks.json") which the
        // browser resolves against the current page's origin.
        $relative = parse_url($absolute, PHP_URL_PATH);

        return is_string($relative) && $relative !== '' ? $relative : '';
    }
}
