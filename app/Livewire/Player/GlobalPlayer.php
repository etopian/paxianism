<?php

declare(strict_types=1);

namespace App\Livewire\Player;

use App\Livewire\Actions\AddToQueue;
use App\Livewire\Actions\CreatePlaylist;
use App\Livewire\Actions\ManagePlaylistTracks;
use App\Livewire\Actions\RecordListen;
use App\Livewire\Actions\RemoveFromQueue;
use App\Livewire\Actions\ReorderQueue;
use App\Models\Playlist;
use App\Models\PlayQueueItem;
use App\Models\Track;
use App\Support\StorageUrl;
use App\Support\Throttle;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

/**
 * Persistent audio player shown at the bottom of every page that uses
 * the `layouts.app` or `layouts.landing` layout.
 *
 * The actual WaveSurfer.js instance is created and torn down by Alpine
 * on the client; this component is the data layer — it provides the
 * URLs (audio stream + waveform peaks), a single Livewire action
 * (`loadTrack`) that a page can dispatch to start playback, and the
 * "now playing" queue that backs the global player.
 *
 * Playback state (currentTrackId, position) lives in localStorage so
 * the audio survives page navigation without a server roundtrip. The
 * queue itself is DB-backed (one row per user-track, ordered by
 * position) so it survives hard refreshes and is per-user across
 * devices.
 */
class GlobalPlayer extends Component
{
    /**
     * Whether the queue panel is currently open. Bound to a
     * `<flux:modal wire:model="showQueue">` so the modal opens
     * and closes with this flag.
     */
    public bool $showQueue = false;

    /**
     * The user's play queue, ordered by position. Each entry has
     * the track fields Alpine needs to render the queue panel
     * (no audio_url — the panel doesn't play, only the bar does).
     *
     * @var list<array{
     *     id: int,
     *     queue_item_id: int,
     *     slug: string,
     *     title: string,
     *     artist: string,
     *     cover_image_path: ?string,
     *     cover_url: ?string,
     *     duration_ms: ?int,
     *     is_public: bool,
     * }>
     */
    public array $queue = [];

    /**
     * Whether the "save the queue as a playlist" form is open
     * inside the queue panel.
     */
    public bool $showSavePlaylistForm = false;

    /**
     * The title of the playlist that is about to be created from
     * the queue.
     */
    public string $playlistTitle = '';

    /**
     * Whether the playlist created from the queue is public.
     *
     * Defaults to false: a queue can contain the owner's PRIVATE
     * tracks, and a public playlist would leak their title and
     * cover to everyone (the playlist page renders the track
     * cards of every track it holds).
     */
    public bool $playlistIsPublic = false;

    /**
     * Public URL of the audio stream endpoint for the given track.
     * Kept as a Livewire method (not a computed property) so it can be
     * invoked directly from Alpine: `$wire.call('audioUrl', trackId)`.
     *
     * Returns a path-relative URL (e.g. `/audio/my-track`) so the
     * browser resolves it against the current page's origin. This
     * avoids CORS failures when `APP_URL` (which `route()` uses to
     * build absolute URLs) disagrees with the host the user is
     * actually browsing on — a common local-dev gotcha when switching
     * between `http://localhost:8000` and `http://127.0.0.1:8000`.
     */
    public function audioUrl(int $trackId): ?string
    {
        $track = $this->visibleTrack($trackId);

        if ($track === null) {
            return null;
        }

        return parse_url(
            route('audio.stream', ['track' => $track->slug]),
            PHP_URL_PATH,
        ) ?: null;
    }

    /**
     * URL of the waveform peaks JSON for the given track.
     *
     * The peaks live on the PRIVATE `tracks` disk, so they are
     * streamed through `AudioStreamController::peaks()` (which
     * applies the same visibility rule as the audio: public tracks
     * for anybody, private tracks only for their owner). The URL
     * is path-relative for the same reason `audioUrl()` is.
     */
    public function peaksUrl(int $trackId): ?string
    {
        $track = $this->visibleTrack($trackId);

        if ($track === null || $track->waveform_path === null) {
            return null;
        }

        return parse_url(
            route('audio.peaks', ['track' => $track->slug]),
            PHP_URL_PATH,
        ) ?: null;
    }

    /**
     * Lightweight track summary Alpine reads on load (id, slug, title,
     * artist name, duration_ms, cover_url). Returns null if the track
     * is gone.
     *
     * @return array{id:int,slug:string,title:string,artist:string,duration_ms:?int,cover_url:?string}|null
     */
    public function trackSummary(int $trackId): ?array
    {
        $track = $this->visibleTrack($trackId);

        if ($track === null) {
            return null;
        }

        return [
            'id' => $track->id,
            'slug' => $track->slug,
            'title' => $track->title,
            'artist' => $track->user->name,
            'duration_ms' => $track->duration_ms,
            // The queue panel renders the cover of the
            // currently playing track from this summary,
            // so the URL is built here (path-relative, like
            // every other image in the app) instead of
            // being assembled in JavaScript.
            'cover_url' => $track->cover_image_path
                ? StorageUrl::public($track->cover_image_path)
                : null,
        ];
    }

    /**
     * Format a duration in milliseconds as `m:ss` (or `h:mm:ss` for
     * anything over an hour).
     *
     * Used for the per-track duration in the queue panel and for
     * the total length of the queue. Unknown durations render as
     * `--:--` so the column stays aligned.
     */
    public function durationLabel(?int $milliseconds): string
    {
        if ($milliseconds === null || $milliseconds <= 0) {
            return '--:--';
        }

        $totalSeconds = (int) round($milliseconds / 1000);
        $hours = intdiv($totalSeconds, 3600);
        $minutes = intdiv($totalSeconds % 3600, 60);
        $seconds = $totalSeconds % 60;

        if ($hours > 0) {
            return sprintf('%d:%02d:%02d', $hours, $minutes, $seconds);
        }

        return sprintf('%d:%02d', $minutes, $seconds);
    }

    /**
     * The total length of the queue as a human-readable label
     * ("12 min", "1 hr 5 min").
     */
    public function queueDurationLabel(): string
    {
        $total = 0;

        foreach ($this->queue as $item) {
            $total += (int) ($item['duration_ms'] ?? 0);
        }

        if ($total <= 0) {
            return '';
        }

        $minutes = (int) round($total / 60000);

        if ($minutes < 1) {
            return __('less than a minute');
        }

        if ($minutes < 60) {
            return trans_choice('{1} :count minute|[2,*] :count minutes', $minutes, ['count' => $minutes]);
        }

        $hours = intdiv($minutes, 60);
        $rest = $minutes % 60;

        return $rest === 0
            ? trans_choice('{1} :count hour|[2,*] :count hours', $hours, ['count' => $hours])
            : sprintf('%s %s', trans_choice('{1} :count hour|[2,*] :count hours', $hours, ['count' => $hours]), trans_choice('{1} :count minute|[2,*] :count minutes', $rest, ['count' => $rest]));
    }

    /**
     * Record a listen for the current track. Called by the Alpine
     * globalPlayer once the position crosses the dedupe threshold
     * (30 s). Returns silently for guests with no track; the
     * RecordListen action handles dedupe.
     */
    public function recordPlay(int $trackId): void
    {
        $track = Track::find($trackId);

        if ($track === null) {
            return;
        }

        (new RecordListen)->record($track, request());
    }

    /**
     * Hydrate the queue from the DB on mount. Guests have no queue.
     */
    public function mount(): void
    {
        $this->refreshQueue();
    }

    /**
     * Reload the queue from the DB. Called after any mutation
     * (add/remove/reorder) so the panel re-renders with the
     * new state.
     */
    public function refreshQueue(): void
    {
        if (! auth()->check()) {
            $this->queue = [];

            return;
        }

        $this->queue = array_values(auth()->user()
            ->queueItems()
            ->with('track.user:id,name')
            ->get()
            ->map(fn ($item) => [
                'id' => (int) $item->track->id,
                'queue_item_id' => (int) $item->id,
                'slug' => $item->track->slug,
                'title' => $item->track->title,
                'artist' => $item->track->user->name,
                'cover_image_path' => $item->track->cover_image_path,
                // The path-relative URL of the cover, so the
                // queue panel can show the artwork of the
                // track that is currently playing without
                // building the URL in JavaScript.
                'cover_url' => $item->track->cover_image_path
                    ? StorageUrl::public($item->track->cover_image_path)
                    : null,
                'duration_ms' => $item->track->duration_ms,
                // The queue can hold the owner's own private
                // tracks. The "save as playlist" form needs to
                // know, because a public playlist would leak
                // them.
                'is_public' => (bool) $item->track->is_public,
            ])
            ->all());
    }

    /**
     * Append a track to the queue. Idempotent on the action layer
     * (re-adding is a no-op). Guests are silently ignored — the
     * "Add to queue" button on track cards isn't shown to guests.
     */
    public function addToQueue(int $trackId): void
    {
        if (! auth()->check()) {
            return;
        }

        $track = Track::find($trackId);

        if ($track === null) {
            return;
        }

        (new AddToQueue)->execute((int) auth()->id(), $track);
        $this->refreshQueue();
    }

    /**
     * Replace the entire queue with the given list of track IDs,
     * in order.
     *
     * Existing positions are removed first; new positions start
     * at 1 and are dense. Any tracks in the old queue that the
     * caller didn't pass in are gone (the caller is the source
     * of truth for "what's in the queue now").
     *
     * Used by `playTrackInQueue()` -- playing a track re-orders
     * the queue, it never empties it.
     *
     * @param  list<int>  $trackIds
     */
    public function replaceQueue(array $trackIds): void
    {
        if (! auth()->check()) {
            return;
        }

        $userId = (int) auth()->id();

        // Resolve + dedupe + filter to tracks that exist and
        // are visible to this user. We don't enforce visibility
        // here because queue items are private to the user and
        // the public-track check is the only "visibility" rule
        // we have; private tracks can still be queued.
        $validIds = Track::query()
            ->whereIn('id', array_values(array_unique($trackIds)))
            ->pluck('id')
            ->all();

        // Preserve the caller's order rather than the natural DB
        // order — if the caller says [3, 1, 2], the queue should
        // be 3, 1, 2.
        $orderedIds = array_filter(
            array_unique($trackIds),
            fn ($id) => in_array((int) $id, $validIds, true),
        );

        \DB::transaction(function () use ($userId, $orderedIds): void {
            PlayQueueItem::query()
                ->where('user_id', $userId)
                ->delete();

            foreach (array_values($orderedIds) as $i => $trackId) {
                PlayQueueItem::query()->create([
                    'user_id' => $userId,
                    'track_id' => (int) $trackId,
                    'position' => $i + 1,
                ]);
            }
        });

        $this->refreshQueue();
    }

    /**
     * Append a list of tracks to the user's queue.
     *
     * Used by the playlist page's "Add to play queue" button: every
     * track of the playlist joins the queue, in the playlist's
     * order, at the END of the queue (the user's existing
     * "now playing / up next" order is preserved).
     *
     * Tracks that are already queued are skipped (the
     * `AddToQueue` action is idempotent), so the button is safe
     * to click twice.
     *
     * @param  list<int>  $trackIds
     */
    public function addTracksToQueue(array $trackIds): void
    {
        if (! auth()->check()) {
            return;
        }

        $userId = (int) auth()->id();

        // Key the tracks by id so the CALLER's order is kept --
        // a `whereIn` query returns them in the database's order,
        // which would shuffle the playlist.
        $tracks = Track::query()
            ->whereIn('id', array_map('intval', $trackIds))
            ->get()
            ->keyBy('id');

        foreach ($trackIds as $trackId) {
            $track = $tracks->get((int) $trackId);

            if ($track === null) {
                continue;
            }

            (new AddToQueue)->execute($userId, $track);
        }

        $this->refreshQueue();
    }

    /**
     * Open the "save the queue as a playlist" form inside the
     * queue panel. The title is pre-filled with something the
     * user can edit (or just accept).
     */
    public function openSavePlaylistForm(): void
    {
        if (! auth()->check() || $this->queue === []) {
            return;
        }

        $this->playlistTitle = __('Queue · :date', ['date' => now()->format('M j')]);
        $this->playlistIsPublic = false;
        $this->showSavePlaylistForm = true;
    }

    /**
     * Close the form without creating anything.
     */
    public function cancelSavePlaylist(): void
    {
        $this->showSavePlaylistForm = false;
        $this->playlistTitle = '';
    }

    /**
     * Create a playlist from the current queue.
     *
     * The tracks are added in queue order. The queue itself is
     * NOT touched -- saving it as a playlist leaves the queue
     * exactly as it was.
     *
     * The playlist is private unless the user explicitly ticks
     * the "public" box, and it stays private when the queue
     * holds a private track: the playlist page renders the track
     * cards of every track it holds, so a public playlist with a
     * private track in it would leak that track's title and
     * cover to everyone.
     */
    public function saveQueueAsPlaylist(): void
    {
        $user = auth()->user();

        if ($user === null || $this->queue === []) {
            $this->cancelSavePlaylist();

            return;
        }

        // Rate limit: 10 playlists an hour per user.
        Throttle::hit('playlists:'.(int) $user->id, 10, 3600);

        $title = trim($this->playlistTitle);

        // The playlist title is a public property, so it can be
        // anything the client sends -- validate it before it
        // reaches the database.
        $this->validate([
            'playlistTitle' => ['nullable', 'string', 'max:255'],
        ]);

        if ($title === '') {
            $title = __('Queue · :date', ['date' => now()->format('M j')]);
        }

        // Keep the queue's order.
        $trackIds = array_map(fn (array $item): int => (int) $item['id'], $this->queue);

        $tracks = Track::query()
            ->whereIn('id', $trackIds)
            ->get()
            ->keyBy('id');

        $ordered = [];

        foreach ($trackIds as $trackId) {
            $track = $tracks->get($trackId);

            if ($track !== null) {
                $ordered[] = $track;
            }
        }

        $playlist = (new CreatePlaylist)->create([
            'title' => $title,
            'description' => null,
            'is_public' => $this->playlistIsPublic && ! $this->queueHasPrivateTracks(),
        ]);

        $added = (new ManagePlaylistTracks)->addMany($playlist, $ordered);

        $this->cancelSavePlaylist();

        Flux::toast(
            variant: 'success',
            text: __('Saved :count tracks to ":title".', [
                'count' => $added,
                'title' => $playlist->title,
            ]),
        );
    }

    /**
     * Whether the queue holds at least one private track.
     */
    public function queueHasPrivateTracks(): bool
    {
        foreach ($this->queue as $item) {
            if (! $item['is_public']) {
                return true;
            }
        }

        return false;
    }

    /**
     * Make the given track the "now playing" item of the queue
     * WITHOUT throwing the rest of the queue away.
     *
     * The played track becomes the first item and the tracks
     * that were already queued keep their relative order after
     * it. Playing a track must never empty the queue -- the user
     * builds a queue over time and expects it to survive.
     *
     * The queue is ordered "now playing, then up next", which is
     * why the played track goes first: the next / previous
     * buttons and the auto-advance on 'finish' all walk the
     * queue from the current track.
     */
    public function playTrackInQueue(int $trackId): void
    {
        if (! auth()->check()) {
            return;
        }

        $track = Track::find($trackId);

        if ($track === null) {
            return;
        }

        $userId = (int) auth()->id();

        $queued = PlayQueueItem::query()
            ->where('user_id', $userId)
            ->orderBy('position')
            ->pluck('track_id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        // The track that is playing goes first, the rest keep
        // their order after it. Nothing is dropped, and a track
        // that is already queued is not duplicated.
        $ordered = array_values(array_unique(array_merge([(int) $track->id], $queued)));

        $this->replaceQueue($ordered);
    }

    /**
     * Remove a queue item by its id. Silently no-ops for items
     * the user doesn't own (the Livewire layer is the only
     * caller and we don't expose this to direct input).
     */
    public function removeFromQueue(int $queueItemId): void
    {
        if (! auth()->check()) {
            return;
        }

        (new RemoveFromQueue)->execute((int) auth()->id(), $queueItemId);
        $this->refreshQueue();
    }

    /**
     * Move a queue item up by one position. Bounded at the top.
     */
    public function moveQueueItemUp(int $queueItemId): void
    {
        if (! auth()->check()) {
            return;
        }

        (new ReorderQueue)->execute(
            (int) auth()->id(),
            $queueItemId,
            ReorderQueue::DIRECTION_UP,
        );
        $this->refreshQueue();
    }

    /**
     * Move a queue item down by one position. Bounded at the bottom.
     */
    public function moveQueueItemDown(int $queueItemId): void
    {
        if (! auth()->check()) {
            return;
        }

        (new ReorderQueue)->execute(
            (int) auth()->id(),
            $queueItemId,
            ReorderQueue::DIRECTION_DOWN,
        );
        $this->refreshQueue();
    }

    /**
     * Clear the entire queue. Wired to the "Clear" button in the
     * queue panel.
     */
    public function clearQueue(): void
    {
        if (! auth()->check()) {
            return;
        }

        PlayQueueItem::query()
            ->where('user_id', (int) auth()->id())
            ->delete();

        $this->refreshQueue();
    }

    /**
     * Open the queue panel. Wired to a button in the global
     * player bar; closes via the modal's close button.
     */
    public function openQueue(): void
    {
        $this->showQueue = true;
    }

    /**
     * Open the queue panel AND dispatch a `track-selected`
     * event so the global player jumps to the clicked track
     * (and starts playing it). Called from the queue panel
     * when the user clicks a track in the list.
     *
     * The panel STAYS OPEN: picking a track is not "I'm done
     * here" -- the user usually wants to keep rearranging the
     * queue or pick another track. The "now playing" marker
     * moves to the row they clicked (the highlight is bound to
     * the player's Alpine state, so it follows along).
     *
     * The queue is NOT rebuilt here either: picking a track
     * out of the queue means "play this one", not "throw the
     * queue away and start over". The `keepQueue` flag tells
     * the Alpine player to leave the server-side queue alone
     * (the track cards, which DO re-order the queue, don't set
     * it).
     */
    public function playFromQueue(int $trackId): void
    {
        if (! auth()->check()) {
            return;
        }

        $item = collect($this->queue)->firstWhere('id', $trackId);

        // The FULL track payload, not just the id: dispatching
        // only the id left the player bar without a title and
        // forced the audio URL through an extra server round
        // trip (the player needs the slug to build the stream
        // URL itself).
        $payload = [
            'id' => $trackId,
            'slug' => $item['slug'] ?? null,
            'title' => $item['title'] ?? '',
            'artist' => $item['artist'] ?? '',
            'duration_ms' => $item['duration_ms'] ?? null,
            'cover_url' => $item['cover_url'] ?? null,
            'keepQueue' => true,
        ];

        $this->dispatch('track-selected', ...$payload);
    }

    /**
     * A track the caller is allowed to see.
     *
     * The global player is mounted in the PUBLIC layout, so its
     * methods are callable by an anonymous visitor. A private
     * track's title, slug, artist, duration and waveform must
     * not leak to somebody who is not the owner -- the same rule
     * the track page, the audio stream and the embed controller
     * apply (private tracks 404 for non-owners).
     *
     * Returns null when the track does not exist or is not
     * visible to the current user.
     */
    private function visibleTrack(int $trackId): ?Track
    {
        $track = Track::with('user:id,name,username')->find($trackId);

        if ($track === null) {
            return null;
        }

        if (! $track->is_public && $track->user_id !== Auth::id()) {
            return null;
        }

        return $track;
    }

    public function render(): View
    {
        return view('livewire.player.global-player', [
            // Pass the queue to Alpine as initial state so the
            // JS layer can auto-advance to the next item on
            // 'finish' without a server roundtrip.
            'initialQueue' => $this->queue,
        ]);
    }
}
