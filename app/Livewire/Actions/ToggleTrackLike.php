<?php

declare(strict_types=1);

namespace App\Livewire\Actions;

use App\Models\Like;
use App\Models\Track;
use App\Support\Throttle;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;

/**
 * Toggle the authenticated user's like on a track. Idempotent: calling
 * it twice ends with no like (the same as the starting state).
 *
 * Counter-cache (`Track.likes_count`) is updated automatically by the
 * Like model's `created` / `deleted` events — see `App\Models\Like`.
 */
class ToggleTrackLike
{
    public function toggle(Track $track): ?RedirectResponse
    {
        $userId = Auth::id();

        // Rate limit: 60 toggles a minute per user.
        Throttle::hit('likes:'.$userId, 60, 60);

        if ($userId === null) {
            return null;
        }

        $existing = Like::query()
            ->where('user_id', $userId)
            ->where('track_id', $track->id)
            ->first();

        if ($existing !== null) {
            $existing->delete();

            return null;
        }

        Like::create([
            'user_id' => $userId,
            'track_id' => $track->id,
        ]);

        return null;
    }
}
