<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\Csp;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Adds the hardening response headers to every request.
 *
 * The Content-Security-Policy is the important one: it is the
 * backstop that limits what a successful XSS injection can do.
 * The directives live in `config/app.php` (`csp.directives`) so
 * they can be tightened without touching this class.
 *
 * The policy used to be permissive about inline scripts AND
 * styles (`'unsafe-inline'`), because the app shipped inline
 * Alpine expressions, inline `x-bind:style` rules and Livewire's
 * inline bootstrap script.
 *
 * The inline Alpine expressions are GONE (the app runs the
 * CSP-safe build of Alpine -- see `config/livewire.php` -- and the
 * complex scopes live in `resources/js/`), so the inline scripts
 * are now limited to the three the framework needs: the
 * anti-flicker script in `partials/head.blade.php`, Flux's
 * appearance script and Livewire's bootstrap script. All three
 * carry the request's nonce, and the policy names that nonce
 * instead of `'unsafe-inline'` -- so an injected `<script>` (the
 * payload of an XSS) has no nonce and is blocked.
 *
 * The inline STYLES still need `'unsafe-inline'`: Alpine binds
 * styles as attributes (`x-bind:style`), and a nonce in
 * `style-src` would switch `'unsafe-inline'` off for the whole
 * directive. The styles are a much smaller risk than the scripts.
 *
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
        // The nonce of this request has to be known BEFORE the page
        // is rendered, because the views put it on their inline
        // scripts. Livewire reads it from `Vite::cspNonce()` (it
        // puts it on its own script and on its `<style>` block).
        //
        // The middleware is the right place for it: it runs on every
        // request, also under Octane (where the application instance
        // outlives the request).
        Vite::useCspNonce(app(Csp::class)->nonce());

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

        // The scripts of the page carry the request's nonce, and the
        // policy names that nonce -- so `'unsafe-inline'` is not
        // needed (and must not be there: a browser ignores it as
        // soon as a nonce is present in the directive).
        $directives['script-src'] = $this->scriptSource(
            (string) ($directives['script-src'] ?? "'self'"),
        );

        // The WebSocket origin of the broadcaster is added HERE, at
        // REQUEST time, and NOT in config/app.php: the config files
        // are loaded in ALPHABETICAL order, so `app.php` is read
        // before `broadcasting.php` and `reverb.php` -- a
        // `Csp::broadcastConnectSrc()` call inside it always saw an
        // empty broadcasting config and returned '' (the same trap
        // config/scout.php documents). With `config:cache` that
        // empty value is frozen into the cached config, so the
        // header stayed `connect-src 'self'` and the browser blocked
        // the Reverb socket with
        // "violates the following Content Security Policy directive".
        $directives['connect-src'] = $this->connectSource(
            (string) ($directives['connect-src'] ?? "'self'"),
        );

        $parts = [];

        foreach ($directives as $name => $value) {
            $parts[] = $value === null || $value === ''
                ? $name
                : $name.' '.$value;
        }

        return implode('; ', $parts);
    }

    /**
     * The `script-src` sources, with the request's nonce added and
     * `'unsafe-inline'` removed.
     */
    private function scriptSource(string $configured): string
    {
        $sources = array_values(array_filter(
            preg_split('/\s+/', trim($configured)) ?: [],
            fn (string $source): bool => $source !== "'unsafe-inline'",
        ));

        $nonce = app(Csp::class)->source();

        if (! in_array($nonce, $sources, true)) {
            $sources[] = $nonce;
        }

        return implode(' ', $sources);
    }

    /**
     * The `connect-src` sources, with the broadcaster's WebSocket
     * origin (when Reverb is configured) and the origins an
     * administrator allowed through `CSP_CONNECT_SRC` appended.
     *
     * The head partial injects `window.BroadcastConfig` from the SAME
     * configuration (`App\Support\Reverb`), so the directive and the
     * socket can never disagree.
     */
    private function connectSource(string $configured): string
    {
        $sources = array_values(array_filter(
            preg_split('/\s+/', trim($configured)) ?: [],
            fn (string $source): bool => $source !== '',
        ));

        $extra = array_filter(
            array_merge([Csp::broadcastConnectSrc()], Csp::extraConnectSrc()),
            fn (string $source): bool => $source !== '',
        );

        foreach ($extra as $source) {
            if (! in_array($source, $sources, true)) {
                $sources[] = $source;
            }
        }

        return implode(' ', $sources);
    }
}
