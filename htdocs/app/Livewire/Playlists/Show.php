<?php

declare(strict_types=1);

namespace App\Livewire\Playlists;

use App\Concerns\InteractsWithTrackLikesAndReposts;
use App\Concerns\InteractsWithTrackPromotion;
use App\Livewire\Actions\ManagePlaylistTracks;
use App\Livewire\Actions\UpdatePlaylist;
use App\Models\Persona;
use App\Models\Playlist;
use App\Models\Track;
use App\Rules\SupportedImageMime;
use App\Support\Seo;
use App\Support\SeoContext;
use App\Support\StorageUrl;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;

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
class Show extends Component
{
    use InteractsWithTrackLikesAndReposts, InteractsWithTrackPromotion;
    use WithFileUploads;

    #[Locked]
    public Playlist $playlist;

    /**
     * Search query for the "Add track" modal. Bound to a debounced
     * input; results re-fetch when it changes.
     */
    public string $trackSearch = '';

    /**
     * Whether the "edit playlist" modal is open.
     */
    public bool $showEditModal = false;

    /**
     * The edit form's fields. They are loaded from the playlist
     * when the modal opens (so the form always starts from the
     * saved values) and written back by `saveEdit()`.
     *
     * The property names are the SHARED ones -- the profile's
     * create modal uses the same names, which is what lets both
     * use the `<x-playlist-editor-modal>` component.
     */
    public string $playlistTitle = '';

    public string $playlistDescription = '';

    public bool $playlistIsPublic = true;

    /**
     * The release date of an album (`Y-m-d`). Empty for a
     * playlist -- a curation has no release date.
     */
    public string $playlistReleaseDate = '';

    /**
     * The freshly cropped banner image (uploaded by the
     * `<x-image-cropper>` component into this property). It is a
     * Livewire temporary upload until `saveEdit()` moves it to
     * the public disk.
     */
    public mixed $playlistBanner = null;

    /**
     * Whether the current banner should be removed when the
     * playlist is saved.
     */
    public bool $removeBanner = false;

    public function mount(Persona $persona, Playlist $playlist, ?bool $album = null): void
    {
        // The URL shape is `/p/{persona:slug}/playlist/{playlist:slug}`
        // so the publishing persona is part of the URL. Reject a
        // playlist that does not belong to the persona in the URL
        // -- that catches a hand-crafted URL like
        // `/p/demo/playlist/other-set` and prevents URL smuggling.
        // 404 (not 403) so the existence of another persona's
        // playlist under another persona's slug doesn't leak.
        abort_unless((int) $playlist->persona_id === (int) $persona->id, 404);

        $viewer = Auth::user();

        // The visibility rule lives in the policy
        // (`PlaylistPolicy::view`): a private playlist is a 404 for
        // anybody who does not manage the publishing persona, and a
        // BLOCKED persona's playlists are hidden with the rest of
        // its public content (the managers and a `moderate-content`
        // holder keep access).
        if (! Gate::forUser($viewer)->allows('view', $playlist)) {
            abort(404);
        }

        // An album and a playlist live under different paths
        // (`/album/{slug}` and `/playlist/{slug}`), so the URL
        // has to agree with the row: an album opened through the
        // playlist URL (or the other way round) is a mistake, so
        // it 404s.
        $isAlbumRoute = request()->routeIs('albums.show') || $album === true;

        abort_unless($playlist->isAlbum() === $isAlbumRoute, 404);

        $this->playlist = $playlist;
    }

    /**
     * The page title. An album is a release, a playlist is a
     * curation -- the page says which one it is.
     */
    public function title(): string
    {
        return $this->playlist->isAlbum() ? __('Album') : __('Playlist');
    }

    /**
     * The URL of this playlist (or album) page. The two live
     * under different paths (`/playlist/{slug}` and
     * `/album/{slug}`), so the share links and the "copy link"
     * button must point at the right one.
     */

    /**
     * May the signed-in account manage this playlist (its roles
     * on the publishing persona allow content management)?
     */
    public function canManage(): bool
    {
        $viewer = Auth::user();

        if ($viewer === null) {
            return false;
        }

        // The rule lives in the policy (`PlaylistPolicy::update`):
        // the account's role on the publishing persona has to allow
        // content management.
        return Gate::forUser($viewer)->allows('update', $this->playlist);
    }

    public function pageUrl(): string
    {
        return route($this->playlist->isAlbum() ? 'albums.show' : 'playlists.show', [
            'persona' => $this->playlist->persona->slug,
            'playlist' => $this->playlist->slug,
        ]);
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
            ->with('persona:id,name,slug,avatar_path')
            ->get();
    }

    /**
     * Public tracks matching `trackSearch` (title LIKE), minus
     * anything already in the playlist. Capped at 10 to keep
     * the modal light. Returns an empty collection for empty
     * queries.
     *
     * An ALBUM is a release by its owner, so only the OWNER
     * persona's tracks are suggested there. A PLAYLIST is a
     * curation and may hold anybody's public track.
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

        $tracks = Track::query()
            ->where('is_public', true)
            ->where('title', 'like', '%'.$query.'%')
            ->whereNotIn('id', $alreadyIn)
            ->with('persona:id,name,slug,avatar_path')
            ->orderByDesc('created_at');

        if ($this->playlist->isAlbum()) {
            $tracks->where('persona_id', $this->playlist->persona_id);
        }

        return $tracks->limit(10)->get();
    }

    public function addTrack(int $trackId): void
    {
        // Authorization: only the playlist owner can add tracks.
        if (! $this->canManage()) {
            return;
        }

        $track = Track::find($trackId);

        if ($track === null || ! $track->is_public) {
            return;
        }

        // An ALBUM holds its OWNER persona's tracks only (it is a
        // release, not a curation). The check is on the server --
        // the id arrives from the browser.
        if ($this->playlist->isAlbum() && (int) $track->persona_id !== (int) $this->playlist->persona_id) {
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
        // the picker re-renders without the just-added track and
        // the list re-orders it at the end.
        $this->trackSearch = '';
        unset($this->tracks, $this->trackResults);

        // The picker lives INSIDE the edit modal (the toolbar's
        // "Add track" button and its standalone modal are gone --
        // the tracklist is managed in one place), so the modal
        // must STAY OPEN. Its track list is an Alpine list, so it
        // is told about the new track instead: the modal's scope
        // appends it (idempotently -- a re-render may have seeded
        // the list from the server already).
        $this->dispatch('playlist-track-added', track: [
            'id' => (int) $track->id,
            'title' => $track->title,
            'artist' => $track->persona->name ?? '',
            'duration' => $track->duration_ms,
            'artwork' => $track->cover_image_path !== null
                ? StorageUrl::public($track->cover_image_path)
                : null,
        ]);
    }

    public function removeTrack(int $trackId): void
    {
        if (! $this->canManage()) {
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

    /**
     * The total length of the playlist as a human-readable label
     * ("1:16:09" or "12:34"). Empty when no track has a known
     * duration.
     */
    public function playlistDurationLabel(): string
    {
        $milliseconds = 0;

        foreach ($this->tracks as $track) {
            $milliseconds += (int) ($track->duration_ms ?? 0);
        }

        if ($milliseconds === 0) {
            return '';
        }

        $seconds = intdiv($milliseconds, 1000);
        $hours = intdiv($seconds, 3600);
        $minutes = intdiv($seconds % 3600, 60);
        $rest = $seconds % 60;

        if ($hours > 0) {
            return sprintf('%d:%02d:%02d', $hours, $minutes, $rest);
        }

        return sprintf('%d:%02d', $minutes, $rest);
    }

    /**
     * Open the "edit playlist" modal.
     *
     * The form starts from the playlist's saved values and the
     * "Tracks" tab starts from the playlist's current order.
     */
    public function openEditModal(): void
    {
        if (! $this->canManage()) {
            abort(403);
        }

        $this->playlistTitle = $this->playlist->title;
        $this->playlistDescription = (string) $this->playlist->description;
        $this->playlistIsPublic = $this->playlist->is_public;
        $this->playlistReleaseDate = $this->playlist->release_date?->format('Y-m-d') ?? '';
        $this->removeBanner = false;

        $this->showEditModal = true;
    }

    /**
     * Close the modal and drop the (possibly edited) form state.
     */
    public function closeEditModal(): void
    {
        $this->showEditModal = false;
        $this->reset(['playlistTitle', 'playlistDescription', 'playlistIsPublic', 'playlistReleaseDate', 'removeBanner']);
        $this->playlistBanner = null;
    }

    /**
     * Save the "Basic info" tab (title / description / privacy).
     */
    public function saveEdit(): void
    {
        if (! $this->canManage()) {
            abort(403);
        }

        $bannerMaxKb = (int) ceil(((int) config('media.banner.max_bytes')) / 1024);

        $validated = $this->validate([
            'playlistTitle' => ['required', 'string', 'max:255'],
            'playlistDescription' => ['nullable', 'string', 'max:5000'],
            'playlistReleaseDate' => ['nullable', 'date_format:Y-m-d'],
            'playlistBanner' => ['nullable', 'file', 'max:'.$bannerMaxKb, new SupportedImageMime],
        ]);

        (new UpdatePlaylist)->update($this->playlist, [
            'title' => $validated['playlistTitle'],
            'description' => $validated['playlistDescription'] ?? null,
            'is_public' => $this->playlistIsPublic,
            // The release date only exists for an album.
            'release_date' => $this->playlist->isAlbum()
                ? ($validated['playlistReleaseDate'] ?? '')
                : null,
            'banner' => $validated['playlistBanner'] ?? null,
            'removeBanner' => $this->removeBanner,
        ]);

        $this->playlist->refresh();
        unset($this->tracks);

        $this->closeEditModal();

        Flux::toast(
            variant: 'success',
            text: $this->playlist->isAlbum()
                ? __('Album updated.')
                : __('Playlist updated.'),
        );
    }

    /**
     * Save the new track order of the "Tracks" tab.
     *
     * The drag & drop list sends the new order as a list of track
     * ids; `ManagePlaylistTracks::reorder()` rewrites the
     * positions.
     *
     * @param  list<int|string>  $trackIds
     */
    public function saveTrackOrder(array $trackIds): void
    {
        if (! $this->canManage()) {
            abort(403);
        }

        (new ManagePlaylistTracks)->reorder($this->playlist, $trackIds);

        $this->playlist->refresh();
        unset($this->tracks);

        // Tell the drag & drop list (which keeps its own client-side
        // copy of the order) that the new order is the saved one, so
        // the "Save changes" button can be disabled again.
        $this->dispatch(
            'playlist-order-saved',
            order: $this->tracks->pluck('id')->map(fn ($id): int => (int) $id)->all(),
        );

        Flux::toast(
            variant: 'success',
            text: __('Track order saved.'),
        );
    }

    /**
     * The per-network share links for the playlist itself.
     *
     * SoundCloud-style: the playlist header carries a "Share"
     * dropdown next to "Copy link". The targets are built server
     * side so they always point at the playlist's current URL.
     *
     * @return array<int, array{key: string, label: string, url: string}>
     */
    public function playlistShareTargets(): array
    {
        $url = $this->pageUrl();
        $title = $this->playlist->title;

        $encodedUrl = rawurlencode($url);
        $encodedTitle = rawurlencode($title);

        return [
            [
                'key' => 'x',
                'label' => 'X',
                'url' => "https://x.com/intent/post?url={$encodedUrl}&text={$encodedTitle}",
            ],
            [
                'key' => 'facebook',
                'label' => 'Facebook',
                'url' => "https://www.facebook.com/sharer/sharer.php?u={$encodedUrl}",
            ],
            [
                'key' => 'whatsapp',
                'label' => 'WhatsApp',
                'url' => "https://wa.me/?text={$encodedTitle}%20{$encodedUrl}",
            ],
            [
                'key' => 'telegram',
                'label' => 'Telegram',
                'url' => "https://t.me/share/url?url={$encodedUrl}&text={$encodedTitle}",
            ],
            [
                'key' => 'reddit',
                'label' => 'Reddit',
                'url' => "https://www.reddit.com/submit?url={$encodedUrl}&title={$encodedTitle}",
            ],
            [
                'key' => 'email',
                'label' => 'Email',
                'url' => "mailto:?subject={$encodedTitle}&body={$encodedUrl}",
            ],
        ];
    }

    /**
     * Delete the playlist. Owner only.
     *
     * The playlist has no files of its own (no cover, no audio),
     * so deleting the row is enough -- the `playlist_track` pivot
     * rows cascade with it.
     */
    public function deletePlaylist(): void
    {
        if (! $this->canManage()) {
            abort(403);
        }

        $this->playlist->delete();

        // An album goes back to the albums tab, a playlist to the
        // playlist library.
        $this->redirect(
            $this->playlist->isAlbum()
                ? route('persona.show', ['persona' => $this->playlist->persona->slug, 'tab' => 'albums'])
                : route('library.playlists'),
            navigate: true,
        );
    }

    public function render(): View
    {
        // The SEO metadata of the page. An album and a playlist
        // share the component; the wording and the structured
        // data follow the flag.
        app(SeoContext::class)->set(Seo::forPlaylist($this->playlist));

        // The payload for the edit modal's "Tracks" tab: the
        // tracks in their current order plus the little bit of
        // metadata the drag & drop rows render.
        $editTracks = $this->tracks->map(fn (Track $track): array => [
            'id' => (int) $track->id,
            'title' => $track->title,
            'artist' => $track->persona->name ?? '',
            'duration' => $track->duration_ms,
            'artwork' => $track->cover_image_path !== null
                ? StorageUrl::public($track->cover_image_path)
                : null,
        ])->all();

        // Livewire v4 reads the page title from the `#[Title]`
        // attribute, which cannot be dynamic -- so the title is
        // set on the view here ("Album" or "Playlist").
        return view('livewire.playlists.show', [
            'isOwner' => $this->canManage(),
            'shareTargets' => $this->playlistShareTargets(),
            'editTracks' => $editTracks,
            'editOrder' => array_column($editTracks, 'id'),
        ])->title($this->title());
    }
}
