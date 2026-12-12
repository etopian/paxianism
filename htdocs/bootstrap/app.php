<?php

use App\Http\Middleware\EnsureUserIsEnabled;
use App\Http\Middleware\MintAudioToken;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetTeamUrlDefaults;
use App\Support\Appearance;
use App\Support\AudioToken;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // The appearance cookie is written by JavaScript (the
        // anti-flicker script in `resources/views/partials/head.blade.php`
        // and the appearance toggle), so it is NOT encrypted by
        // Laravel's `EncryptCookies` middleware. Excluding it keeps
        // the value readable on the server -- the server renders the
        // `class` attribute on <html> from it, which is what stops
        // Livewire's `wire:navigate` swap from stripping the `dark`
        // class and flashing the page in light mode.
        // See `App\Support\Appearance`.
        // The audio_token cookie is on the exception list too: nginx
        // validates its value verbatim (`App\Support\AudioToken`),
        // an encrypted blob would fail the secure_link MAC check.
        $middleware->encryptCookies(except: [
            Appearance::COOKIE,
            AudioToken::COOKIE,
        ]);

        $middleware->web(append: [
            SetTeamUrlDefaults::class,
            // Ends the session of an account an administrator has
            // suspended. It reads the `disabled_at` column of the
            // signed-in user (no extra query) and logs the account
            // out, so a suspended user cannot keep using a session
            // that was opened before the suspension.
            EnsureUserIsEnabled::class,
            // Mints the `audio_token` cookie that lets nginx serve
            // the audio bytes directly (`App\Support\AudioToken`).
            // After `EnsureUserIsEnabled`: a suspended account is
            // logged out before it can collect a fresh token.
            MintAudioToken::class,
            // Adds the Content-Security-Policy and the other
            // hardening headers. It runs AFTER Laravel's
            // `FrameGuard` (which sets X-Frame-Options), and the
            // embed route's `AllowEmbedding` middleware replaces
            // the policy's `frame-ancestors` directive afterwards.
            SecurityHeaders::class,
        ]);

        // Behind a reverse proxy (nginx, Cloudflare, Forge) Laravel
        // has to trust the proxy's `X-Forwarded-*` headers, or the
        // scheme / host detection is wrong (which breaks
        // `url()` generation, signed URLs and the secure-cookie
        // decision). The list of trusted proxies is configured per
        // deployment -- `TRUSTED_PROXIES=*` trusts every proxy,
        // which is only safe when nothing else can reach PHP
        // directly.
        // Read the env var directly: the config is not loaded yet
        // at this point in the bootstrap, and `env()` is not allowed
        // outside the config directory.
        $trustedProxies = $_ENV['TRUSTED_PROXIES']
            ?? $_SERVER['TRUSTED_PROXIES']
            ?? (getenv('TRUSTED_PROXIES') ?: null);

        if (is_string($trustedProxies) && trim($trustedProxies) !== '') {
            $middleware->trustProxies(
                at: trim($trustedProxies) === '*'
                    ? '*'
                    : array_map('trim', explode(',', $trustedProxies)),
            );
        }
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
