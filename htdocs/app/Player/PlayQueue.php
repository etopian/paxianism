<?php

declare(strict_types=1);

namespace App\Player;

use App\Livewire\Actions\AddToQueue;
use App\Livewire\Actions\RemoveFromQueue;
use App\Livewire\Actions\ReorderQueue;
use App\Models\PlayQueueItem;
use App\Models\Track;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * The "now playing / up next" queue that backs the global player.
 *
 * The queue has TWO storage backends:
 *
 *  - a SIGNED-IN user's queue lives in the `play_queue_items`
 *    table (one row per user-track, ordered by `position`). It
 *    survives hard refreshes and follows the user across
 *    devices.
 *  - a GUEST's queue lives in the SESSION, as an ordered list of
 *    track ids. A guest has no account, so there is nothing to
 *    key a database row on -- but a visitor who builds a queue
 *    expects it to survive the navigation (and a refresh) while
 *    they browse, which the session gives us for free.
 *
 * Both backends expose the SAME contract, so `GlobalPlayer` (and
 * anything else that touches the queue) does not have to care who
 * is listening.
 *
 * THE QUEUE ITEM ID
 * -----------------
 * The panel's remove / move-up / move-down buttons send the
 * "queue item id" back to the server. For a signed-in user that
 * is the `play_queue_items.id`; for a guest it is the TRACK id
 * (the session list is keyed by track id). The two id spaces
 * never mix -- a guest's queue lives entirely in the session --
 * so the id is unambiguous in both cases.
 */
class PlayQueue
{
    /**
     * The session key that holds a guest's queue: an ordered list
     * of track ids.
     */
    public const SESSION_KEY = 'play_queue.track_ids';

    /**
     * Whether the queue belongs to a guest (session-backed) rather
     * than to a signed-in user (database-backed).
     */
    public function isGuest(): bool
    {
        return ! Auth::check();
    }

    /**
     * Drop the session-backed (guest) queue.
     *
     * A signed-in user's queue lives in the database, so the
     * session copy is a leftover from their guest session. It is
     * forgotten as soon as the database queue is read, so it
     * cannot come back when they sign out again.
     */
    public function forgetSessionQueue(): void
    {
        if (session()->has(self::SESSION_KEY)) {
            session()->forget(self::SESSION_KEY);
        }
    }

    /**
     * The track ids in the queue, in order.
     *
     * @return list<int>
     */
    public function trackIds(): array
    {
        if ($this->isGuest()) {
            $ids = session(self::SESSION_KEY, []);

            return is_array($ids)
                ? array_values(array_map('intval', $ids))
                : [];
        }

        return array_values(PlayQueueItem::query()
            ->where('user_id', (int) Auth::id())
            ->orderBy('position')
            ->pluck('track_id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all());
    }

    /**
     * The queue rows, ready to be rendered by the queue panel.
     *
     * Each row carries the track fields the panel needs (no
     * audio URL -- the panel does not play, only the bar does).
     *
     * @return list<array{
     *     id: int,
     *     queue_item_id: int,
     *     slug: string,
     *     title: string,
     *     artist: string,
     *     cover_image_path: ?string,
     *     cover_url: ?string,
     *     duration_ms: ?int,
     *     is_public: bool,
     *     stream_key: ?string,
     *     audio_file_url: ?string,
     *     url: string,
     * }>
     */
    public function rows(): array
    {
        if ($this->isGuest()) {
            $ids = $this->trackIds();

            if ($ids === []) {
                return [];
            }

            // The global scopes are dropped: a queued track was
            // visible when it was queued, and the audio file is on
            // disk even before the waveform is. The per-row filter
            // below (`isVisibleTo`) is the queue's own visibility
            // rule: a DELETED track drops out, and so does a track
            // whose persona got BLOCKED meanwhile (unless the
            // viewer manages that persona).
            $tracks = Track::withoutGlobalScope('processed')->withoutGlobalScope('persona_not_blocked')
                ->with('persona:id,name,slug,blocked_at')
                ->whereIn('id', $ids)
                ->get()
                ->keyBy('id');

            $viewer = auth()->user();

            $rows = [];

            foreach ($ids as $id) {
                $track = $tracks->get($id);

                if ($track === null) {
                    // The track was deleted since it was queued.
                    continue;
                }

                if (! $track->isVisibleTo($viewer)) {
                    continue;
                }

                $rows[] = $this->row($track, $id);
            }

            return $rows;
        }

        return array_values(auth()->user()
            ->queueItems()
            // The `processed` global scope is dropped for the
            // relation: a track that was queued while it was visible
            // stays in the queue (the owner's own upload may still
            // be waiting for its waveform).
            ->with(['track' => fn ($query) => $query->withoutGlobalScope('processed')->withoutGlobalScope('persona_not_blocked')->with('persona:id,name,slug,blocked_at')])
            ->get()
            // A track whose persona got BLOCKED drops out for
            // anybody who does not manage it (`isVisibleTo`).
            ->filter(fn (PlayQueueItem $item): bool => $item->track->isVisibleTo(auth()->user()))
            ->map(fn (PlayQueueItem $item): array => $this->row($item->track, (int) $item->id))
            ->values()
            ->all());
    }

    /**
     * Append a track to the queue. Idempotent: a track that is
     * already queued is not added twice.
     */
    public function add(int $trackId): void
    {
        // The scope is dropped: the owner may queue their own track
        // right after the upload, before the waveform is ready.
        $track = Track::withoutGlobalScope('processed')->withoutGlobalScope('persona_not_blocked')->find($trackId);

        if ($track === null) {
            return;
        }

        if ($this->isGuest()) {
            $ids = $this->trackIds();

            if (! in_array($track->id, $ids, true)) {
                $ids[] = (int) $track->id;

                session([self::SESSION_KEY => $ids]);
            }

            return;
        }

        (new AddToQueue)->execute((int) Auth::id(), $track);
    }

    /**
     * Replace the whole queue with the given track ids, in order.
     *
     * The caller is the source of truth: the tracks that are not
     * passed in are gone. Playing a track re-orders the queue
     * through this method -- it never empties it.
     *
     * @param  list<int>  $trackIds
     */
    public function replace(array $trackIds): void
    {
        $ids = array_values(array_unique(array_map('intval', $trackIds)));

        if ($this->isGuest()) {
            session([self::SESSION_KEY => $ids]);

            return;
        }

        $userId = (int) Auth::id();

        DB::transaction(function () use ($userId, $ids): void {
            PlayQueueItem::query()
                ->where('user_id', $userId)
                ->delete();

            foreach ($ids as $i => $trackId) {
                PlayQueueItem::query()->create([
                    'user_id' => $userId,
                    'track_id' => $trackId,
                    'position' => $i + 1,
                ]);
            }
        });
    }

    /**
     * Remove an item from the queue by its queue-item id.
     */
    public function remove(int $queueItemId): void
    {
        if ($this->isGuest()) {
            $ids = array_values(array_filter(
                $this->trackIds(),
                fn (int $id): bool => $id !== $queueItemId,
            ));

            session([self::SESSION_KEY => $ids]);

            return;
        }

        (new RemoveFromQueue)->execute((int) Auth::id(), $queueItemId);
    }

    /**
     * Re-order the queue: the given queue item ids, in the order
     * they should be in.
     *
     * This is what the drag-and-drop in the queue panel calls. The
     * ids are the "queue item ids" -- the `play_queue_items.id`
     * for a signed-in user, the TRACK id for a guest (see the
     * class docblock).
     *
     * Ids that are not part of the queue are ignored, and the
     * items that were not mentioned keep their relative order at
     * the end.
     *
     * @param  array<int, mixed>  $queueItemIds
     */
    public function reorder(array $queueItemIds): void
    {
        $ids = array_values(array_unique(array_map('intval', $queueItemIds)));

        if ($ids === []) {
            return;
        }

        if ($this->isGuest()) {
            $current = $this->trackIds();

            // The guest's queue item id IS the track id.
            $ordered = [];

            foreach ($ids as $id) {
                if (in_array($id, $current, true)) {
                    $ordered[] = $id;
                }
            }

            // The tracks that were not part of the new order keep
            // their relative order, after the ones that were.
            foreach ($current as $id) {
                if (! in_array($id, $ordered, true)) {
                    $ordered[] = $id;
                }
            }

            session([self::SESSION_KEY => $ordered]);

            return;
        }

        (new ReorderQueue)->reorder((int) Auth::id(), $ids);
    }

    /**
     * Move an item up by one position. Bounded at the top.
     */
    public function moveUp(int $queueItemId): void
    {
        $this->move($queueItemId, ReorderQueue::DIRECTION_UP);
    }

    /**
     * Move an item down by one position. Bounded at the bottom.
     */
    public function moveDown(int $queueItemId): void
    {
        $this->move($queueItemId, ReorderQueue::DIRECTION_DOWN);
    }

    /**
     * Empty the queue.
     */
    public function clear(): void
    {
        if ($this->isGuest()) {
            session([self::SESSION_KEY => []]);

            return;
        }

        PlayQueueItem::query()
            ->where('user_id', (int) Auth::id())
            ->delete();
    }

    /**
     * Move an item one step in the given direction.
     */
    private function move(int $queueItemId, string $direction): void
    {
        if ($this->isGuest()) {
            $ids = $this->trackIds();
            $index = array_search($queueItemId, $ids, true);

            if ($index === false) {
                return;
            }

            $target = $direction === ReorderQueue::DIRECTION_UP
                ? $index - 1
                : $index + 1;

            if ($target < 0 || $target >= count($ids)) {
                return; // already at the top / bottom
            }

            [$ids[$index], $ids[$target]] = [$ids[$target], $ids[$index]];

            session([self::SESSION_KEY => array_values($ids)]);

            return;
        }

        (new ReorderQueue)->execute(
            (int) Auth::id(),
            $queueItemId,
            $direction,
        );
    }

    /**
     * Build one row of the queue panel.
     *
     * @return array{
     *     id: int,
     *     queue_item_id: int,
     *     slug: string,
     *     title: string,
     *     artist: string,
     *     cover_image_path: ?string,
     *     cover_url: ?string,
     *     duration_ms: ?int,
     *     is_public: bool,
     *     stream_key: ?string,
     *     audio_file_url: ?string,
     *     url: string,
     * }
     */
    private function row(Track $track, int $queueItemId): array
    {
        return [
            'id' => (int) $track->id,
            'queue_item_id' => $queueItemId,
            'slug' => $track->slug,
            'title' => $track->title,
            'artist' => $track->persona->name ?? '',
            'cover_image_path' => $track->cover_image_path,
            // The path-relative URL of the cover, so the queue
            // panel can show the artwork of the track that is
            // currently playing without building the URL in
            // JavaScript.
            // The thumbnail (a 512px derivative -- the queue rows
            // render this at ~40px). Falls back to the full cover
            // for tracks without a thumb.
            'cover_url' => $track->coverThumbUrl(),
            'duration_ms' => $track->duration_ms,
            // The queue can hold the owner's own private tracks.
            // The "save as playlist" form needs to know, because a
            // public playlist would leak them.
            'is_public' => (bool) $track->is_public,
            // The opaque stream address: the player builds
            // `/audio/<key>` client side and plays without a mint
            // round trip. Only reaches rows the viewer may see
            // (the queue is filtered through the visibility rule).
            'stream_key' => $track->stream_key,
            // The DIRECT nginx URL when this deployment carries the
            // `secure_link` location (null otherwise -- the player
            // then uses `/audio/<key>`). The visitor's audio_token
            // cookie unlocks the location; see `App\Support\AudioToken`.
            'audio_file_url' => $track->audioFileUrl(),
            // The TRACK PAGE of the row, for the "open the track"
            // link in the queue panel. It is built from the LIVE
            // track (and its loaded persona), so a renamed track
            // or a renamed persona never hands out a stale link --
            // and it costs no extra query, the persona is already
            // loaded for the row. Only rows the viewer may see
            // reach this point (the queue is filtered through the
            // visibility rule above).
            'url' => route('tracks.show', [
                'persona' => $track->persona->slug,
                'track' => $track->slug,
            ]),
        ];
    }
}
