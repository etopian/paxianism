<?php

declare(strict_types=1);

namespace App\Livewire\Actions;

use App\Models\Track;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;

/**
 * Detach a related track from the host track -- the same rule as
 * the attach: the actor must be able to MANAGE the host track (the
 * relation belongs to the artist).
 *
 * Idempotent: detaching a pair that does not exist is a no-op.
 */
class RemoveRelatedTrack
{
    /**
     * Detach the related track from the host track.
     *
     * @return bool True when the pair was removed.
     *
     * @throws AuthorizationException when the actor may not do this.
     */
    public function remove(?User $actor, Track $host, Track $related): bool
    {
        // A guest may not write anything.
        if ($actor === null) {
            throw new AuthorizationException(__('You must be signed in to relate a track.'));
        }

        // The rule lives in the policy (`TrackPolicy::update`): the
        // actor must manage the host track.
        Gate::forUser($actor)->authorize('update', $host);

        if ((int) $host->id === (int) $related->id) {
            return false;
        }

        return $host->relatedTracks()->detach($related->id) > 0;
    }
}
