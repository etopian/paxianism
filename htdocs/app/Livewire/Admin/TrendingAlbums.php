<?php

declare(strict_types=1);

namespace App\Livewire\Admin;

use App\Concerns\RequiresAdminAccess;
use App\Livewire\Actions\ToggleAlbumTrending;
use App\Livewire\Admin\Actions\ReorderTrendingAlbums;
use App\Models\Playlist;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * The "trending albums" page of the admin panel: the CURATED row
 * of albums at the top of the front page ("Hear what's trending").
 *
 * The administrator can:
 *
 *  - put a public album in the row (it joins the end of the list),
 *  - take an album off the row,
 *  - reorder the row with drag & drop -- and with the up / down
 *    chevrons, because the native HTML5 drag and drop does not
 *    work on a touch screen.
 *
 * The rows are rendered by the server, so a drop does not move a
 * row on its own: the whole new order travels to the server, which
 * persists it and re-renders the list.
 *
 * The front page shows the FIRST TWENTY albums of this list; the
 * rest are reachable on the explore page (`/albums`), which carries
 * them all.
 *
 * @property-read Collection<int, Playlist> $trendingAlbums
 * @property-read Collection<int, Playlist> $candidates
 */
#[Layout('layouts.admin')]
#[Title('Trending albums')]
class TrendingAlbums extends Component
{
    use RequiresAdminAccess;

    /**
     * The search term that filters the candidates (the albums that
     * are not in the row yet).
     */
    public string $search = '';

    public function mount(): void
    {
        $this->guardAdminAccess();
    }

    /**
     * The trending albums, in the administrator's order.
     *
     * Every trending album is listed -- one that belongs to a
     * BLOCKED persona is hidden from the front page, and the
     * administrator has to be able to take it off the row.
     *
     * @return Collection<int, Playlist>
     */
    #[Computed]
    public function trendingAlbums(): Collection
    {
        return Playlist::query()
            ->albums()
            ->trending()
            ->with('persona:id,name,slug')
            ->get();
    }

    /**
     * The public albums that are NOT trending -- the candidates for
     * the row. The search narrows them down (the catalogue is
     * large).
     *
     * @return Collection<int, Playlist>
     */
    #[Computed]
    public function candidates(): Collection
    {
        $query = Playlist::query()
            ->albums()
            ->where('is_public', true)
            ->where('is_trending', false)
            ->with('persona:id,name,slug');

        $search = trim($this->search);

        if ($search !== '') {
            $query->where('title', 'like', '%'.$search.'%');
        }

        return $query
            ->latest('created_at')
            ->limit(25)
            ->get();
    }

    /**
     * Put an album in the trending row.
     */
    public function promote(int $albumId): void
    {
        $actor = Auth::user();

        if ($actor === null) {
            return;
        }

        $album = Playlist::query()->albums()->find($albumId);

        if ($album === null) {
            return;
        }

        try {
            (new ToggleAlbumTrending)->toggle($actor, $album);
        } catch (AuthorizationException) {
            return;
        }

        unset($this->trendingAlbums, $this->candidates);
    }

    /**
     * Take an album off the trending row.
     */
    public function unpromote(int $albumId): void
    {
        $actor = Auth::user();

        if ($actor === null) {
            return;
        }

        $album = Playlist::query()->albums()->trending()->find($albumId);

        if ($album === null) {
            return;
        }

        try {
            (new ToggleAlbumTrending)->toggle($actor, $album);
        } catch (AuthorizationException) {
            return;
        }

        unset($this->trendingAlbums, $this->candidates);
    }

    /**
     * Persist a new order -- the drag & drop sends the whole list.
     *
     * @param  list<int|string>  $albumIds
     */
    public function reorder(array $albumIds): void
    {
        $actor = Auth::user();

        if ($actor === null) {
            return;
        }

        try {
            (new ReorderTrendingAlbums)->reorder($actor, $albumIds);
        } catch (AuthorizationException) {
            return;
        }

        unset($this->trendingAlbums);
    }

    /**
     * Move an album one place up -- the fallback for the touch
     * screens, where the native HTML5 drag and drop does not work.
     */
    public function moveUp(int $albumId): void
    {
        $this->move($albumId, -1);
    }

    /**
     * Move an album one place down.
     */
    public function moveDown(int $albumId): void
    {
        $this->move($albumId, 1);
    }

    /**
     * Move an album by `offset` places and persist the new order.
     */
    private function move(int $albumId, int $offset): void
    {
        $actor = Auth::user();

        if ($actor === null) {
            return;
        }

        $ids = $this->trendingAlbums
            ->map(fn (Playlist $album): int => (int) $album->id)
            ->all();

        $index = array_search($albumId, $ids, true);

        if ($index === false) {
            return;
        }

        $target = $index + $offset;

        if ($target < 0 || $target >= count($ids)) {
            return;
        }

        // Take the album out and drop it back in at its new place.
        array_splice($ids, $index, 1);
        array_splice($ids, $target, 0, $albumId);

        $this->reorder($ids);
    }

    public function render(): View
    {
        return view('livewire.admin.trending-albums', [
            'trendingAlbums' => $this->trendingAlbums,
            'candidates' => $this->candidates,
        ]);
    }
}
