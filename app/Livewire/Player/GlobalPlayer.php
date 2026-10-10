<?php

declare(strict_types=1);

namespace App\Livewire\Player;

use App\Livewire\Actions\AddToQueue;
use App\Livewire\Actions\RecordListen;
use App\Livewire\Actions\RemoveFromQueue;
use App\Livewire\Actions\ReorderQueue;
use App\Models\PlayQueueItem;
use App\Models\Track;
use App\Support\StorageUrl;
use Illuminate\Contracts\View\View;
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
     * Vertical height of the WaveSurfer waveform inside the bar,
     * in pixels. Loaded from `config('player.waveform_height')`
     * on mount and written into the waveform container's inline
     * style. The bar itself is `h-12` (48 px), so keep this in
     * the 12 - 32 px range to avoid clipping the title line.
     */
    public int $waveformHeight = 16;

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
     *     duration_ms: ?int,
     * }>
     */
    public array $queue = [];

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
        $track = Track::find($trackId);

        if ($track === null) {
            return null;
        }

        return parse_url(
            route('audio.stream', ['track' => $track->slug]),
            PHP_URL_PATH,
        ) ?: null;
    }

    /**
     * Public URL of the waveform peaks JSON for the given track.
     * Same invocation pattern as audioUrl. Returns a path-relative
     * URL for the same reason.
     */
    public function peaksUrl(int $trackId): ?string
    {
        $track = Track::find($trackId);

        if ($track === null || $track->waveform_path === null) {
            return null;
        }

        return StorageUrl::public($track->waveform_path) ?: null;
    }

    /**
     * Lightweight track summary Alpine reads on load (id, slug, title,
     * artist name, duration_ms). Returns null if the track is gone.
     *
     * @return array{id:int,slug:string,title:string,artist:string,duration_ms:?int}|null
     */
    public function trackSummary(int $trackId): ?array
    {
        $track = Track::with('user:id,name,username')->find($trackId);

        if ($track === null) {
            return null;
        }

        return [
            'id' => $track->id,
            'slug' => $track->slug,
            'title' => $track->title,
            'artist' => $track->user->name,
            'duration_ms' => $track->duration_ms,
        ];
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
        $this->waveformHeight = (int) config('player.waveform_height', 16);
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
                'duration_ms' => $item->track->duration_ms,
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
     * in order, and start playing the first one. Used by the
     * play handler on track cards: clicking play on a track
     * "starts a fresh queue" rather than appending to whatever
     * the user had queued.
     *
     * Existing positions are removed first; new positions start
     * at 1 and are dense. Any tracks in the old queue that the
     * caller didn't pass in are gone (the caller is the source
     * of truth for "what's in the queue now").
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
     * Clear the entire queue. Wired to a "Clear" button in the
     * queue panel; not currently exposed in the UI but cheap to
     * keep for future use.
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
     */
    public function playFromQueue(int $trackId): void
    {
        if (! auth()->check()) {
            return;
        }

        $this->dispatch('track-selected', id: $trackId);
        $this->showQueue = false;
    }

    public function render(): View
    {
        return view('livewire.player.global-player', [
            // Pass the queue to Alpine as initial state so the
            // JS layer can auto-advance to the next item on
            // 'finish' without a server roundtrip.
            'initialQueue' => $this->queue,
            // Waveform height in pixels, from config('player.waveform_height').
            // Applied as inline style on the WaveSurfer container so the
            // bar's 48 px row can fit a smaller (or larger) waveform
            // without re-laying-out the rest of the row.
            'waveformHeight' => $this->waveformHeight,
        ]);
    }
}
