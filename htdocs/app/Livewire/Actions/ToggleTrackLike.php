<?php

declare(strict_types=1);

namespace App\Livewire\Actions;

use App\Models\Like;
use App\Models\Track;
use App\Support\ActingPersona;
use App\Support\Throttle;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

/**
 * Toggle the ACTIVE PERSONA's like on a track. Idempotent: calling
 * it twice ends with no like (the same as the starting state).
 *
 * A like belongs to the persona the account is acting as, never to
 * the account: a band and its manager's solo project can like the
 * same track independently.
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

        $persona = ActingPersona::current();

        if ($persona === null) {
            return null;
        }

        // The rule lives in the policy (`TrackPolicy::like`): the
        // track has to be visible to the visitor.
        if (! Gate::forUser(Auth::user())->allows('like', $track)) {
            return null;
        }

        $existing = Like::query()
            ->where('persona_id', $persona->id)
            ->where('track_id', $track->id)
            ->first();

        if ($existing !== null) {
            $existing->delete();

            return null;
        }

        Like::create([
            'persona_id' => $persona->id,
            'track_id' => $track->id,
        ]);

        return null;
    }
}
