<?php

declare(strict_types=1);

namespace App\Livewire\Actions;

use App\Models\PlayQueueItem;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Remove a track from the user's queue by its queue-item id.
 *
 * Re-numbers the positions of the items that came after the
 * removed one so the remaining queue is still a contiguous
 * 1..N sequence. Gaps would confuse the global player's
 * currentIndex math ("what's next after position 7?")
 * without a re-number, so we keep the sequence dense.
 *
 * Silently no-ops if the item doesn't belong to the user;
 * the controller is the only place we accept input from and
 * it has already verified ownership.
 */
class RemoveFromQueue
{
    public function execute(int $userId, int $queueItemId): void
    {
        DB::transaction(function () use ($userId, $queueItemId): void {
            $item = PlayQueueItem::query()
                ->where('user_id', $userId)
                ->where('id', $queueItemId)
                ->first();

            if ($item === null) {
                return;
            }

            // The rule lives in the policy (`PlayQueueItemPolicy::delete`):
            // a queue row belongs to ONE account.
            $actor = User::query()->find($userId);

            if ($actor === null || ! Gate::forUser($actor)->allows('delete', $item)) {
                return;
            }

            $removedPosition = (int) $item->position;
            $item->delete();

            // Compact the trailing positions down by 1.
            PlayQueueItem::query()
                ->where('user_id', $userId)
                ->where('position', '>', $removedPosition)
                ->decrement('position');
        });
    }
}
