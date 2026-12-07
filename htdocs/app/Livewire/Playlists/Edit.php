<?php

declare(strict_types=1);

namespace App\Livewire\Playlists;

use App\Livewire\Actions\CreatePlaylist;
use App\Livewire\Actions\UpdatePlaylist;
use App\Models\Persona;
use App\Models\Playlist;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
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
 * `/p/{persona}/playlist/{slug}/edit`). On save, redirects to the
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

    /**
     * The release date of an album (`Y-m-d`). Empty for a
     * playlist -- a curation has no release date.
     */
    public string $releaseDate = '';

    /**
     * Is this the album flavour of the page? An album is a
     * release, a playlist is a curation -- the page says which
     * one it is.
     */
    public bool $isAlbum = false;

    public function mount(?Playlist $playlist = null, ?Persona $persona = null, ?bool $album = null): void
    {
        if (Auth::id() === null) {
            abort(403);
        }

        // The album pages use this same component: `/albums/new`
        // creates an album and `/p/{persona}/album/{slug}/edit`
        // edits one. The route says which flavour this is.
        $this->isAlbum = request()->routeIs('albums.create') || request()->routeIs('albums.edit') || $album === true;

        if ($playlist !== null) {
            $viewer = Auth::user();

            // The rule lives in the policy (`PlaylistPolicy::update`):
            // the account's role on the publishing persona has to
            // allow content management.
            if (! Gate::forUser($viewer)->allows('update', $playlist)) {
                abort(403);
            }

            // The edit URL carries the owner's persona slug
            // (`/p/{persona}/playlist/{slug}/edit`). Reject a
            // playlist that does not belong to that user so a
            // hand-crafted URL cannot smuggle somebody else's
            // playlist into the editor.
            abort_unless($persona === null || (int) $playlist->persona_id === (int) $persona->id, 404);

            // The two flavours have their own URLs: an album is
            // edited under `/p/{persona}/album/{slug}/edit` and a
            // playlist under `/p/{persona}/playlist/{slug}/edit`.
            // Editing an album through the playlist URL (or the
            // other way round) is a mistake, so it 404s.
            abort_unless($playlist->isAlbum() === $this->isAlbum, 404);

            $this->playlist = $playlist;
            $this->title = $playlist->title;
            $this->description = (string) $playlist->description;
            $this->isPublic = $playlist->is_public;
            $this->releaseDate = $playlist->release_date?->format('Y-m-d') ?? '';

            return;
        }

        // A NEW playlist: it belongs to the acting persona (or to
        // the persona the URL names). The rule lives in the policy
        // (`PersonaPolicy::publish`). The page itself is not
        // refused -- an account without a persona gets a readable
        // message when it saves (see `CreatePlaylist`).
    }

    public function save(): void
    {
        $validated = $this->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'releaseDate' => ['nullable', 'date_format:Y-m-d'],
            'isPublic' => ['boolean'],
        ]);

        if ($this->playlist === null) {
            $playlist = (new CreatePlaylist)->create([
                'title' => $validated['title'],
                'description' => $validated['description'] ?? null,
                'is_public' => $validated['isPublic'] ?? true,
                'is_album' => $this->isAlbum,
                'release_date' => $this->isAlbum ? ($validated['releaseDate'] ?? null) : null,
            ]);

            // Send the owner straight to the show page so they can
            // start adding tracks without an extra click.
            $this->redirectRoute($this->isAlbum ? 'albums.show' : 'playlists.show', [
                'persona' => $playlist->persona->slug,
                'playlist' => $playlist->slug,
            ], navigate: true);

            return;
        }

        (new UpdatePlaylist)->update($this->playlist, [
            'title' => $validated['title'],
            'description' => $validated['description'] ?? null,
            'is_public' => $validated['isPublic'] ?? true,
            'release_date' => $this->isAlbum ? ($validated['releaseDate'] ?? null) : null,
        ]);

        session()->flash('status', $this->isAlbum ? __('Album updated.') : __('Playlist updated.'));
    }

    public function render(): View
    {
        return view('livewire.playlists.edit');
    }
}
