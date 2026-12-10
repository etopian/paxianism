<?php

declare(strict_types=1);

namespace App\Livewire\Playlists;

use App\Livewire\Actions\CreatePlaylist;
use App\Livewire\Actions\ManagePlaylistTracks;
use App\Models\Playlist;
use App\Models\Track;
use App\Support\ActingPersona;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Top-level modal that adds a track to one of the user's playlists.
 *
 * Mounted once in `layouts/app/header.blade.php` AND
 * `layouts/landing.blade.php`, so the "Add to playlist" item in
 * the kebab menu of ANY track card opens it -- the card is
 * rendered inside Stream/Index, Profile/Show, Library/Tracks, a
 * playlist, the search results, ... and none of those know about
 * this modal.
 *
 * Wire protocol:
 *  - The track card's kebab item dispatches a `show-track-playlist`
 *    window event with the track id. The modal's view listens for
 *    it with Alpine (`x-on:show-track-playlist.window`) and calls
 *    `openForTrack()` on this component.
 *
 *    It is an Alpine listener and NOT a Livewire `#[On]`
 *    listener on purpose: Livewire v4 only catches events that
 *    carry Livewire's own marker, so a plain
 *    `window.dispatchEvent(new CustomEvent(...))` would never
 *    reach a `#[On]` handler. (The "post to community" modal
 *    still uses `#[On]` -- that one is dispatched by the browser
 *    too, so it is a known bug.)
 *
 *  - The modal lists the ACTIVE persona's playlists (and its
 *    albums) -- everything the account may add to. A new
 *    playlist can be created from the modal, and the track goes
 *    straight into it.
 *
 * The rules live in the actions:
 *  - `ManagePlaylistTracks::add()` appends the track (and refuses
 *    an ALBUM that may not hold it -- an album is a release by one
 *    persona, so it only takes that persona's own tracks);
 *  - `CreatePlaylist::create()` writes the new playlist for the
 *    active persona.
 *
 * @property-read Collection<int, Playlist> $playlists
 * @property-read bool $hasPlaylists
 */
class AddTrackModal extends Component
{
    public bool $open = false;

    #[Locked]
    public ?int $trackId = null;

    public ?string $trackTitle = null;

    public ?string $trackArtist = null;

    public ?string $coverUrl = null;

    /**
     * The title of the playlist the user is about to create.
     */
    public string $newPlaylistTitle = '';

    /**
     * The search term that filters the playlist list.
     *
     * The list grows with every playlist the account makes, so the
     * modal has to be able to narrow it down.
     */
    public string $search = '';

    /**
     * The playlists the track is already in -- the rows show an
     * "Added" mark instead of the "Add" button.
     *
     * @var list<int>
     */
    public array $addedPlaylistIds = [];

    /**
     * Open the modal for the given track.
     *
     * The track is looked up HERE (not handed in) so the caller
     * only has to know the id -- and so the title, the artist and
     * the cover always come from the live row (a renamed track
     * must not show its old name).
     */
    public function openForTrack(int $trackId): void
    {
        // A guest has no playlist to add to: the modal refuses to
        // open for one (the card's "Add to playlist" item is only
        // rendered for a signed-in account anyway).
        if (Auth::user() === null) {
            $this->close();

            return;
        }

        $track = $this->visibleTrack($trackId);

        if ($track === null) {
            $this->close();

            return;
        }

        $this->trackId = (int) $track->id;
        $this->trackTitle = $track->title;
        $this->trackArtist = $track->persona->name;
        // The thumbnail (a 512px derivative) -- the modal's
        // preview renders this small. Falls back to the full
        // cover for the tracks without a thumb.
        $this->coverUrl = $track->coverThumbUrl();
        $this->newPlaylistTitle = '';
        $this->search = '';
        $this->addedPlaylistIds = [];
        $this->resetErrorBag();
        $this->open = true;
    }

    /**
     * Close the modal and forget the track it was showing.
     */
    public function close(): void
    {
        $this->open = false;
        $this->trackId = null;
        $this->trackTitle = null;
        $this->trackArtist = null;
        $this->coverUrl = null;
        $this->newPlaylistTitle = '';
        $this->search = '';
        $this->addedPlaylistIds = [];
        $this->resetErrorBag();
    }

    /**
     * Add the track to the picked playlist.
     *
     * The playlist id arrives from the browser, so the row is
     * looked up again and the POLICY decides: a playlist belongs
     * to a persona, so the question is never "is this my
     * playlist" but "may I manage the persona that published it".
     */
    public function addToPlaylist(int $playlistId): void
    {
        $user = Auth::user();

        if ($user === null) {
            $this->close();

            return;
        }

        $track = $this->visibleTrack((int) ($this->trackId ?? 0));

        if ($track === null) {
            $this->close();

            return;
        }

        $playlist = Playlist::query()->with('persona:id,name,slug')->find($playlistId);

        if ($playlist === null) {
            $this->addError('playlistId', __('That playlist no longer exists.'));

            return;
        }

        if (! Gate::forUser($user)->allows('addTrack', $playlist)) {
            $this->addError('playlistId', __('You may not add tracks to that playlist.'));

            return;
        }

        // An ALBUM holds its OWNER persona's tracks only (it is a
        // release, not a curation). The action enforces the rule;
        // the modal only reports it.
        $added = (new ManagePlaylistTracks)->add($playlist, $track);

        if (! $added) {
            $this->addError('playlistId', $playlist->tracks()->where('tracks.id', $track->id)->exists()
                ? __('That track is already in this playlist.')
                : __('An album only holds the tracks of its own persona.'));

            return;
        }

        $this->markAdded((int) $playlist->id);

        Flux::toast(
            variant: 'success',
            text: __('Added to :title.', ['title' => $playlist->title]),
        );
    }

    /**
     * Create a playlist and put the track straight into it.
     *
     * The playlist is created for the ACTIVE persona (the same
     * rule the profile's "New playlist" button follows) and the
     * track is added in one go, so the user does not have to
     * create it and then pick it again.
     */
    public function createPlaylistAndAdd(): void
    {
        $user = Auth::user();

        if ($user === null) {
            $this->close();

            return;
        }

        $track = $this->visibleTrack((int) ($this->trackId ?? 0));

        if ($track === null) {
            $this->close();

            return;
        }

        $title = trim($this->newPlaylistTitle);

        if ($title === '') {
            $this->addError('newPlaylistTitle', __('Give the playlist a title.'));

            return;
        }

        try {
            $playlist = (new CreatePlaylist)->create([
                'title' => $title,
                'description' => null,
                'is_public' => true,
                'is_album' => false,
            ]);
        } catch (ValidationException $exception) {
            // The action's errors (an over-long title, the rate
            // limit, "you need a persona") come back with a key
            // that is not a field of this form, so they are
            // re-thrown under the field the user can see.
            $this->addError(
                'newPlaylistTitle',
                $exception->validator->errors()->first() ?: $exception->getMessage(),
            );

            return;
        }

        (new ManagePlaylistTracks)->add($playlist, $track);

        $this->newPlaylistTitle = '';
        $this->markAdded((int) $playlist->id);

        Flux::toast(
            variant: 'success',
            text: __('Created “:title” and added the track.', ['title' => $playlist->title]),
        );
    }

    /**
     * The playlists the track may go into: the ACTIVE persona's
     * playlists AND its albums.
     *
     * An album is a playlist row with the `is_album` flag, so it
     * is listed here too -- but it only accepts its own persona's
     * tracks (the action refuses the others), so the view marks
     * those rows.
     *
     * The list is filtered by the search term: an account with a
     * hundred playlists cannot scroll through all of them.
     *
     * @return Collection<int, Playlist>
     */
    #[Computed]
    public function playlists(): Collection
    {
        $personaId = ActingPersona::id();

        if ($personaId === null) {
            return new Collection;
        }

        $query = Playlist::query()
            ->where('persona_id', $personaId)
            // The playlist URL carries the owner's persona slug,
            // so the view needs the relation -- eager-load it
            // instead of lazy-loading it once per row.
            ->with('persona:id,name,slug');

        $search = trim($this->search);

        if ($search !== '') {
            $query->where('title', 'like', '%'.$search.'%');
        }

        return $query
            ->orderByDesc('created_at')
            ->get();
    }

    /**
     * Whether the account has ANY playlist -- the modal says
     * "you have no playlists yet" when the list is empty because
     * there are none, and "nothing matches your search" when the
     * search came up empty.
     */
    #[Computed]
    public function hasPlaylists(): bool
    {
        $personaId = ActingPersona::id();

        if ($personaId === null) {
            return false;
        }

        return Playlist::query()->where('persona_id', $personaId)->exists();
    }

    /**
     * The track the modal is working on -- looked up again on
     * every action, because the id arrives from the browser.
     *
     * Only a PUBLIC track may go into a playlist (the same rule
     * the playlist's own picker follows) and the viewer must be
     * allowed to see it (a blocked persona's track is a 404 for
     * the public).
     */
    private function visibleTrack(int $trackId): ?Track
    {
        if ($trackId <= 0) {
            return null;
        }

        $track = Track::query()->with('persona:id,name,slug')->find($trackId);

        if ($track === null || ! $track->is_public) {
            return null;
        }

        if (! Gate::allows('view', $track)) {
            return null;
        }

        return $track;
    }

    /**
     * Remember that the track is in this playlist, so the row
     * shows the "Added" mark.
     */
    private function markAdded(int $playlistId): void
    {
        if (! in_array($playlistId, $this->addedPlaylistIds, true)) {
            $this->addedPlaylistIds[] = $playlistId;
        }
    }

    public function render(): View
    {
        return view('livewire.playlists.add-track-modal', [
            'playlists' => $this->playlists,
            'hasPlaylists' => $this->hasPlaylists,
        ]);
    }
}
