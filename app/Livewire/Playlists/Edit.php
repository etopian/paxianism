<?php

declare(strict_types=1);

namespace App\Livewire\Playlists;

use App\Livewire\Actions\CreatePlaylist;
use App\Livewire\Actions\UpdatePlaylist;
use App\Models\Playlist;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Metadata-only editor for a playlist (title / description /
 * visibility). Track management — add / remove / reorder — lives
 * on the playlist's public Show page, NOT here, so the show page
 * can stay open while the owner curates it.
 *
 * Mounts with either no `playlist` arg (create flow at
 * `/playlists/new`) or an existing Playlist (edit flow at
 * `/u/{username}/playlist/{slug}/edit`). On save, redirects to the
 * show page so the owner can immediately start adding tracks.
 */
#[Layout('layouts.app')]
#[Title('Edit playlist')]
class Edit extends Component
{
    #[Locked]
    public ?Playlist $playlist = null;

    public string $title = '';

    public string $description = '';

    public bool $isPublic = true;

    public function mount(?Playlist $playlist = null, ?User $user = null): void
    {
        if (Auth::id() === null) {
            abort(403);
        }

        if ($playlist !== null) {
            if ($playlist->user_id !== Auth::id()) {
                abort(403);
            }

            // The edit URL carries the owner's username
            // (`/u/{username}/playlist/{slug}/edit`). Reject a
            // playlist that does not belong to that user so a
            // hand-crafted URL cannot smuggle somebody else's
            // playlist into the editor.
            abort_unless($user === null || $playlist->user_id === $user->id, 404);

            $this->playlist = $playlist;
            $this->title = $playlist->title;
            $this->description = (string) $playlist->description;
            $this->isPublic = $playlist->is_public;
        }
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

            // Send the owner straight to the show page so they can
            // start adding tracks without an extra click.
            $this->redirectRoute('playlists.show', [
                'user' => $playlist->user->username,
                'playlist' => $playlist->slug,
            ], navigate: true);

            return;
        }

        (new UpdatePlaylist)->update($this->playlist, [
            'title' => $validated['title'],
            'description' => $validated['description'] ?? null,
            'is_public' => $validated['isPublic'] ?? true,
        ]);

        session()->flash('status', __('Playlist updated.'));
    }

    public function render(): View
    {
        return view('livewire.playlists.edit');
    }
}
