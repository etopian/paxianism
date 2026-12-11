<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Session;

/**
 * Cloudflare Turnstile -- the human check (docs/TURNSTILE.md).
 *
 * The widget hands the browser a token; the SERVER exchanges it with
 * Cloudflare's siteverify API. Only a real browser that ran the
 * widget JavaScript gets a token, and tokens are SINGLE-USE and
 * expire after five minutes -- so a bot has to run a real browser
 * per verification, which is what makes bulk scraping expensive.
 *
 * This class is the ONLY place that talks to Cloudflare, and the
 * only place that reads and writes the session flag:
 *
 *  - `verifyToken()` / `verifyRequest()` -- the siteverify exchange.
 *    It FAILS CLOSED: a token Cloudflare does not accept (or a
 *    network error on the way there) refuses the request. The
 *    feature is opt-in (`TURNSTILE_ENABLED=false`, the default), so
 *    a fresh clone and the test suite never hit the network.
 *
 *  - `sessionPassed()` / `markSessionPassed()` -- the session flag.
 *    Tokens are single-use, so every flow verifies ONCE and then
 *    consults the flag. Two flows depend on that: Fortify calls
 *    `authenticateUsing()` TWICE per login (the two-factor
 *    middleware, then the actual authentication) and the flag is
 *    what stops the second call from double-spending the token;
 *    the guest's audio gate sets it once and every later mint
 *    reads it.
 *
 *  - `gated()` -- the combined question the media surfaces ask:
 *    "is this an UNVERIFIED guest?". A signed-in account never
 *    faces the gate -- the signed URL, the budgets and the logs
 *    already hold it accountable per account.
 */
final class Turnstile
{
    /**
     * The session key of the "this visitor solved the challenge"
     * flag. Its value is the timestamp of the solve; only its
     * PRESENCE is checked.
     */
    public const SESSION_KEY = 'turnstile_verified_at';

    /**
     * The endpoint the server exchanges the token at.
     */
    private const VERIFY_ENDPOINT = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

    /**
     * Whether the human check is on. When it is off, every check
     * passes and no HTTP request leaves the server.
     */
    public static function enabled(): bool
    {
        return (bool) config('services.turnstile.enabled', false);
    }

    /**
     * The widget's site key (safe to embed in the page).
     */
    public static function sitekey(): string
    {
        return (string) config('services.turnstile.sitekey', '');
    }

    /**
     * Whether the CURRENT visitor still owes a challenge: the check
     * is on, the visitor is a guest, and their session holds no
     * solved flag. Signed-in accounts are never gated.
     */
    public static function gated(): bool
    {
        return self::enabled() && auth()->guest() && ! self::sessionPassed();
    }

    /**
     * Whether the session has a solved challenge.
     */
    public static function sessionPassed(): bool
    {
        return Session::get(self::SESSION_KEY) !== null;
    }

    /**
     * Record the solve. Once set it survives the request (that is
     * the point: the flag is what keeps Fortify's double call and
     * every later mint from double-spending the single-use token).
     */
    public static function markSessionPassed(): void
    {
        Session::put(self::SESSION_KEY, now()->timestamp);
    }

    /**
     * The verdict for the token the FORM carried
     * (`cf-turnstile-response`), from the current request.
     */
    public static function verifyRequest(Request $request): bool
    {
        return self::verifyToken(
            $request->input('cf-turnstile-response'),
            $request->ip(),
        );
    }

    /**
     * The verdict for a token. The token may arrive from a form
     * field or from a Livewire action parameter -- both are
     * untrusted strings, and Cloudflare is the judge.
     *
     * A network failure FAILS CLOSED (false): the check is a
     * bot fence, not a convenience. The failure is logged, because
     * a silent fence that never opens looks exactly like a bug.
     */
    public static function verifyToken(mixed $token, ?string $ip = null): bool
    {
        if (! self::enabled()) {
            return true;
        }

        if (! is_string($token) || $token === '') {
            return false;
        }

        try {
            $response = Http::asForm()
                ->timeout(5)
                ->post(self::VERIFY_ENDPOINT, [
                    'secret' => (string) config('services.turnstile.secret'),
                    'response' => $token,
                    'remoteip' => $ip,
                ]);
        } catch (\Throwable $exception) {
            Log::warning('Turnstile verification could not reach Cloudflare.', [
                'exception' => $exception->getMessage(),
            ]);

            return false;
        }

        return (bool) ($response->json('success') ?? false);
    }
}
