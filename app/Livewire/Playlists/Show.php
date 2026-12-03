<?php

declare(strict_types=1);

namespace App\Livewire\Playlists;

use App\Concerns\InteractsWithTrackLikesAndReposts;
use App\Concerns\InteractsWithTrackPromotion;
use App\Livewire\Actions\ManagePlaylistTracks;
use App\Livewire\Actions\UpdatePlaylist;
use App\Models\Playlist;
use App\Models\Track;
use App\Models\User;
use App\Rules\SupportedImageMime;
use App\Support\StorageUrl;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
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
#[Title('Playlist')]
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
     */
    public string $editTitle = '';

    public string $editDescription = '';

    public bool $editIsPublic = true;

    /**
     * The freshly cropped banner image (uploaded by the
     * `<x-image-cropper>` component into this property). It is a
     * Livewire temporary upload until `saveEdit()` moves it to
     * the public disk.
     */
    public mixed $editBanner = null;

    /**
     * Whether the current banner should be removed when the
     * playlist is saved.
     */
    public bool $removeBanner = false;

    public function mount(User $user, Playlist $playlist): void
    {
        // The URL shape is `/u/{user:username}/playlist/{playlist:slug}`
        // so the owner is part of the URL. Reject a playlist that
        // does not belong to the user in the URL -- that catches a
        // hand-crafted URL like `/u/alice/playlist/bob-set` and
        // prevents cross-user URL smuggling. 404 (not 403) so the
        // existence of somebody else's playlist under somebody
        // else's username doesn't leak.
        abort_unless($playlist->user_id === $user->id, 404);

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
        if (Auth::id() !== $this->playlist->user_id) {
            abort(403);
        }

        $this->editTitle = $this->playlist->title;
        $this->editDescription = (string) $this->playlist->description;
        $this->editIsPublic = $this->playlist->is_public;
        $this->removeBanner = false;

        $this->showEditModal = true;
    }

    /**
     * Close the modal and drop the (possibly edited) form state.
     */
    public function closeEditModal(): void
    {
        $this->showEditModal = false;
        $this->reset(['editTitle', 'editDescription', 'editIsPublic', 'removeBanner']);
        $this->editBanner = null;
    }

    /**
     * Save the "Basic info" tab (title / description / privacy).
     */
    public function saveEdit(): void
    {
        if (Auth::id() !== $this->playlist->user_id) {
            abort(403);
        }

        $bannerMaxKb = (int) ceil(((int) config('media.banner.max_bytes')) / 1024);

        $validated = $this->validate([
            'editTitle' => ['required', 'string', 'max:255'],
            'editDescription' => ['nullable', 'string', 'max:5000'],
            'editBanner' => ['nullable', 'file', 'max:'.$bannerMaxKb, new SupportedImageMime],
        ]);

        (new UpdatePlaylist)->update($this->playlist, [
            'title' => $validated['editTitle'],
            'description' => $validated['editDescription'] ?? null,
            'is_public' => $this->editIsPublic,
            'banner' => $validated['editBanner'] ?? null,
            'removeBanner' => $this->removeBanner,
        ]);

        $this->playlist->refresh();
        unset($this->tracks);

        $this->closeEditModal();

        Flux::toast(
            variant: 'success',
            text: __('Playlist updated.'),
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
        if (Auth::id() !== $this->playlist->user_id) {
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
        $url = route('playlists.show', [
            'user' => $this->playlist->user->username,
            'playlist' => $this->playlist->slug,
        ]);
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
        if (Auth::id() !== $this->playlist->user_id) {
            abort(403);
        }

        $this->playlist->delete();

        $this->redirect(route('library.playlists'), navigate: true);
    }

    public function render(): View
    {
        // The payload for the edit modal's "Tracks" tab: the
        // tracks in their current order plus the little bit of
        // metadata the drag & drop rows render.
        $editTracks = $this->tracks->map(fn (Track $track): array => [
            'id' => (int) $track->id,
            'title' => $track->title,
            'artist' => $track->user->name ?? '',
            'duration' => $track->duration_ms,
            'artwork' => $track->cover_image_path !== null
                ? StorageUrl::public($track->cover_image_path)
                : null,
        ])->all();

        return view('livewire.playlists.show', [
            'isOwner' => Auth::id() === $this->playlist->user_id,
            'shareTargets' => $this->playlistShareTargets(),
            'editTracks' => $editTracks,
            'editOrder' => array_column($editTracks, 'id'),
        ]);
    }
}
