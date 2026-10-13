<?php

declare(strict_types=1);

namespace App\Livewire\Playlists;

use App\Concerns\InteractsWithTrackLikesAndReposts;
use App\Livewire\Actions\ManagePlaylistTracks;
use App\Models\Playlist;
use App\Models\Track;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Public playlist page. Private playlists are 404 for non-owners.
 * The owner gets an "Add track" button that opens a search modal
 * (title-only, public tracks only, 10-result cap) and a Remove
 * button per track. Track-list editing lives here, NOT on the
 * Edit page — that page is metadata-only.
 *
 * @property-read Collection<int, Track> $tracks
 * @property-read Collection<int, Track> $trackResults
 */
#[Layout('layouts.landing')]
#[Title('Playlist')]
class Show extends Component
{
    use InteractsWithTrackLikesAndReposts;

    public Playlist $playlist;

    /**
     * Search query for the "Add track" modal. Bound to a debounced
     * input; results re-fetch when it changes.
     */
    public string $trackSearch = '';

    public function mount(Playlist $playlist): void
    {
        if (! $playlist->is_public && $playlist->user_id !== Auth::id()) {
            abort(404);
        }

        $this->playlist = $playlist;
    }

    /**
     * Tracks in this playlist, ordered by `position`.
     *
     * @return Collection<int, Track>
     */
    #[Computed]
    public function tracks(): Collection
    {
        return $this->playlist->tracks()
            ->with('user:id,name,username,avatar_path')
            ->get();
    }

    /**
     * Public tracks matching `trackSearch` (title LIKE), minus
     * anything already in the playlist. Capped at 10 to keep
     * the modal light. Returns an empty collection for empty
     * queries.
     *
     * @return Collection<int, Track>
     */
    #[Computed]
    public function trackResults(): Collection
    {
        $query = trim($this->trackSearch);

        if ($query === '') {
            /** @var Collection<int, Track> */
            return new Collection;
        }

        $alreadyIn = $this->playlist->tracks()->pluck('tracks.id')->all();

        return Track::query()
            ->where('is_public', true)
            ->where('title', 'like', '%'.$query.'%')
            ->whereNotIn('id', $alreadyIn)
            ->with('user:id,name,username,avatar_path')
            ->orderByDesc('created_at')
            ->limit(10)
            ->get();
    }

    public function addTrack(int $trackId): void
    {
        // Authorization: only the playlist owner can add tracks.
        if (Auth::id() !== $this->playlist->user_id) {
            return;
        }

        $track = Track::find($trackId);

        if ($track === null || ! $track->is_public) {
            return;
        }

        (new ManagePlaylistTracks)->add($this->playlist, $track);

        // ManagePlaylistTracks::add() does
        // $playlist->increment('tracks_count') which updates
        // the DB row but not the in-memory $this->playlist
        // instance. The view reads
        // `{{ $playlist->tracks_count }}` directly, so without
        // a refresh the count would still show the pre-add
        // value on the next render. Same for removeTrack
        // below.
        $this->playlist->refresh();

        // Clear the search and invalidate the cached collections so
        // the modal re-renders without the just-added track and
        // the list re-orders it at the end.
        $this->trackSearch = '';
        unset($this->tracks, $this->trackResults);
        $this->dispatch('close-modal', name: 'add-track');
    }

    public function removeTrack(int $trackId): void
    {
        if (Auth::id() !== $this->playlist->user_id) {
            return;
        }

        $track = Track::find($trackId);

        if ($track === null) {
            return;
        }

        (new ManagePlaylistTracks)->remove($this->playlist, $track);
        $this->playlist->refresh();
        unset($this->tracks);
    }

    public function render(): View
    {
        return view('livewire.playlists.show', [
            'isOwner' => Auth::id() === $this->playlist->user_id,
        ]);
    }
}
