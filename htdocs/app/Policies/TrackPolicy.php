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
 *
 * There is deliberately NO blanket super-admin bypass here: a
 * platform administrator is not a member of the persona, and the
 * persona's content is not the platform's.
 */
class TrackPolicy extends Policy
{
    /**
     * Whether the account may open the library surfaces (its own
     * tracks, its likes and the tracks it is still processing).
     *
     * The library shows the account's OWN content, so every
     * signed-in account may open it.
     */
    public function viewAny(User $actor): bool
    {
        return true;
    }

    /**
     * Whether the viewer may SEE (and play) the track.
     */
    public function view(?User $user, Track $track): bool
    {
        return $track->isVisibleTo($user);
    }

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
     .permissions_as_gates` is off on purpose, so the gates never
     * bypass a policy.
     */
    public function replaceAudio(User $user, Track $track): bool
    {
        return $this->mayManageTrack($user, $track)
            && $user->hasUserPermission(UserPermission::ReuploadTracks);
    }

    /**
     * Whether the account may put the track on the front page the
     * visitors see before they sign in.
     */
    public function promote(User $user, Track $track): bool
    {
        return $this->promoteRefusal($user, $track) === null;
    }

    /**
     * Why the actor may not put the track on the front page (null
     * when they may).
     */
    public function promoteRefusal(User $user, Track $track): ?string
    {
        if (! $this->permits($user, UserPermission::PromoteTracks)) {
            return __('You are not allowed to promote tracks.');
        }

        // Only a PUBLIC track can be promoted: the front page
        // renders the card (title, cover, uploader), so a private
        // track there would leak exactly what its owner asked to
        // keep private.
        if (! $track->is_public) {
            return __('Only a public track can be promoted.');
        }

        return null;
    }

    /**
     * Whether the account may CURATE the front page -- the ordered
     * list of the promoted tracks the visitors see before they sign
     * in.
     *
     * The ability is about the list, not about one track, so it
     * takes no track: it only asks for the `promote-tracks`
     * permission (the same one the promote button needs).
     */
    public function reorderPromoted(User $user): bool
    {
        return $this->permits($user, UserPermission::PromoteTracks);
    }

    /**
     * Whether the account may read the audience analytics of the
     * track (who listened, from where).
     */
    public function viewStats(User $user, Track $track): bool
    {
        return $this->mayManageTrack($user, $track);
    }

    /**
     * Whether the account may listen to the track's PRIVATE broadcast
     * channel -- the one `TrackProcessed` fires on when the
     * background job has read the audio, so the artist's open track
     * page can pull in the waveform without a reload. The same
     * managers who see the "still processing" banner (and the
     * audience stats) hear the event.
     */
    public function broadcast(User $user, Track $track): bool
    {
        return $this->mayManageTrack($user, $track);
    }

    /**
     * Whether the account may comment on the track.
     */
    public function comment(?User $user, Track $track): bool
    {
        return $track->isVisibleTo($user) && $track->commentable;
    }

    /**
     * Whether the account may re-run the audio processing (the
     * waveform was not built).
     */
    public function retryProcessing(User $user, Track $track): bool
    {
        return $this->mayManageTrack($user, $track);
    }

    /**
     * Whether the ACTIVE PERSONA may like the track.
     *
     * The like belongs to the persona, not to the account, but the
     * ability is asked about the TRACK -- that is the record the
     * visitor can see, and the gate resolves the policy by the
     * model it is given.
     */
    public function like(?User $user, Track $track): bool
    {
        return $track->isVisibleTo($user);
    }

    /**
     * Whether the ACTIVE PERSONA may repost the track.
     */
    public function repost(?User $user, Track $track): bool
    {
        return $track->isVisibleTo($user);
    }

    /**
     * Whether the account may queue the track.
     */
    public function queue(?User $user, Track $track): bool
    {
        return $track->isVisibleTo($user);
    }

    /**
     * Whether the visit may be counted as a listen of the track.
     */
    public function listen(?User $user, Track $track): bool
    {
        return $track->isVisibleTo($user);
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
