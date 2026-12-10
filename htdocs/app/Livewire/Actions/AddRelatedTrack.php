<?php

declare(strict_types=1);

namespace App\Livewire\Actions;

use App\Models\Persona;
use App\Models\Track;
use App\Models\User;
use App\Notifications\TrackRelated;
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
 *
 * Two things happen on top of the relation itself:
 *
 *  - **Within one artist's catalogue the relation goes BOTH ways.**
 *    When the host and the related track belong to the SAME
 *    persona, each of them lists the other -- an artist who calls
 *    two of their own tracks related does not have to do it twice.
 *  - **The OTHER artist is told.** The artist of the related track
 *    learns that their track now sits in somebody else's "Related
 *    tracks" block (`App\Notifications\TrackRelated`). The account
 *    that made the relation is never told about its own action.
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

        $created = DB::transaction(function () use ($host, $related): bool {
            if ($host->relatedTracks()->where('tracks.id', $related->id)->exists()) {
                return false;
            }

            $nextPosition = (int) ($host->relatedTracks()->max('related_tracks.position') ?? 0) + 1;

            $host->relatedTracks()->attach($related->id, [
                'position' => $nextPosition,
            ]);

            // Within ONE artist's catalogue the relation goes both
            // ways: the two tracks belong to the same persona, so
            // each of them lists the other.
            if ($this->samePersona($host, $related)) {
                $mirrorPosition = (int) ($related->relatedTracks()->max('related_tracks.position') ?? 0) + 1;

                $related->relatedTracks()->attach($host->id, [
                    'position' => $mirrorPosition,
                ]);
            }

            return true;
        });

        if ($created) {
            $this->notifyRelatedArtist($host, $related);
        }

        return $created;
    }

    /**
     * Tell the artist of the related track that their track is now
     * in somebody else's "Related tracks" block.
     *
     * Nobody is told about their own action: the account that
     * manages the acting persona is skipped (`notifyManagers()`
     * does that), and a relation between two tracks of the SAME
     * persona is nobody's business but the artist's own.
     */
    private function notifyRelatedArtist(Track $host, Track $related): void
    {
        if ($this->samePersona($host, $related)) {
            return;
        }

        // The relations are read with `getRelationValue()`: a track
        // whose persona is gone (a deleted account, a fixture
        // without one) has nobody to notify.
        $actor = $host->getRelationValue('persona');
        $owner = $related->getRelationValue('persona');

        if (! $actor instanceof Persona || ! $owner instanceof Persona) {
            return;
        }

        $owner->notifyManagers(
            new TrackRelated($actor, $host, $related, $owner),
            $actor,
        );
    }

    /**
     * Whether the two tracks belong to the same persona (the same
     * public identity).
     */
    private function samePersona(Track $host, Track $related): bool
    {
        return (int) $host->persona_id === (int) $related->persona_id;
    }
}
