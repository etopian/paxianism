<?php

declare(strict_types=1);

namespace App\Livewire\Actions;

use App\Models\Track;
use App\Models\User;
use App\Support\Throttle;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Attach a track to another one as a RELATED TRACK -- the
 * "Related tracks" block of the host track's sidebar.
 *
 * The pair is chosen from the track card's drop-down ("Add as
 * related track"): the card's track becomes the RELATED track of
 * one of the ACTIVE PERSONA's own tracks (the HOST).
 *
 * The guards:
 *
 *  1. The actor must be able to MANAGE the host track -- the rule
 *     lives in the policy (`TrackPolicy::update`: a manager of the
 *     publishing persona, or the contributor who uploaded it). The
 *     relation belongs to the artist, so nobody else may write it.
 *  2. The RELATED track must be VISIBLE to the actor. A private
 *     track of somebody else would leak its title and its cover
 *     through the host's sidebar, so it is refused.
 *  3. A track is never related to itself.
 *  4. The same pair twice is a no-op (the block would show the
 *     track twice).
 */
class AddRelatedTrack
{
    /**
     * Attach the related track to the host track.
     *
     * @return bool True when the pair was created, false when it
     *              already existed (or the track was related to
     *              itself).
     *
     * @throws AuthorizationException when the actor may not do this.
     */
    public function add(?User $actor, Track $host, Track $related): bool
    {
        // A guest may not write anything. The action is safe to
        // call with one (it refuses instead of blowing up).
        if ($actor === null) {
            throw new AuthorizationException(__('You must be signed in to relate a track.'));
        }

        // Rate limit: 60 relations a minute per account.
        Throttle::hit('related-tracks:'.(int) $actor->id, 60, 60);

        // The rule lives in the policy (`TrackPolicy::update`): the
        // actor must manage the host track.
        Gate::forUser($actor)->authorize('update', $host);

        // The related track has to be visible to the actor -- the
        // sidebar block renders its title and its cover.
        if (! $related->isVisibleTo($actor)) {
            throw new AuthorizationException(__('You are not allowed to relate that track.'));
        }

        // A track is never related to itself.
        if ((int) $host->id === (int) $related->id) {
            return false;
        }

        return DB::transaction(function () use ($host, $related): bool {
            if ($host->relatedTracks()->where('tracks.id', $related->id)->exists()) {
                return false;
            }

            $nextPosition = (int) ($host->relatedTracks()->max('related_tracks.position') ?? 0) + 1;

            $host->relatedTracks()->attach($related->id, [
                'position' => $nextPosition,
            ]);

            return true;
        });
    }
}
