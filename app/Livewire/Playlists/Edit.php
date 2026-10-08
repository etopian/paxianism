<?php

declare(strict_types=1);

namespace App\Livewire\Playlists;

use App\Livewire\Actions\CreatePlaylist;
use App\Livewire\Actions\ManagePlaylistTracks;
use App\Livewire\Actions\UpdatePlaylist;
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
 * Create or edit a playlist. The same component handles both
 * `/playlists/new` (no `playlist` arg) and `/playlists/{slug}/edit`.
 *
 * For new playlists, the form is a 3-field card (title / description
 * / visibility). Once saved, the component redirects to the edit
 * page so the owner can add tracks.
 *
 * For existing playlists, the form re-uses the same 3 fields and
 * adds a "tracks in this playlist" list plus an "add a track" form
 * (search by title, pick a public track not already in the list).
 */
#[Layout('layouts.app')]
#[Title('Edit playlist')]
class Edit extends Component
{
    public ?Playlist $playlist = null;

    public string $title = '';

    public string $description = '';

    public bool $isPublic = true;

    public string $trackSearch = '';

    public function mount(?Playlist $playlist = null): void
    {
        if (Auth::id() === null) {
            abort(403);
        }

        if ($playlist !== null) {
            // Authorization: only the owner can edit.
            if ($playlist->user_id !== Auth::id()) {
                abort(403);
            }
            $this->playlist = $playlist;
            $this->title = $playlist->title;
            $this->description = (string) $playlist->description;
            $this->isPublic = $playlist->is_public;
        }
    }

    /**
     * Tracks already in the playlist. Mirrors Show::tracks() so the
     * owner can see what they've added and remove it.
     *
     * @return Collection<int, Track>
     */
    #[Computed]
    public function tracks(): Collection
    {
        if ($this->playlist === null) {
            /** @var Collection<int, Track> */
            return new Collection;
        }

        return $this->playlist->tracks()
            ->with('user:id,name,username,avatar_path')
            ->get();
    }

    /**
     * Search results for the "add a track" picker. Public tracks
     * whose title matches the query, minus the tracks already in the
     * playlist. Limited to 10 to keep the page light.
     *
     * @return Collection<int, Track>
     */
    #[Computed]
    public function trackResults(): Collection
    {
        if ($this->playlist === null || trim($this->trackSearch) === '') {
            /** @var Collection<int, Track> */
            return new Collection;
        }

        $alreadyIn = $this->playlist->tracks()->pluck('tracks.id')->all();

        return Track::query()
            ->where('is_public', true)
            ->where('title', 'like', '%'.trim($this->trackSearch).'%')
            ->whereNotIn('id', $alreadyIn)
            ->with('user:id,name,username,avatar_path')
            ->orderByDesc('created_at')
            ->limit(10)
            ->get();
    }

    public function save(): void
    {
        $validated = $this->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'isPublic' => ['boolean'],
        ]);

        if ($this->playlist === null) {
            $playlist = (new CreatePlaylist)->create([
                'title' => $validated['title'],
                'description' => $validated['description'] ?? null,
                'is_public' => $validated['isPublic'] ?? true,
            ]);

            $this->redirectRoute('playlists.edit', ['playlist' => $playlist->slug], navigate: true);

            return;
        }

        (new UpdatePlaylist)->update($this->playlist, [
            'title' => $validated['title'],
            'description' => $validated['description'] ?? null,
            'is_public' => $validated['isPublic'] ?? true,
        ]);

        session()->flash('status', __('Playlist updated.'));
    }

    public function addTrack(int $trackId): void
    {
        if ($this->playlist === null) {
            return;
        }

        $track = Track::find($trackId);

        if ($track === null || ! $track->is_public) {
            return;
        }

        (new ManagePlaylistTracks)->add($this->playlist, $track);
        $this->trackSearch = '';
        unset($this->tracks, $this->trackResults);
    }

    public function removeTrack(int $trackId): void
    {
        if ($this->playlist === null) {
            return;
        }

        $track = Track::find($trackId);

        if ($track === null) {
            return;
        }

        (new ManagePlaylistTracks)->remove($this->playlist, $track);
        unset($this->tracks, $this->trackResults);
    }

    public function render(): View
    {
        return view('livewire.playlists.edit');
    }
}
