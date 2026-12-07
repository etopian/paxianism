<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\PlayQueueItem;
use App\Models\User;

/**
 * Authorization for the play queue.
 *
 * The queue is a private list: only its owner may see it, and only
 * the tracks that owner may see go into it (that question is asked
 * about the track, so it lives in `TrackPolicy::queue()`).
 */
class PlayQueueItemPolicy extends Policy
{
    /**
     * Whether the account may drop the row from its queue.
     */
    public function delete(User $actor, PlayQueueItem $item): bool
    {
        return (int) $item->user_id === (int) $actor->id;
    }

    /**
     * Whether the account may re-order the queue.
     */
    public function reorder(User $actor, PlayQueueItem $item): bool
    {
        return $this->delete($actor, $item);
    }
}
