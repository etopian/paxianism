<?php

declare(strict_types=1);

namespace App\Livewire\Actions;

use App\Models\Track;
use App\Models\User;
use App\Policies\TrackPolicy;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * Promote a track to the front page of the LOGGED-OUT site -- or
 * take it off again.
 *
 * The front page a visitor sees before signing in shows ONLY the
 * promoted tracks (the signed-in feed keeps showing the latest
 * ones), so this flag is what an administrator uses to curate the
 * public face of the platform.
 *
 * The guards:
 *
 *  1. The actor needs the `promote-tracks` permission. The
 *     `admin` and `super_admin` roles hold it.
 *  2. Only a PUBLIC track can be promoted. The logged-out front
 *     page renders the track card (title, cover, uploader), so a
 *     private track there would leak exactly what its owner asked
 *     to keep private.
 *
 * The action is idempotent per call: it TOGGLES the flag.
 */
class ToggleTrackPromotion
{
    /**
     * Toggle the promotion of the track.
     *
     * @return bool The new state of the flag.
     *
     * @throws AuthorizationException when the actor is not allowed to do this.
     */
    public function toggle(User $actor, Track $track): bool
    {
        // The rule lives in the policy (`TrackPolicy::promote`): the
        // `promote-tracks` permission AND a public track (a private
        // track on the front page would leak what its owner kept
        // private).
        $refusal = app(TrackPolicy::class)->promoteRefusal($actor, $track);

        if ($refusal !== null) {
            throw new AuthorizationException($refusal);
        }

        $promoting = ! $track->is_promoted;

        $track->forceFill([
            'is_promoted' => $promoting,
            // A promoted track joins the END of the curated list
            // (the administrator reorders it with drag & drop on
            // the admin page); an un-promoted one leaves the list
            // and its place with it.
            'promoted_position' => $promoting
                ? (int) (Track::query()->where('is_promoted', true)->max('promoted_position') ?? 0) + 1
                : null,
        ])->save();

        return $track->is_promoted;
    }
}
