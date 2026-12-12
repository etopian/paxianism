<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\AudioToken;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Mints the `audio_token` cookie for signed-in accounts.
 *
 * The cookie is what lets nginx serve the audio bytes DIRECTLY (the
 * `secure_link` location validates it locally -- see
 * `App\Support\AudioToken`), so a listener never pays a PHP round
 * trip for a seek or a range request. The middleware runs on every
 * web request and only writes when needed (the cookie is missing or
 * expires within the refresh window), so a normal browsing session
 * mints exactly once per TTL, and page navigations never churn it.
 *
 * A GUEST gets no cookie here -- a guest must earn playback through
 * the Turnstile gate, and `GlobalPlayer::verifyHuman` mints the
 * cookie at the moment the verification passes. Nobody else reaches
 * the /audiofile/ location (it 403s without the cookie), which is
 * exactly the property that keeps the gate honest: the direct bytes
 * and the PHP stream both sit behind the same human check.
 */
final class MintAudioToken
{
    public function handle(Request $request, Closure $next): Response
    {
        if (Auth::user() !== null && AudioToken::needsMint()) {
            AudioToken::mint();
        }

        return $next($request);
    }
}
