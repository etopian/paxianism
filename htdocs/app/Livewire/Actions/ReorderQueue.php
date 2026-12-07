<?php

declare(strict_types=1);

namespace App\Livewire\Actions;

use App\Models\PlayQueueItem;
use Illuminate\Support\Facades\DB;

/**
 * Move a queue item up or down by one position. The global
 * player exposes up/down chevrons in the queue panel; this
 * action implements a single-step move (rather than a
 * free-form "move to position N" because that's the only
 * thing the UI surfaces today, and the rest of the math
 * is identical with a small loop).
 *
 * Bounded at both ends: trying to move the first item up,
 * or the last item down, is a no-op. The compacting step
 * at the end of the transaction keeps the position sequence
 * dense (1..N) so the player's currentIndex math stays
 * consistent.
 */
class ReorderQueue
{
    public const DIRECTION_UP = 'up';

    public const DIRECTION_DOWN = 'down';

    /**
     * Persist a brand-new order for the whole queue.
     *
     * The drag-and-drop in the queue panel sends the complete list
     * of queue item ids in their new order -- a single "move to
     * position N" would have to agree with the client's idea of
     * the positions, and the two would drift apart as soon as one
     * of them is stale. The whole order is unambiguous.
     *
     * Ids that do not belong to the user are ignored (the rows of
     * other users are never touched), and the rows that are NOT
     * part of the new order keep their relative order at the end
     * of the queue.
     *
     * @param  list<int>  $queueItemIds
     */
    public function reorder(int $userId, array $queueItemIds): void
    {
        $ids = array_values(array_unique(array_map('intval', $queueItemIds)));

        if ($ids === []) {
            return;
        }

        DB::transaction(function () use ($userId, $ids): void {
            $items = PlayQueueItem::query()
                ->where('user_id', $userId)
                ->orderBy('position')
                ->get();

            if ($items->isEmpty()) {
                return;
            }

            // The position column is unique per user, so the rows
            // cannot be swapped in place -- they all move out of
            // the way first (negative positions) and are then put
            // back in their new order.
            foreach ($items as $item) {
                $item->update(['position' => -1]);
            }

            $byId = $items->keyBy('id');
            $placed = [];
            $position = 1;

            foreach ($ids as $id) {
                $item = $byId->get($id);

                if ($item === null) {
                    continue; // not this user's row -- ignore it
                }

                $item->update(['position' => $position++]);
                $placed[] = (int) $item->id;
            }

            // The rows that were not part of the new order keep
            // their relative order, after the ones that were.
            foreach ($items as $item) {
                if (in_array((int) $item->id, $placed, true)) {
                    continue;
                }

                $item->update(['position' => $position++]);
            }
        });
    }

    public function execute(int $userId, int $queueItemId, string $direction): void
    {
        if (! in_array($direction, [self::DIRECTION_UP, self::DIRECTION_DOWN], true)) {
            return;
        }

        DB::transaction(function () use ($userId, $queueItemId, $direction): void {
            $item = PlayQueueItem::query()
                ->where('user_id', $userId)
                ->where('id', $queueItemId)
                ->first();

            if ($item === null) {
                return;
            }

            $current = (int) $item->position;

            if ($direction === self::DIRECTION_UP) {
                $neighbour = PlayQueueItem::query()
                    ->where('user_id', $userId)
                    ->where('position', '<', $current)
                    ->orderByDesc('position')
                    ->first();

                if ($neighbour === null) {
                    return; // already at the top
                }

                $swapWith = (int) $neighbour->position;
            } else {
                $neighbour = PlayQueueItem::query()
                    ->where('user_id', $userId)
                    ->where('position', '>', $current)
                    ->orderBy('position')
                    ->first();

                if ($neighbour === null) {
                    return; // already at the bottom
                }

                $swapWith = (int) $neighbour->position;
            }

            // Two-step swap that survives the unique index
            // (we never have two rows with the same position
            // at the same time, even briefly).
            $item->update(['position' => -1]);
            $neighbour->update(['position' => $current]);
            $item->update(['position' => $swapWith]);
        });
    }
}
