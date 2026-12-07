<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Listen;
use App\Models\Track;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * WHO listened to a track.
 *
 * The service answers the artist's question with AGGREGATES: how many
 * plays, how many listeners, where they were and what brought them
 * there. It never answers with a listener -- there is no list of
 * accounts, no addresses and no names, and the rows it reads carry
 * nothing but a country, a source and a referrer host.
 *
 * Every report has a WINDOW (the last 28 days by default) and the
 * lifetime totals are shown next to it, so an old track is not hidden
 * by the window.
 */
final class Audience
{
    /**
     * The label of a source bucket.
     */
    private const SOURCE_LABELS = [
        PlayOrigin::SOURCE_PROFILE => 'A profile',
        PlayOrigin::SOURCE_PLAYLIST => 'A playlist',
        PlayOrigin::SOURCE_SEARCH => 'The search',
        PlayOrigin::SOURCE_STREAM => 'The stream',
        PlayOrigin::SOURCE_TRACK => 'Another track',
        PlayOrigin::SOURCE_EMBED => 'An embedded player',
        PlayOrigin::SOURCE_EXTERNAL => 'Another site',
        PlayOrigin::SOURCE_DIRECT => 'A direct link',
        PlayOrigin::SOURCE_SITE => 'The site',
    ];

    public function __construct(private readonly GeoIp $geoIp) {}

    /**
     * The lifetime totals of a track.
     *
     * @return array{plays: int, listeners: int, likes: int, reposts: int, comments: int}
     */
    public function totals(Track $track): array
    {
        return [
            'plays' => (int) $track->plays_count,
            'listeners' => $this->distinctListeners($this->raw($track)),
            'likes' => (int) $track->likes_count,
            'reposts' => (int) $track->reposts_count,
            'comments' => (int) $track->comments_count,
        ];
    }

    /**
     * The totals of a track inside the window.
     *
     * @return array{plays: int, listeners: int}
     */
    public function windowTotals(Track $track, int $days): array
    {
        $query = $this->raw($track)->where('played_at', '>=', $this->since($days));

        return [
            'plays' => (int) (clone $query)->count(),
            'listeners' => $this->distinctListeners($query),
        ];
    }

    /**
     * The plays of a track per day, oldest first.
     *
     * The days without a play are in the list too (with a zero), so
     * the chart has no holes.
     *
     * @return array<string, int>
     */
    public function dailyPlays(Track $track, int $days): array
    {
        $since = $this->since($days);

        $rows = $this->query($track)
            ->where('played_at', '>=', $since)
            ->get(['played_at']);

        $series = [];

        for ($day = $days - 1; $day >= 0; $day--) {
            $series[$since->copy()->addDays($day)->toDateString()] = 0;
        }

        foreach ($rows as $row) {
            // The column is cast to a date, so it is always one.
            $date = $row->played_at->toDateString();

            if (isset($series[$date])) {
                $series[$date]++;
            }
        }

        return $series;
    }

    /**
     * The countries the listeners were in, most plays first.
     *
     * @return list<array{code: string, name: string, plays: int}>
     */
    public function countries(Track $track, int $days, ?int $limit = null): array
    {
        return $this->countriesOf($this->raw($track), $days, $limit);
    }

    /**
     * The countries of EVERY track of a persona, most plays first.
     *
     * @param  list<int>  $trackIds
     * @return list<array{code: string, name: string, plays: int}>
     */
    public function countriesForTracks(array $trackIds, int $days, ?int $limit = null): array
    {
        if ($trackIds === []) {
            return [];
        }

        return $this->countriesOf($this->queryForTracks($trackIds), $days, $limit);
    }

    /**
     * Where the plays came from, most plays first.
     *
     * @return list<array{source: string, label: string, plays: int}>
     */
    public function sources(Track $track, int $days, ?int $limit = null): array
    {
        $rows = $this->raw($track)
            ->where('played_at', '>=', $this->since($days))
            ->whereNotNull('source')
            ->groupBy('source')
            ->select('source')
            ->selectRaw('COUNT(*) as plays')
            ->orderByDesc('plays')
            ->limit($limit ?? $this->limit())
            ->get();

        $out = [];

        foreach ($rows as $row) {
            $source = (string) $row->source;

            $out[] = [
                'source' => $source,
                'label' => self::SOURCE_LABELS[$source] ?? $source,
                'plays' => (int) $row->plays,
            ];
        }

        return $out;
    }

    /**
     * The sites the plays were referred from, most plays first.
     *
     * @return list<array{host: string, plays: int}>
     */
    public function referrers(Track $track, int $days, ?int $limit = null): array
    {
        $rows = $this->raw($track)
            ->where('played_at', '>=', $this->since($days))
            ->whereNotNull('referrer_host')
            ->groupBy('referrer_host')
            ->select('referrer_host')
            ->selectRaw('COUNT(*) as plays')
            ->orderByDesc('plays')
            ->limit($limit ?? $this->limit())
            ->get();

        $out = [];

        foreach ($rows as $row) {
            $out[] = [
                'host' => (string) $row->referrer_host,
                'plays' => (int) $row->plays,
            ];
        }

        return $out;
    }

    /**
     * The countries of a query, most plays first.
     *
     * @return list<array{code: string, name: string, plays: int}>
     */
    private function countriesOf(QueryBuilder $query, int $days, ?int $limit): array
    {
        $rows = $query
            ->where('played_at', '>=', $this->since($days))
            ->whereNotNull('country_code')
            ->groupBy('country_code')
            ->select('country_code')
            ->selectRaw('COUNT(*) as plays')
            ->orderByDesc('plays')
            ->limit($limit ?? $this->limit())
            ->get();

        $out = [];

        foreach ($rows as $row) {
            $code = (string) $row->country_code;

            $out[] = [
                'code' => $code,
                'name' => $this->geoIp->countryName($code),
                'plays' => (int) $row->plays,
            ];
        }

        return $out;
    }

    /**
     * The listens of a track.
     *
     * @return Builder<Listen>
     */
    private function query(Track $track): Builder
    {
        return Listen::query()->where('track_id', $track->id);
    }

    /**
     * The listens of a track, as a raw query.
     *
     * The aggregated reports read aliases ("plays", "users") that are
     * not columns of the model, so they go through the query builder.
     */
    private function raw(Track $track): QueryBuilder
    {
        return Listen::query()->where('track_id', $track->id)->getQuery();
    }

    /**
     * The listens of a list of tracks.
     *
     * @param  list<int>  $trackIds
     */
    private function queryForTracks(array $trackIds): QueryBuilder
    {
        return Listen::query()->whereIn('track_id', $trackIds)->getQuery();
    }

    /**
     * How many different listeners a query holds.
     *
     * A signed-in listener is one person, an anonymous one is a
     * session (the token is a hash of the address and the browser, so
     * it is stable for the visit). The two are counted apart, because
     * counting them together in one expression is not portable.
     */
    private function distinctListeners(QueryBuilder $query): int
    {
        $row = (clone $query)
            ->selectRaw('COUNT(DISTINCT user_id) as users, COUNT(DISTINCT session_token) as guests')
            ->first();

        if ($row === null) {
            return 0;
        }

        return (int) $row->users + (int) $row->guests;
    }

    /**
     * The start of the window.
     */
    private function since(int $days): CarbonImmutable
    {
        $days = max(1, $days);

        return now()->subDays($days)->startOfDay();
    }

    /**
     * How many rows a top-list holds.
     */
    private function limit(): int
    {
        $limit = (int) config('analytics.limit', 8);

        return $limit > 0 ? $limit : 8;
    }
}
