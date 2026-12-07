<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Symfony\Component\HttpFoundation\Response;

/**
 * Adds the hardening response headers to every request.
 *
 * The Content-Security-Policy is the important one: it is the
 * backstop that limits what a successful XSS injection can do.
 * The directives live in `config/app.php` (`csp.directives`) so
 * they can be tightened without touching this class.
 *
 * The policy is deliberately permissive about inline scripts and
 * styles (`'unsafe-inline'`): the app ships inline Alpine
 * expressions, inline `x-bind:style` rules and Livewire's inline
 * bootstrap script, and removing them is a separate refactor.
 * Everything else is locked to the app's own origin.
 *
 * The embed route replaces the policy's `frame-ancestors` directive
 * (see `AllowEmbedding`) so third-party sites can frame the player.
 *
 * Set `CSP_ENABLED=false` to turn the policy off (the local
 * development server needs the Vite dev server's websocket and
 * inline-eval scripts, which the policy blocks).
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        // The nosniff / referrer headers are always ours.
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');

        // The embed route is the ONLY route that may be framed by
        // a third-party site. Its middleware (`AllowEmbedding`)
        // removes `X-Frame-Options` and rewrites the policy's
        // `frame-ancestors` directive, so this middleware must keep
        // its hands off that response.
        //
        // Note: Laravel 13 does NOT register `Illuminate\Http\
        // Middleware\FrameGuard` by default any more, so without
        // this the whole app would be framable by anybody (a
        // clickjacking hole). We set the header ourselves.
        if ($this->isEmbeddableRoute($request)) {
            return $response;
        }

        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');

        if (! config('app.csp.enabled')) {
            return $response;
        }

        $policy = $this->policy();

        if ($policy !== '') {
            $response->headers->set('Content-Security-Policy', $policy);
        }

        return $response;
    }

    /**
     * Whether the request is for a route that is allowed to be
     * framed by a third-party site.
     */
    private function isEmbeddableRoute(Request $request): bool
    {
        $route = $request->route();

        if (! $route instanceof Route) {
            return false;
        }

        return in_array(
            AllowEmbedding::class,
            $route->gatherMiddleware(),
            true,
        );
    }

    /**
     * The policy string, built from `config('app.csp.directives')`.
     *
     * @param  array<string, string|null>  $overrides  Directives that
     *                                                 replace the configured ones (e.g. `frame-ancestors`).
     */
    public function policy(array $overrides = []): string
    {
        /** @var array<string, string> $directives */
        $directives = (array) config('app.csp.directives', []);

        foreach ($overrides as $name => $value) {
            $directives[$name] = $value;
        }

        $parts = [];

        foreach ($directives as $name => $value) {
            $parts[] = $value === null || $value === ''
                ? $name
                : $name.' '.$value;
        }

        return implode('; ', $parts);
    }
}
