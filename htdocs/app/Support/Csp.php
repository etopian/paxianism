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
}
