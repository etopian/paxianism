<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Uri;

/**
 * WHERE a play came from.
 *
 * The resolver answers three questions about a playback event:
 *
 *  - which COUNTRY the listener is in (the address is looked up in the
 *    GeoLite2 country database -- the app never stores the address);
 *  - which SOURCE the play came from: the page the player was on (the
 *    profile, a playlist, the search, an embed) or the site it was
 *    referred from.
 *
 * Everything is best effort: a deployment without the geocoding
 * database simply has no country, and the play is still counted. The
 * artist sees an aggregate ("12 plays from Egypt"), never a listener.
 */
final class PlayOrigin
{
    /**
     * The play came from a persona's profile page.
     */
    public const SOURCE_PROFILE = 'profile';

    /**
     * The play came from a playlist or an album.
     */
    public const SOURCE_PLAYLIST = 'playlist';

    /**
     * The play came from the search results.
     */
    public const SOURCE_SEARCH = 'search';

    /**
     * The play came from the front page or the stream.
     */
    public const SOURCE_STREAM = 'stream';

    /**
     * The play came from the track page of another track.
     */
    public const SOURCE_TRACK = 'track';

    /**
     * The play came from an embedded player on another site.
     */
    public const SOURCE_EMBED = 'embed';

    /**
     * The play came from another site (the referrer host says which).
     */
    public const SOURCE_EXTERNAL = 'external';

    /**
     * The play came straight to the track page (no referrer).
     */
    public const SOURCE_DIRECT = 'direct';

    /**
     * The play came from somewhere on the site that is not one of the
     * pages above (an article, a community, a notification...).
     */
    public const SOURCE_SITE = 'site';

    public function __construct(private readonly GeoIp $geoIp) {}

    /**
     * The columns of a listen row, resolved from the request.
     *
     * @return array{country_code: ?string, source: ?string, referrer_host: ?string}
     */
    public function resolve(?Request $request): array
    {
        return [
            'country_code' => $this->countryCode($request),
            'source' => $this->source($request),
            'referrer_host' => $this->referrerHost($request),
        ];
    }

    /**
     * The ISO 3166-1 alpha-2 code of the listener ("EG").
     *
     * The proxy's header comes first -- the edge already knows the
     * country and it costs nothing. When there is no header, the
     * address is looked up in the geocoding database.
     */
    public function countryCode(?Request $request): ?string
    {
        $fromHeader = $this->countryFromHeader($request);

        if ($fromHeader !== null) {
            return $fromHeader;
        }

        $country = $this->geoIp->country($request?->ip());

        return $country['code'] ?? null;
    }

    /**
     * The country the proxy resolved.
     */
    public function countryFromHeader(?Request $request): ?string
    {
        $value = $this->header($request, $this->headerNames('country_headers'));

        if ($value === null) {
            return null;
        }

        $code = strtoupper($value);

        // Only a two letter code is a country; anything else (a
        // placeholder, a full name, a list) is not.
        return preg_match('/^[A-Z]{2}$/', $code) === 1 ? $code : null;
    }

    /**
     * Where the play came from.
     */
    public function source(?Request $request): string
    {
        $referrer = $this->referrer($request);

        if ($referrer === null) {
            return self::SOURCE_DIRECT;
        }

        // Another site: the host says which one (it is stored
        // separately, the source stays a small bucket).
        if (! $this->isSameSite($referrer, $request)) {
            return self::SOURCE_EXTERNAL;
        }

        return self::sourceForPath($referrer->path());
    }

    /**
     * The host the play was referred from ("twitter.com").
     */
    public function referrerHost(?Request $request): ?string
    {
        $referrer = $this->referrer($request);

        if ($referrer === null) {
            return null;
        }

        // A play from the site itself has no external referrer.
        if ($this->isSameSite($referrer, $request)) {
            return null;
        }

        return mb_substr(strtolower((string) $referrer->host()), 0, 120);
    }

    /**
     * The source of a page of this site.
     */
    private function sourceForPath(string $path): string
    {
        $path = '/'.ltrim($path, '/');

        return match (true) {
            str_starts_with($path, '/search') => self::SOURCE_SEARCH,
            str_starts_with($path, '/embed/') => self::SOURCE_EMBED,
            str_starts_with($path, '/stream') => self::SOURCE_STREAM,
            str_contains($path, '/playlist/'), str_contains($path, '/album/') => self::SOURCE_PLAYLIST,
            str_contains($path, '/track/') => self::SOURCE_TRACK,
            str_starts_with($path, '/p/') => self::SOURCE_PROFILE,
            default => self::SOURCE_SITE,
        };
    }

    /**
     * Whether the referrer points at this site.
     */
    private function isSameSite(Uri $referrer, ?Request $request): bool
    {
        $host = $request?->getHost();

        if ($host === null || $host === '') {
            return false;
        }

        return strtolower((string) $referrer->host()) === strtolower($host);
    }

    /**
     * The referrer of the request, if it is a usable url.
     */
    private function referrer(?Request $request): ?Uri
    {
        $referrer = $request?->headers->get('referer');

        if (! is_string($referrer) || trim($referrer) === '') {
            return null;
        }

        try {
            return new Uri($referrer);
        } catch (\InvalidArgumentException) {
            return null;
        }
    }

    /**
     * The first of the headers that the proxy set.
     *
     * @param  list<string>  $names
     */
    private function header(?Request $request, array $names): ?string
    {
        foreach ($names as $name) {
            $value = $request?->headers->get($name);

            if (is_string($value) && trim($value) !== '') {
                return trim($value);
            }
        }

        return null;
    }

    /**
     * The header names of a config key.
     *
     * @return list<string>
     */
    private function headerNames(string $key): array
    {
        $names = config('analytics.'.$key, []);

        return is_array($names) ? array_values(array_filter($names, 'is_string')) : [];
    }
}
