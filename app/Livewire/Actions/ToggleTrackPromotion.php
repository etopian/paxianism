<?php

declare(strict_types=1);

namespace App\Livewire\Actions;

use App\Enums\UserPermission;
use App\Models\Track;
use App\Models\User;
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
        if (! $actor->hasUserPermission(UserPermission::PromoteTracks)) {
            throw new AuthorizationException(__('You are not allowed to promote tracks.'));
        }

        if (! $track->is_public) {
            throw new AuthorizationException(__('Only a public track can be promoted.'));
        }

        $track->forceFill(['is_promoted' => ! $track->is_promoted])->save();

        return $track->is_promoted;
    }
}
