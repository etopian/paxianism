<?php

declare(strict_types=1);

namespace App\Livewire\Actions;

use App\Models\Repost;
use App\Models\Track;
use App\Support\Throttle;
use Illuminate\Support\Facades\Auth;

/**
 * Toggle a repost for the authenticated user. Idempotent: calling
 * twice is a no-op. Self-reposts are silently rejected (the
 * `Repost::creating` model hook throws for the same case, but the
 * action checks first to avoid a 500 on a known-invalid input).
 */
class ToggleRepost
{
    public function toggle(Track $track): ?Repost
    {
        $userId = Auth::id();

        // Rate limit: 60 toggles a minute per user.
        Throttle::hit('reposts:'.$userId, 60, 60);

        if ($userId === null) {
            return null;
        }

        if ($userId === $track->user_id) {
            return null;
        }

        $existing = Repost::query()
            ->where('user_id', $userId)
            ->where('track_id', $track->id)
            ->first();

        if ($existing !== null) {
            $existing->delete();

            return null;
        }

        return Repost::create([
            'user_id' => $userId,
            'track_id' => $track->id,
            'created_at' => now(),
        ]);
    }
}
