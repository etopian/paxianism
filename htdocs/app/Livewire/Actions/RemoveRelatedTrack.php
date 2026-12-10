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
 *
 * Within ONE artist's catalogue the relation goes both ways, so
 * detaching it detaches the mirror row as well (the two tracks of
 * the same persona never point at each other one way only).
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

        $removed = $host->relatedTracks()->detach($related->id) > 0;

        // The mirror row of a relation between two tracks of the
        // SAME persona goes with it.
        if ($removed && (int) $host->persona_id === (int) $related->persona_id) {
            $related->relatedTracks()->detach($host->id);
        }

        return $removed;
    }
}
