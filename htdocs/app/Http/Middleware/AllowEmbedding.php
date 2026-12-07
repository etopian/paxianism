<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lets third-party sites frame the embeddable player.
 *
 * Two headers decide whether a browser is allowed to put our
 * page inside an iframe on somebody else's website:
 *
 *  - `X-Frame-Options` — the legacy header. `DENY` and
 *    `SAMEORIGIN` both block a cross-site frame, so it has to
 *    go (or be set to `ALLOW-FROM`, which is not supported by
 *    any current browser).
 *  - `Content-Security-Policy: frame-ancestors` — the modern
 *    replacement. `'self'` blocks cross-site framing too, so
 *    the embed route gets a permissive value instead.
 *
 * Only the embed route is affected: every other page of the app
 * stays unframable.
 *
 * NOTE: a webserver (nginx / Apache / Caddy) that adds its own
 * `X-Frame-Options` header AFTER PHP has produced the response
 * still wins — the middleware cannot remove a header that does
 * not exist yet. `docs/EMBEDDING.md` in the repository root documents
 * the webserver configuration.
 */
class AllowEmbedding
{
    /**
     * The `frame-ancestors` value for the embed route.
     *
     * Defaults to `*` (any site may embed the player). Set
     * `EMBED_FRAME_ANCESTORS` in the environment to restrict it,
     * e.g. `EMBED_FRAME_ANCESTORS="https://blog.example.com"`
     * or a space separated list of origins.
     */
    public static function frameAncestors(): string
    {
        $configured = config('app.embed_frame_ancestors');

        if (! is_string($configured) || trim($configured) === '') {
            return '*';
        }

        return trim($configured);
    }

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->remove('X-Frame-Options');

        // The app-wide policy (see `SecurityHeaders`) is rebuilt
        // with a permissive `frame-ancestors` so the rest of the
        // policy still applies to the embed page.
        //
        // The policy is only sent when the app's CSP is enabled --
        // `CSP_ENABLED=false` turns the whole policy off, this
        // route included.
        if (! config('app.csp.enabled')) {
            return $response;
        }

        $policy = (new SecurityHeaders)->policy([
            'frame-ancestors' => self::frameAncestors(),
        ]);

        if ($policy !== '') {
            $response->headers->set('Content-Security-Policy', $policy);
        }

        return $response;
    }
}
