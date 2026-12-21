<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Persona;
use App\Models\Playlist;
use App\Models\ResearchManuscript;
use App\Models\Service;
use App\Models\Track;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as SupportCollection;
use Throwable;

/**
 * The platform's search.
 *
 * The queries run through Laravel Scout, which reads and writes the
 * Typesense index (see `config/scout.php` and `config/typesense.php`).
 * Typesense answers with a relevance order and forgives typos, which
 * is what a search box needs.
 *
 * The search server is an INFRASTRUCTURE dependency: when it cannot
 * be reached -- it is restarting, the network is gone, the container
 * is still booting -- the search falls back to the database. A search
 * page that answers with a 500 because the search server is down is
 * worse than a slower, less clever search.
 */
class SearchEngine
{
    /**
     * Whether the last search was answered by the search engine (and
     * not by the database fallback).
     */
    private bool $usedEngine = false;

    /**
     * The public tracks that match the query.
     *
     * @return Collection<int, Track>
     */
    public function tracks(string $query, int $limit): Collection
    {
        $results = $this->engineSearch(
            fn (): Collection => Track::search($query)->take($limit)->get()
        );

        return $results ?? $this->databaseTracks($query, $limit);
    }

    /**
     * The personas that match the query.
     *
     * A BLOCKED persona is not findable, even when it is still in
     * the index: the block is a moderation decision about the public
     * identity.
     *
     * @return Collection<int, Persona>
     */
    public function personas(string $query, int $limit): Collection
    {
        $results = $this->engineSearch(
            fn (): Collection => Persona::search($query)->take($limit)->get()
        );

        if ($results === null) {
            return $this->databasePersonas($query, $limit);
        }

        return $results
            ->reject(fn (Persona $persona): bool => $persona->isBlocked())
            ->values();
    }

    /**
     * The public playlists (and albums) that match the query.
     *
     * @return Collection<int, Playlist>
     */
    public function playlists(string $query, int $limit): Collection
    {
        $results = $this->engineSearch(
            fn (): Collection => Playlist::search($query)->take($limit)->get()
        );

        return $results ?? $this->databasePlaylists($query, $limit);
    }

    /**
     * The tags of the tracks that match the query.
     *
     * The tag list follows the tracks: the index holds the tags as a
     * field, so a matching track brings its tags with it.
     *
     * @return SupportCollection<int, non-empty-string>
     */
    public function tags(string $query, int $limit): SupportCollection
    {
        $tags = [];

        foreach ($this->tracks($query, $limit) as $track) {
            foreach (is_array($track->tags) ? $track->tags : [] as $tag) {
                if ($tag !== '') {
                    $tags[$tag] = true;
                }
            }
        }

        $names = array_keys($tags);

        sort($names);

        return new SupportCollection($names);
    }

    /**
     * The public services that match the query. This is the
     * DEDICATED services search: it answers from the services
     * index alone.
     *
     * A BLOCKED persona's services are not findable, even when
     * they are still in the index: the block is a moderation
     * decision about the public identity.
     *
     * @return Collection<int, Service>
     */
    public function services(string $query, int $limit): Collection
    {
        $results = $this->engineSearch(
            fn (): Collection => Service::search($query)->take($limit)->get()
        );

        if ($results === null) {
            return $this->databaseServices($query, $limit);
        }

        return $results
            ->filter(fn (Service $service): bool => $service->is_public && ! $service->persona->isBlocked())
            ->values();
    }

    /**
     * The published articles that match the query.
     *
     * The query runs through the search engine (the Typesense
     * index) and falls back to the database when the server is
     * unreachable -- the same pattern the rest of the platform
     * uses (see `App\Support\SearchEngine`).
     *
     * @return Collection<int, ResearchManuscript>
     */
    public function researchArticles(string $query, int $limit): Collection
    {
        $results = $this->engineSearch(
            fn (): Collection => ResearchManuscript::search($query)->take($limit)->get()
        );

        return $results ?? $this->databaseResearchArticles($query, $limit);
    }

    /**
     * Whether the last search was answered by the search engine.
     */
    public function usedEngine(): bool
    {
        return $this->usedEngine;
    }

    /**
     * Run the query through the search engine.
     *
     * @template TResult
     *
     * @param  callable(): TResult  $search
     * @return TResult|null null when the engine is disabled or
     *                      unreachable
     */
    private function engineSearch(callable $search): mixed
    {
        if (! $this->engineIsEnabled()) {
            return null;
        }

        try {
            $results = $search();

            $this->usedEngine = true;

            return $results;
        } catch (Throwable $e) {
            // The search server is unreachable (or the query is
            // malformed): fall back to the database. The failure is
            // worth a log line -- it is an infrastructure problem,
            // not a user error.
            report($e);

            return null;
        }
    }

    /**
     * Whether the search engine is configured and switched on.
     *
     * The `null` driver means "no search engine"; the `collection`
     * driver is Scout's in-memory engine (it is what the test suite
     * uses, so no test ever needs a running Typesense).
     */
    private function engineIsEnabled(): bool
    {
        return in_array(config('scout.driver'), ['typesense', 'collection', 'algolia', 'meilisearch', 'turbopuffer'], true);
    }

    /**
     * The database fallback for the research articles.
     *
     * @return Collection<int, ResearchManuscript>
     */
    private function databaseResearchArticles(string $query, int $limit): Collection
    {
        $like = '%'.mb_strtolower($query).'%';

        return ResearchManuscript::query()
            ->published()
            ->where(function (Builder $builder) use ($like): void {
                $builder->whereRaw('LOWER(title) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(abstract) LIKE ?', [$like]);
            })
            ->latest('published_at')
            ->limit($limit)
            ->get();
    }

    /**
     * The database fallback for the tracks.
     *
     * @return Collection<int, Track>
     */
    private function databaseTracks(string $query, int $limit): Collection
    {
        $like = '%'.mb_strtolower($query).'%';

        return Track::query()
            ->where('is_public', true)
            ->where(function (Builder $builder) use ($like): void {
                $builder->whereRaw('LOWER(title) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(description) LIKE ?', [$like]);
            })
            ->with('persona:id,name,slug,avatar_path,type')
            ->latest('created_at')
            ->limit($limit)
            ->get();
    }

    /**
     * The database fallback for the personas.
     *
     * @return Collection<int, Persona>
     */
    private function databasePersonas(string $query, int $limit): Collection
    {
        $like = '%'.mb_strtolower($query).'%';

        return Persona::query()
            ->whereNull('blocked_at')
            ->where(function (Builder $builder) use ($like): void {
                $builder->whereRaw('LOWER(name) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(slug) LIKE ?', [$like]);
            })
            ->limit($limit)
            ->get();
    }

    /**
     * The database fallback for the playlists.
     *
     * @return Collection<int, Playlist>
     */
    private function databasePlaylists(string $query, int $limit): Collection
    {
        $like = '%'.mb_strtolower($query).'%';

        return Playlist::query()
            ->where('is_public', true)
            ->where(function (Builder $builder) use ($like): void {
                $builder->whereRaw('LOWER(title) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(description) LIKE ?', [$like]);
            })
            ->limit($limit)
            ->get();
    }

    /**
     * The database fallback for the services.
     *
     * @return Collection<int, Service>
     */
    private function databaseServices(string $query, int $limit): Collection
    {
        $like = '%'.mb_strtolower($query).'%';

        return Service::query()
            ->public()
            ->whereHas('persona', fn (Builder $builder) => $builder->whereNull('blocked_at'))
            ->where(function (Builder $builder) use ($like): void {
                $builder->whereRaw('LOWER(title) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(summary) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(body_text) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(location) LIKE ?', [$like]);
            })
            ->with('persona:id,name,slug,avatar_path,type')
            ->latest('created_at')
            ->limit($limit)
            ->get();
    }
}
