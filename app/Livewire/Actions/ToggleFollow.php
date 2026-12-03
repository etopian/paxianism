<?php

declare(strict_types=1);

namespace App\Livewire\Actions;

use App\Models\Follow;
use App\Models\User;
use App\Support\Throttle;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;

/**
 * Toggle the authenticated user's follow on another user. Self-follow is
 * rejected at the model layer (`Follow::creating` throws LogicException);
 * we also short-circuit here so the action never even reaches the model.
 *
 * Counter-caches (`User.followers_count` / `User.following_count`) are
 * updated automatically by the Follow model's events.
 */
class ToggleFollow
{
    public function toggle(User $user): ?RedirectResponse
    {
        $followerId = Auth::id();

        if ($followerId === null || $followerId === $user->id) {
            return null;
        }

        // Rate limit: 60 toggles a minute per user.
        Throttle::hit('follows:'.$followerId, 60, 60);

        $existing = Follow::query()
            ->where('follower_id', $followerId)
            ->where('followed_id', $user->id)
            ->first();

        if ($existing !== null) {
            $existing->delete();

            return null;
        }

        Follow::create([
            'follower_id' => $followerId,
            'followed_id' => $user->id,
        ]);

        return null;
    }
}
