<?php

declare(strict_types=1);

namespace App\Livewire\Search;

use App\Models\Persona;
use App\Models\Playlist;
use App\Models\Track;
use App\Support\SearchEngine;
use App\Support\TrackUrl;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Component;

/**
 * The quick-search modal behind the header's magnifying glass.
 *
 * The button in `components/app-header.blade.php` dispatches the
 * `header-search` window event; the root element below listens for
 * it with Alpine and calls `open()` -- the same wire protocol the
 * lyrics and share modals use (Livewire v4 only catches events that
 * carry its own marker, so the opener must be a plain window event
 * and the modal must call `$wire.open()` from an Alpine listener).
 *
 * The RESULTS render inside the modal: the query is debounced with
 * `wire:model.live.debounce` and the results are computed on each
 * render. The queries run through `App\Support\SearchEngine`, which
 * searches the Typesense index and falls back to the database when
 * the search server is unreachable -- exactly like the full search
 * page (`Search\Index`), which stays reachable through the
 * "See all results" link for the deep browsing (tags, pagination).
 *
 * The rows in the modal are deliberately NOT the big track cards:
 * a quick search is a JUMP LIST, not a feed. Like / repost / queue
 * belong to the pages the rows lead to, so this component exposes
 * none of those actions.
 *
 * @property-read Collection<int, Track>    $tracks
 * @property-read Collection<int, Persona>  $personas
 * @property-read Collection<int, Playlist> $playlists
 */
class SearchModal extends Component
{
    /**
     * Whether the modal is open. Bound with `wire:model` on the
     * `<flux:modal>`.
     */
    public bool $open = false;

    /**
     * The search query, bound live (debounced) to the input.
     */
    public string $q = '';

    /**
     * How many rows the modal shows per section. The full page
     * (`Search\Index`, LIMIT 25) carries the rest.
     */
    private const TRACK_LIMIT = 6;

    private const PERSONA_LIMIT = 4;

    private const PLAYLIST_LIMIT = 4;

    /**
     * The longest query we search for -- the same cap the full
     * search page applies (`Search\Index::MAX_QUERY_LENGTH`): the
     * query ends up in a search pattern, so an unbounded string
     * means an unbounded scan.
     */
    private const MAX_QUERY_LENGTH = 100;

    /**
     * The search service.
     *
     * It is resolved lazily: Livewire may instantiate the component
     * with `new static`, so a constructor dependency would never be
     * injected.
     */
    private ?SearchEngine $search = null;

    /**
     * The track URL builder -- ONE instance per component (see
     * `App\Support\TrackUrl`: a private property is lost between
     * requests, which is exactly the cache lifetime we want).
     */
    private ?TrackUrl $trackUrl = null;

    /**
     * Open the modal (from the header button's window event).
     *
     * It is named `show` on purpose: the public property `$open`
     * belongs to the `<flux:modal wire:model>`, and a method of the
     * same name would shadow it -- `$wire.open()` then resolves to
     * the boolean property, not this method.
     */
    public function show(): void
    {
        $this->open = true;
    }

    /**
     * The (trimmed, length-capped) search query.
     */
    private function searchQuery(): string
    {
        return mb_substr(trim($this->q), 0, self::MAX_QUERY_LENGTH);
    }

    private function search(): SearchEngine
    {
        return $this->search ??= app(SearchEngine::class);
    }

    /**
     * The URL of the full search page with the current (capped)
     * query -- the "See all results" link.
     */
    public function seeAllUrl(): string
    {
        return route('search.index', ['q' => $this->searchQuery()]);
    }

    /**
     * The URL of a track's page -- resolved through the shared
     * `TrackUrl` instance so a deleted or renamed track can never
     * produce a broken row.
     */
    public function trackUrlFor(Track $track): ?string
    {
        return ($this->trackUrl ??= app(TrackUrl::class))->for($track->id);
    }

    /**
     * The tracks that match. Searched ONLY while the modal is open:
     * a `wire:model.live` update cannot arrive for a closed modal's
     * input, but the guard also keeps a stale open state from
     * querying.
     *
     * @return Collection<int, Track>
     */
    #[Computed]
    public function tracks(): Collection
    {
        $q = $this->searchQuery();

        if (! $this->open || $q === '') {
            return new Collection;
        }

        return $this->search()->tracks($q, self::TRACK_LIMIT);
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

        if (! $this->open || $q === '') {
            return new Collection;
        }

        return $this->search()->personas($q, self::PERSONA_LIMIT);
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

        if (! $this->open || $q === '') {
            return new Collection;
        }

        return $this->search()->playlists($q, self::PLAYLIST_LIMIT);
    }

    /**
     * Whether any section has a row (drives the "no matches"
     * message).
     */
    public function hasResults(): bool
    {
        return $this->tracks->isNotEmpty()
            || $this->personas->isNotEmpty()
            || $this->playlists->isNotEmpty();
    }

    public function render(): View
    {
        return view('livewire.search.search-modal');
    }
}
