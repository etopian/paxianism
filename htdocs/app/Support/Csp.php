<?php

declare(strict_types=1);

namespace App\Support;

/**
 * The per-request Content Security Policy nonce.
 *
 * A nonce is a random value that appears in TWO places: in the
 * `script-src` directive of the policy and in the `nonce`
 * attribute of the inline scripts the page is allowed to run. A
 * browser only executes an inline script whose nonce matches the
 * one in the policy -- so an injected `<script>` (the payload of an
 * XSS) carries no nonce and is blocked.
 *
 * The nonce lives HERE, and not in the middleware, because the
 * policy and the markup are produced by different parts of the
 * application: the middleware builds the header, the views render
 * the scripts. Both ask this class for the value, and the class
 * hands out the SAME one for the whole request.
 *
 * The class is registered as a singleton (see `AppServiceProvider`),
 * so the value is generated once per request.
 */
class Csp
{
    /**
     * The nonce of the current request.
     */
    private ?string $nonce = null;

    /**
     * The nonce of the current request.
     *
     * It is generated the first time it is asked for and kept for
     * the rest of the request.
     */
    public function nonce(): string
    {
        if ($this->nonce === null) {
            // 16 random bytes -> 24 characters of base64. That is
            // the size the CSP specification asks for (at least
            // 128 bits of entropy).
            $this->nonce = base64_encode(random_bytes(16));
        }

        return $this->nonce;
    }

    /**
     * The nonce as a CSP source expression ("'nonce-xyz'").
     *
     * That is the form the `script-src` directive needs.
     */
    public function source(): string
    {
        return "'nonce-".$this->nonce()."'";
    }

    /**
     * The WebSocket origin of the broadcaster (Laravel Reverb) as a
     * connect-src entry -- '' when broadcasting is not configured, so
     * the directive stays tight ('self') on deployments that do not
     * run the WebSocket server. The signed-in track page is the only
     * page that opens the socket, and it only does so when the head
     * partial injected a BroadcastConfig -- the SAME configuration
     * (via `App\Support\Reverb`) this method reads, so the directive
     * and the connection can never disagree.
     *
     * Read by `SecurityHeaders` at REQUEST time (never from
     * config/app.php, which is loaded before broadcasting.php and
     * reverb.php); tests can also call it after setting the
     * broadcast config directly.
     */
    public static function broadcastConnectSrc(): string
    {
        if (! Reverb::configured()) {
            return '';
        }

        $config = Reverb::browserConfig();
        $host = $config['host'];
        if ($host === '') {
            return '';
        }

        if ($config['secure']) {
            // wss on the default 443 needs no explicit port.
            return 'wss://'.$host;
        }

        return $config['port'] > 0 && $config['port'] !== 80
            ? 'ws://'.$host.':'.$config['port']
            : 'ws://'.$host;
    }

    /**
     * The origins an administrator allows explicitly through
     * `CSP_CONNECT_SRC` (a space or comma separated list, e.g.
     * `wss://ws.paxianism.com`).
     *
     * This is the deployment-level escape hatch: it is read from the
     * environment, so it works whatever the broadcasting config
     * looks like (and with a cached config).
     *
     * @return list<string>
     */
    public static function extraConnectSrc(): array
    {
        $raw = (string) config('app.csp.connect_src_extra', '');

        if (trim($raw) === '') {
            return [];
        }

        $sources = preg_split('/[\s,]+/', trim($raw)) ?: [];

        // Only origins an XHR / WebSocket can actually talk to; a
        // typo or a `javascript:` in the environment never reaches
        // the header.
        return array_values(array_filter(
            $sources,
            fn (string $source): bool => (bool) preg_match('#^(https?|wss?)://#i', $source),
        ));
    }
}
