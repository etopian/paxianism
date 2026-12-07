<?php

declare(strict_types=1);

namespace App\Livewire\Actions;

use App\Models\Repost;
use App\Models\Track;
use App\Support\ActingPersona;
use App\Support\Throttle;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

/**
 * Toggle a repost for the ACTIVE PERSONA. Idempotent: calling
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

        $persona = ActingPersona::current();

        if ($persona === null) {
            return null;
        }

        // A persona cannot repost its own track.
        if ((int) $persona->id === (int) $track->persona_id) {
            return null;
        }

        // The rule lives in the policy (`TrackPolicy::repost`): the
        // track has to be visible to the visitor.
        if (! Gate::forUser(Auth::user())->allows('repost', $track)) {
            return null;
        }

        $existing = Repost::query()
            ->where('persona_id', $persona->id)
            ->where('track_id', $track->id)
            ->first();

        if ($existing !== null) {
            $existing->delete();

            return null;
        }

        return Repost::create([
            'persona_id' => $persona->id,
            'track_id' => $track->id,
            'created_at' => now(),
        ]);
    }
}
