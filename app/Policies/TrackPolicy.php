<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\UserPermission;
use App\Models\Track;
use App\Models\User;

/**
 * Authorization for Track actions. Phase 3 only needs `delete`; the rest
 * of the matrix is filled out as new actions land.
 */
class TrackPolicy
{
    /**
     * Only the owner can delete a track. Cascade-deletes on the migration
     * (likes, comments) handle the rest.
     */
    public function delete(User $user, Track $track): bool
    {
        return $user->id === $track->user_id;
    }

    /**
     * Only the owner can edit a track's metadata (title,
     * description, tags, visibility, cover image). Audio
     * replacement is not exposed via this action — that
     * would require re-processing and is a different flow.
     */
    public function update(User $user, Track $track): bool
    {
        return $user->id === $track->user_id;
    }

    /**
     * Only the owner can replace the audio file of a track, and
     * only when they hold the `reupload-tracks` permission (the
     * `artist` role holds it).
     *
     * The permission is checked EXPLICITLY -- `laratrust
     * .permissions_as_gates` is off on purpose, so the gates never
     * bypass a policy.
     */
    public function replaceAudio(User $user, Track $track): bool
    {
        return $user->id === $track->user_id
            && $user->hasUserPermission(UserPermission::ReuploadTracks);
    }
}
