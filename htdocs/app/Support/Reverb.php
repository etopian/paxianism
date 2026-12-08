<?php

declare(strict_types=1);

namespace App\Support;

/**
 * The Laravel Reverb app configuration, read in ONE place.
 *
 * The published `config/reverb.php` nests the app definitions TWICE
 * (`reverb.apps.apps.0.*`): the outer `apps` array is the provider
 * registry (`'provider' => 'config'` -- the path the Reverb server
 * resolves its apps through), the inner one holds the app rows. The
 * intuitive path `reverb.apps.0.*` silently returns null -- which once
 * kept the browser socket from ever booting: the head partial's
 * BroadcastConfig gate failed, Echo never started, and the live
 * "track finished processing" updates never worked. The head partial
 * and the CSP origin builder both ask THIS class, so the path can
 * never drift again.
 */
class Reverb
{
    /**
     * Whether the browser should connect at all: the broadcaster is
     * Reverb AND the app configuration carries a key. The same gate
     * the head partial applies to the BroadcastConfig injection, so
     * the CSP directive and the socket can never disagree.
     */
    public static function configured(): bool
    {
        if ((string) config('broadcasting.default') !== 'reverb') {
            return false;
        }

        return (self::app()['key'] ?? null) !== null;
    }

    /**
     * The browser-facing connection payload -- the shape
     * `resources/js/broadcast/echo.js` turns into the Pusher/Echo
     * options. HOST/PORT/SCHEME are the values the browser connects
     * to (in the docker deployment `ws.paxianism.com` / 443 / https),
     * not the addresses the servers bind inside the stack.
     *
     * @return array{key: string, host: string, port: int, secure: bool}
     */
    public static function browserConfig(): array
    {
        $app = self::app() ?? [];

        return [
            'key' => (string) ($app['key'] ?? ''),
            'host' => (string) ($app['options']['host'] ?? ''),
            'port' => (int) ($app['options']['port'] ?? 443),
            'secure' => (string) ($app['options']['scheme'] ?? 'https') === 'https',
        ];
    }

    /**
     * The first configured app row of the Reverb server, or null when
     * broadcasting is not set up.
     *
     * @return array<string, mixed>|null
     */
    protected static function app(): ?array
    {
        $apps = config('reverb.apps.apps');

        if (! is_array($apps) || ! isset($apps[0]) || ! is_array($apps[0])) {
            return null;
        }

        return $apps[0];
    }
}
