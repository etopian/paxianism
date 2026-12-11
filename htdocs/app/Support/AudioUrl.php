<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Track;
use Illuminate\Support\Facades\URL;

/**
 * Mints the URLs of the audio endpoints.
 *
 * Every audio URL is SIGNED and short-lived, and it addresses the
 * track by its opaque `stream_key` rather than by its slug:
 *
 *   /audio/<stream key>?expires=<ts>&signature=<hmac>
 *
 * What that buys, and what it does not:
 *
 *  - a scraper can no longer walk the catalogue by guessing slugs (or
 *    by deriving the audio URL from the sitemap's track pages) -- it
 *    has to load a page per track and use the URL within its window;
 *  - a URL that leaked (a log, a referrer, a pasted link) stops
 *    working after `media.stream.url_ttl_minutes`;
 *  - it is NOT an authorization check: the visibility rule still lives
 *    in `AudioStreamController::visibilityDenial()`, and a signed URL for a
 *    private track is refused for everybody but its managers.
 *
 * The signature is RELATIVE (path + query, no scheme and host) on
 * purpose: the app is often browsed on a host that differs from
 * `APP_URL` (`localhost` vs `127.0.0.1`, a staging alias), and an
 * absolute signature would be rejected there. The route validates it
 * with `signed:relative,download` -- `download` is ignored so the
 * card's `?download=1` can be appended to a stream URL without
 * invalidating it (the flag only changes the disposition, and the
 * download itself is gated by `is_downloadable` and its own budget).
 *
 * The URLs are path-relative for the same reason `StorageUrl` returns
 * path-relative URLs: the browser resolves them against the page it is
 * on, so a mismatched `APP_URL` cannot turn the audio into a
 * cross-origin request.
 */
final class AudioUrl
{
    /**
     * The stream URL of a track, signed and expiring.
     *
     * @param  int|null  $ttlMinutes  Overrides `media.stream.url_ttl_minutes`.
     */
    public static function stream(Track $track, ?int $ttlMinutes = null): string
    {
        return self::signed($track, $ttlMinutes ?? (int) config('media.stream.url_ttl_minutes', 120));
    }

    /**
     * The stream URL with `?download=1` appended, so the browser saves
     * the file instead of playing it. The flag is deliberately NOT part
     * of the signature (see the class docblock).
     */
    public static function download(Track $track): string
    {
        return self::stream($track).'&download=1';
    }

    /**
     * The URL the EMBED player uses. A third-party page renders the
     * iframe once and may keep it open for hours, so the embed's URL
     * lives longer than the in-app player's (`media.stream.embed_url_ttl_minutes`).
     */
    public static function embed(Track $track): string
    {
        return self::signed($track, (int) config('media.stream.embed_url_ttl_minutes', 720));
    }

    /**
     * The waveform peaks URL (`Track::peaksUrl()`) is deliberately NOT
     * signed: the peaks are a few KB of derived data, every waveform on
     * a page is one request, and the cards cache the URL -- signing
     * them would only add a failure mode. They keep the same
     * visibility rule as the audio.
     */
    private static function signed(Track $track, int $ttlMinutes): string
    {
        return URL::temporarySignedRoute(
            'audio.stream',
            now()->addMinutes($ttlMinutes),
            ['track' => self::streamKey($track)],
            absolute: false,
        );
    }

    /**
     * The track's stream key, generating one for the rare row that has
     * none (a raw INSERT that bypassed the model's `saving` hook).
     *
     * The write is QUIET on purpose: rendering a page must not fire the
     * model's events (a counter cache or a notification would be a
     * surprising side effect of showing a track), and a track without a
     * key would otherwise 404 on every play.
     */
    private static function streamKey(Track $track): string
    {
        if (is_string($track->stream_key) && $track->stream_key !== '') {
            return $track->stream_key;
        }

        $track->forceFill(['stream_key' => bin2hex(random_bytes(20))])->saveQuietly();

        return (string) $track->stream_key;
    }
}
