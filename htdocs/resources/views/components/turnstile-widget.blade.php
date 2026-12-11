{{-- Cloudflare Turnstile, form mode (docs/TURNSTILE.md). Place it
     INSIDE the `<form>`: the widget injects the token as the hidden
     `cf-turnstile-response` input of the surrounding form, which is
     what the Fortify POSTs carry.

     The widget script runs in IMPLICIT mode: api.js renders every
     `.cf-turnstile` element it finds. The player's gate
     (`resources/js/turnstile-gate.js`) renders EXPLICITLY and
     reuses `window.turnstile` when this script already loaded.
     The script carries the CSP nonce like every other script of
     the page, and its origin sits in the policy's `script-src`
     and `frame-src` (the widget renders inside a Cloudflare
     iframe) -- see `config/app.php`. --}}
@if (\App\Support\Turnstile::enabled())
    <div
        class="cf-turnstile"
        data-sitekey="{{ \App\Support\Turnstile::sitekey() }}"
        data-theme="auto"
    ></div>
    <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" nonce="{{ app(\App\Support\Csp::class)->nonce() }}"></script>
@endif
