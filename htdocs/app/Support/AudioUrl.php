<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Track;
use Illuminate\Support\Facades\URL;

/**
 * Mints the URLs of the audio endpoints.
 *
 * The STREAM url of a track is `/audio/<stream key>` and needs NO
 * signature: the track is addressed by its opaque 40-hex `stream_key`
 * (unguessable, unlike the slug), and the authorization is the
 * controller's per-request visibility rule -- the session cookie is
 * the visitor's credential, checked on every request. That is what
 * lets the PLAYER build the URL client side and start playing without
 * a server round trip.
 *
 * What a leaked key costs, and how it is contained:
 *
 *  - a scraper can no longer walk the catalogue by guessing slugs (or
 *    by deriving the audio URL from the sitemap's track pages) -- it
 *    has to load a page per track to harvest keys;
 *  - a key that leaks stops working as soon as
 *    `Track::rotateStreamKey()` runs -- a persona block and a
 *    public-to-private flip both rotate, which invalidates every URL
 *    minted anywhere, instantly;
 *  - it is NOT an authorization check: the visibility rule still lives
 *    in `AudioStreamController::canAccess()`, and a key for a private
 *    track is refused for everybody but its managers.
 *
 * `stream()` still appends a RELATIVE signature (path + query, no
 * scheme and host). It is accepted, not required: the middleware that
 * validated it is gone, so the signature is inert on `audio.stream` --
 * it only distinguishes a deliberately minted URL (the download and
 * the embed, which mint with their own longer TTLs) from one the
 * client built. The relative shape stays because the app is often
 * browsed on a host that differs from `APP_URL`.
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
