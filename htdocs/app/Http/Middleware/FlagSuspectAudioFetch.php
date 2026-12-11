<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Flag (and optionally refuse) audio fetches that do not look like a
 * browser.
 *
 * Every browser sends `Sec-Fetch-Dest` on a media request (and a
 * `Referer` on top of it), while `curl`, `wget` and most scrapers send
 * neither. That makes "no browser headers at all" a cheap, low
 * false-positive signal for scripted downloading.
 *
 * It is LOG-ONLY by default (`AUDIO_BOT_GUARD_ENFORCE=false`): a
 * privacy browser or an in-app webview that strips both headers would
 * otherwise lose playback with no explanation, and a heuristic that
 * breaks listening is worse than one that lets a scraper through. Turn
 * the refusal on once the log shows what the real traffic looks like.
 *
 * The middleware does not log during the test suite: the audio tests
 * hit the endpoint without browser headers on purpose, and a line per
 * request in `storage/logs` is noise, not signal.
 *
 * This is a heuristic, not an authorization check -- the visibility
 * rule, the signature and the budgets all live elsewhere.
 */
class FlagSuspectAudioFetch
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->looksLikeABrowser($request)) {
            $this->report($request);

            if (config('media.stream.bot_guard.enforce')) {
                abort(403);
            }
        }

        return $next($request);
    }

    /**
     * A browser announces itself: `Sec-Fetch-Dest` on every media
     * request, and a `Referer` on top of it (the app sends
     * `Referrer-Policy: strict-origin-when-cross-origin`, so a
     * cross-site embed still carries the origin).
     */
    private function looksLikeABrowser(Request $request): bool
    {
        return $request->headers->has('Sec-Fetch-Dest')
            || $request->headers->has('Referer');
    }

    private function report(Request $request): void
    {
        if (! config('media.stream.bot_guard.log', true)) {
            return;
        }

        if (app()->runningUnitTests()) {
            return;
        }

        Log::notice('Audio fetched without browser headers.', [
            'ip' => $request->ip(),
            'path' => $request->path(),
            'user_agent' => $request->userAgent(),
            'download' => $request->boolean('download'),
        ]);
    }
}
