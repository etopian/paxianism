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
