<?php

declare(strict_types=1);

namespace App\Livewire\Search;

use App\Concerns\InteractsWithTrackLikesAndReposts;
use App\Concerns\InteractsWithTrackPromotion;
use App\Models\Persona;
use App\Models\Playlist;
use App\Models\Track;
use App\Support\SearchEngine;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as SupportCollection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Cross-entity search. Queries the track title / description, the
 * PERSONA name / slug and the playlist title with a single `q` URL
 * parameter. Accounts are never searchable: the public surface is
 * the personas.
 *
 * The queries run through `App\Support\SearchEngine`, which searches
 * the Typesense index (Laravel Scout) and falls back to the database
 * when the search server is unreachable.
 *
 * @property-read Collection<int, Track>        $tracks
 * @property-read Collection<int, Persona>      $personas
 * @property-read Collection<int, Playlist>     $playlists
 * @property-read SupportCollection<int, non-empty-string> $tags
 */
#[Layout('layouts.landing')]
#[Title('Search')]
class Index extends Component
{
    use InteractsWithTrackLikesAndReposts, InteractsWithTrackPromotion;

    /**
     * Search query, bound to ?q= in the URL.
     */
    #[Url(as: 'q', except: '')]
    public string $query = '';

    private const LIMIT = 25;

    /**
     * The longest query we search for. A longer one is truncated
     * instead of being passed on: the query ends up in a search
     * pattern (and in the URL), so an unbounded string means an
     * unbounded scan.
     */
    private const MAX_QUERY_LENGTH = 100;

    /**
     * The search service.
     *
     * It is resolved lazily: Livewire instantiates a full-page
     * component with `new static`, so a constructor dependency
     * would never be injected.
     */
    private ?SearchEngine $search = null;

    private function search(): SearchEngine
    {
        return $this->search ??= app(SearchEngine::class);
    }

    /**
     * The (trimmed, length-capped) search query.
     */
    private function searchQuery(): string
    {
        return mb_substr(trim($this->query), 0, self::MAX_QUERY_LENGTH);
    }

    /**
     * The tracks that match.
     *
     * @return Collection<int, Track>
     */
    #[Computed]
    public function tracks(): Collection
    {
        $q = $this->searchQuery();

        if ($q === '') {
            return new Collection;
        }

        return $this->search()->tracks($q, self::LIMIT);
    }

    /**
     * The personas whose name or slug matches.
     *
     * @return Collection<int, Persona>
     */
    #[Computed]
    public function personas(): Collection
    {
        $q = $this->searchQuery();

        if ($q === '') {
            return new Collection;
        }

        return $this->search()->personas($q, self::LIMIT);
    }

    /**
     * The public playlists (and albums) that match.
     *
     * @return Collection<int, Playlist>
     */
    #[Computed]
    public function playlists(): Collection
    {
        $q = $this->searchQuery();

        if ($q === '') {
            return new Collection;
        }

        return $this->search()->playlists($q, self::LIMIT);
    }

    /**
     * The distinct tags of the tracks that match.
     *
     * @return SupportCollection<int, non-empty-string>
     */
    #[Computed]
    public function tags(): SupportCollection
    {
        $q = $this->searchQuery();

        if ($q === '') {
            return new SupportCollection;
        }

        return $this->search()->tags($q, self::LIMIT);
    }

    public function render(): View
    {
        return view('livewire.search.index');
    }
}
