<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\PersonaRole;
use App\Enums\UserPermission;
use App\Models\Track;
use App\Models\User;

/**
 * Authorization for Track actions.
 *
 * A track belongs to a PERSONA, so the question is never "is this
 * my track" but "may I manage the persona that published it, and
 * may I touch THIS track".
 *
 *  - owner / admin / editor manage everything the persona publishes;
 *  - a contributor only manages the tracks THEY uploaded
 *    (`tracks.uploaded_by` -- internal provenance, never shown);
 *  - an analyst and a moderator manage no content at all.
 */
class TrackPolicy
{
    /**
     * Only a manager of the publishing persona can delete a track.
     */
    public function delete(User $user, Track $track): bool
    {
        return $this->mayManageTrack($user, $track);
    }

    /**
     * Only a manager of the publishing persona can edit a track's
     * metadata (title, description, tags, visibility, cover image).
     */
    public function update(User $user, Track $track): bool
    {
        return $this->mayManageTrack($user, $track);
    }

    /**
     * Only a manager of the publishing persona can replace the audio
     * file of a track, and only when they hold the
     * `reupload-tracks` permission (the `artist` role holds it).
     *
     * The permission is checked EXPLICITLY -- `laratrust
     * .permissions_as_gates` is off on purpose, so the gates never
     * bypass a policy.
     */
    public function replaceAudio(User $user, Track $track): bool
    {
        return $this->mayManageTrack($user, $track)
            && $user->hasUserPermission(UserPermission::ReuploadTracks);
    }

    /**
     * Whether the account may manage this particular track.
     */
    private function mayManageTrack(User $user, Track $track): bool
    {
        $role = $track->persona->roleFor($user);

        if ($role === null) {
            return false;
        }

        if ($role->canManageOthersContent()) {
            return true;
        }

        // A contributor manages only their own contributions.
        return $role === PersonaRole::Contributor
            && $track->uploaded_by !== null
            && (int) $track->uploaded_by === (int) $user->id;
    }
}
