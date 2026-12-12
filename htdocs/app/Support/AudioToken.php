<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Track;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Request;

/**
 * The `audio_token` cookie that lets nginx serve the audio DIRECTLY.
 *
 * WHY THIS EXISTS
 * ---------------
 * With the token in place, the stream's bytes no longer flow through
 * PHP at all: nginx has a `secure_link` location (`/audiofile/...`)
 * that validates the cookie LOCALLY (an md5 compare -- microseconds)
 * and hands the file over with sendfile, range requests and the
 * anti-scraping shaping. php-fpm only mints the cookie once per TTL.
 *
 * The token is nginx's own format, so the two processes agree without
 * ever talking to each other:
 *
 *   value  = "<base64url md5>,<expires>"
 *   md5    = md5( expires . prefix . ' ' . secret )  (binary, b64url)
 *   prefix = "/audiofile/" (the nginx location's prefix, as a LITERAL
 *            in its expression -- not `$uri`)
 *
 * nginx splits `$cookie_audio_token` on the comma into the MAC and the
 * expiry, recomputes the MAC over `$secure_link_expires/audiofile/
 * SECRET` and compares. The secret (`AUDIO_NGINX_SECRET`) lives in
 * both the PHP environment and (via the entrypoint's substitution) the
 * nginx config of the same deployment.
 *
 * The MAC covers the PREFIX and not the per-file path on purpose: one
 * cookie validates the visitor's whole session of /audiofile/ fetches
 * (every track they play, every seek), where a per-path MAC would need
 * a mint per track -- the round trip this whole design exists to
 * avoid. The token is therefore a SESSION-long playback credential,
 * not a per-file grant; the per-file decisions (a private track, the
 * download budget, the Turnstile gate) stay in
 * `AudioStreamController`, which nginx never bypasses for anything
 * but the /audiofile/ byte delivery itself.
 *
 * WHAT THE TOKEN IS NOT
 * ---------------------
 * It is not an authorization rule. nginx only answers "does this
 * visitor hold a token that is unexpired and signed?" -- everything
 * that needs a DECISION (a private track, a download budget, a
 * Turnstile gate) still flows through `AudioStreamController`, which
 * checks the visibility rule per request. The cookie buys latency
 * (PHP out of the delivery path), not access: it is only minted for
 * signed-in accounts (middleware) and Turnstile-verified guests, and
 * only /audiofile/ URLs of tracks the payload ALREADY showed to that
 * visitor can be built with it.
 */
final class AudioToken
{
    /**
     * The cookie's name (the config default). A CLASS CONSTANT because
     * `bootstrap/app.php` needs it BEFORE config is consulted: the
     * cookie must be on the EncryptCookies exception list -- nginx
     * validates the value verbatim (`<mac>,<expires>`), an encrypted
     * blob would fail the MAC check and 403 every stream.
     */
    public const COOKIE = 'audio_token';

    /**
     * The stream-key storage layout (`tracks` disk, relative path).
     * Only files in this shape get a direct nginx URL -- a legacy row
     * (random name in the flat `audio/` directory, a path on the
     * public disk) has no deterministic nginx address and falls back
     * to the PHP stream route until `tracks:rekey-audio-dirs` moves
     * it. The strict pattern also makes the value segment-safe: no
     * traversal, no escaping, nothing nginx would normalize
     * differently from what PHP hashed.
     */
    private const STORAGE_PATTERN = '#^audio/[a-f0-9]{40}/audio\.[a-z0-9]{1,8}$#';

    /**
     * Whether this deployment carries the nginx direct-delivery
     * location. False everywhere else: the player then uses the PHP
     * stream route and the app behaves exactly as before.
     *
     * The secret must be HEX ONLY: the entrypoint substitutes it into
     * the nginx location with sed (which treats `/` and `&` as
     * special), and a secret outside the substitution alphabet would
     * corrupt the location's md5 expression -- every stream would 403
     * while PHP computed MACs over the pristine value. Rejecting a
     * non-hex secret here makes such a deployment FALL BACK to the
     * PHP stream route (which always answers) instead of handing out
     * direct URLs nothing can open. Generate the value with
     * `openssl rand -hex 32`.
     */
    public static function enabled(): bool
    {
        $secret = config('media.secure_link.secret');

        return is_string($secret) && $secret !== ''
            && preg_match('/^[0-9a-fA-F]+$/', $secret) === 1;
    }

    /**
     * Whether THIS visitor will actually hold a valid `audio_token`
     * cookie when the browser fetches the direct URL. The cookie is
     * minted for exactly two audiences -- signed-in accounts (the
     * `MintAudioToken` middleware) and Turnstile-verified guests
     * (`GlobalPlayer::verifyHuman()`) -- so a payload must offer a
     * direct URL to NOBODY ELSE: a guest without the flag never gets
     * a mint (the middleware skips guests; with Turnstile disabled
     * `verifyHuman()` is never called either), and a direct URL in
     * their payload would 403 at nginx on every play before the
     * player's fallback retried through PHP. Withholding the URL is
     * not a loss: the PHP stream route answers them as it always did.
     */
    public static function availableToVisitor(): bool
    {
        return Auth::check() || Turnstile::sessionPassed();
    }

    /**
     * The direct URL for a track's audio file, or null when this
     * deployment has no nginx location, the file is not in the
     * stream-key layout, or the visitor would not hold the cookie
     * (`availableToVisitor()` -- a guest without the Turnstile flag
     * can never receive one, and a 403-ing URL in their payload
     * would only cost a round trip). The caller (the payload
     * builders) falls back to the PHP stream route on null.
     */
    public static function urlForTrack(Track $track): ?string
    {
        if (! self::enabled() || ! self::availableToVisitor()) {
            return null;
        }

        $audioPath = $track->audio_path;

        if ($audioPath === '') {
            return null;
        }

        return self::pathFor($audioPath);
    }

    /**
     * The direct URL for a storage path in the stream-key layout,
     * null for anything else (legacy paths, traversal attempts,
     * weird extensions -- all of which fall back to PHP).
     */
    public static function pathFor(string $audioPath): ?string
    {
        if (preg_match(self::STORAGE_PATTERN, $audioPath) !== 1) {
            return null;
        }

        return config('media.secure_link.prefix').$audioPath;
    }

    /**
     * The MAC half of the token (nginx's `secure_link_md5` format,
     * base64url of the raw md5). Public for the tests -- and so the
     * expected value can be recomputed independently (the whole
     * point is that nginx recomputes it from ITS config).
     */
    public static function mac(string $expires, string $prefix, string $secret): string
    {
        return rtrim(strtr(base64_encode(md5($expires.$prefix.' '.$secret, true)), '+/', '-_'), '=');
    }

    /**
     * The cookie's current value in this request, or null.
     */
    public static function current(): ?string
    {
        /** @var string|null $value */
        $value = Request::cookie((string) config('media.secure_link.cookie'));

        return is_string($value) && $value !== '' ? $value : null;
    }

    /**
     * Whether a fresh cookie should go out with this response:
     * the feature is on, and there is no cookie (or the one there
     * is expires soon -- the refresh window keeps a listener from
     * ever hitting the expiry mid-session and getting a 403 the
     * player would have to recover from).
     */
    public static function needsMint(): bool
    {
        if (! self::enabled()) {
            return false;
        }

        $current = self::current();

        if ($current === null) {
            return true;
        }

        $expires = (int) substr($current, (int) strrpos($current, ',') + 1);

        return $expires <= time() + 60 * (int) config('media.secure_link.refresh_within_minutes');
    }

    /**
     * Queue a fresh cookie on the current response cycle. Cookies
     * queued here are attached by the framework to whatever response
     * the cycle produces (a page, a Livewire update, the Turnstile
     * verification).
     */
    public static function mint(): void
    {
        if (! self::enabled()) {
            return;
        }

        $expires = time() + 60 * (int) config('media.secure_link.ttl_minutes');
        $prefix = (string) config('media.secure_link.prefix');

        // The MAC covers the expiry and the LOCATION PREFIX -- the same
        // literal that stands in nginx's `secure_link_md5` expression
        // (instead of `$uri`). One cookie therefore validates the
        // visitor's whole session of /audiofile/ fetches; the location
        // prefix is what binds the token to THIS location (a token
        // says nothing about any other path).
        $mac = self::mac((string) $expires, $prefix, (string) config('media.secure_link.secret'));

        Cookie::queue(Cookie::make(
            (string) config('media.secure_link.cookie'),
            $mac.','.$expires,
            (int) config('media.secure_link.ttl_minutes'),
            '/',
            null,
            (bool) config('session.secure_cookie'),
            true,
            // RAW, on purpose. Symfony's Cookie::asString() runs a
            // non-raw value through rawurlencode(), which turns the
            // comma separating the MAC from the expiry into %2C -- the
            // browser then stores and sends the encoded form, nginx's
            // secure_link finds no comma to split on and every real-
            // browser stream 403s (while a hand-built curl with a
            // literal comma validates fine -- exactly how this bug
            // hid from the live proof). Raw keeps the comma literal
            // on the wire; the value carries only base64url chars,
            // digits and that comma, all header-safe.
            true,
            'Lax',
        ));
    }
}
