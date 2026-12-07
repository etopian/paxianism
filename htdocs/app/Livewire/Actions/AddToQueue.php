<?php

declare(strict_types=1);

namespace App\Livewire\Actions;

use App\Models\PlayQueueItem;
use App\Models\Track;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Append a track to the user's "now playing" / "up next" queue.
 *
 * Idempotent: if the track is already in the queue, do nothing
 * (no duplicates; the unique (user_id, track_id) constraint
 * guarantees the result either way). Idempotency is what makes
 * the "add to queue" button safe to spam-click and also what
 * lets us call this from the play-handler without first
 * checking membership.
 *
 * Position is appended at the end so the user's existing
 * "currently playing / up next" order is preserved.
 */
class AddToQueue
{
    public function execute(int $userId, Track $track): void
    {
        // The rule lives in the policy (`TrackPolicy::queue`): only a
        // track the account may hear goes into the queue (the panel
        // renders its title and cover).
        $actor = User::query()->find($userId);

        if ($actor === null || ! Gate::forUser($actor)->allows('queue', $track)) {
            return;
        }

        DB::transaction(function () use ($userId, $track): void {
            // Skip if the track is already queued.
            $exists = PlayQueueItem::query()
                ->where('user_id', $userId)
                ->where('track_id', $track->id)
                ->exists();

            if ($exists) {
                return;
            }

            $maxPosition = (int) (PlayQueueItem::query()
                ->where('user_id', $userId)
                ->max('position') ?? 0);

            PlayQueueItem::query()->create([
                'user_id' => $userId,
                'track_id' => $track->id,
                'position' => $maxPosition + 1,
            ]);
        });
    }
}
