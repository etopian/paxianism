<?php

declare(strict_types=1);

namespace App\Livewire\Playlists;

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
 * The owner sees both public and private; the owner also gets an
 * "add tracks" picker and a remove button per track.
 *
 * @property-read Collection<int, Track> $tracks
 */
#[Layout('layouts.landing')]
#[Title('Playlist')]
class Show extends Component
{
    public Playlist $playlist;

    public string $newTrackQuery = '';

    public function mount(Playlist $playlist): void
    {
        if (! $playlist->is_public && $playlist->user_id !== Auth::id()) {
            abort(404);
        }

        $this->playlist = $playlist;
    }

    /**
     * Tracks in this playlist, ordered by `position` (already in the
     * relation definition).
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
        unset($this->tracks);
    }

    public function render(): View
    {
        return view('livewire.playlists.show', [
            'isOwner' => Auth::id() === $this->playlist->user_id,
        ]);
    }
}
