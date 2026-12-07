<?php

declare(strict_types=1);

namespace App\Livewire\Actions;

use App\Models\Follow;
use App\Models\Persona;
use App\Support\ActingPersona;
use App\Support\Throttle;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

/**
 * Toggle the ACTIVE PERSONA's follow on another persona.
 *
 * Followers follow personas, never accounts: following a band must
 * not subscribe anybody to the other projects of the people who
 * manage it. Self-follow is rejected at the model layer
 * (`Follow::creating` throws LogicException); we also short-circuit
 * here so the action never even reaches the model.
 *
 * Counter-caches (`Persona.followers_count` / `Persona.following_count`)
 * are updated automatically by the Follow model's events.
 */
class ToggleFollow
{
    public function toggle(Persona $persona): ?RedirectResponse
    {
        $userId = Auth::id();

        if ($userId === null) {
            return null;
        }

        $follower = ActingPersona::current();

        if ($follower === null || (int) $follower->id === (int) $persona->id) {
            return null;
        }

        // Rate limit: 60 toggles a minute per user.
        Throttle::hit('follows:'.$userId, 60, 60);

        $existing = Follow::query()
            ->where('follower_persona_id', $follower->id)
            ->where('followed_persona_id', $persona->id)
            ->first();

        if ($existing !== null) {
            $existing->delete();

            return null;
        }

        // A BLOCKED persona cannot gain new followers: its profile
        // page 404s for the public, so the follow button is not
        // even reachable for a stranger -- this guard is for the
        // hand-crafted call. UN-following stays possible (an old
        // follower can always leave).
        //
        // The rule lives in the policy (`PersonaPolicy::follow`).
        if (! Gate::forUser(Auth::user())->allows('follow', $persona)) {
            return null;
        }

        Follow::create([
            'follower_persona_id' => $follower->id,
            'followed_persona_id' => $persona->id,
        ]);

        return null;
    }
}
