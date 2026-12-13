<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\UserPermission;
use App\Models\Playlist;
use App\Models\User;

/**
 * Authorization for playlists and albums.
 *
 * A playlist (an album is a playlist with a flag) belongs to a
 * PERSONA, so the question is never "is this my playlist" but "may
 * I manage the persona that published it".
 *
 * The visibility rule mirrors the track rule: a public playlist is
 * visible to everybody, a private one only to the accounts that
 * manage the persona that published it.
 */
class PlaylistPolicy extends Policy
{
    /**
     * Whether the viewer may SEE the playlist.
     */
    public function view(?User $user, Playlist $playlist): bool
    {
        // A BLOCKED persona's playlists are hidden with the rest of
        // its public content -- the managers and a `moderate-content`
        // holder keep access.
        if (! $playlist->persona->visibleTo($user)) {
            return false;
        }

        if ($playlist->is_public) {
            return true;
        }

        return $user !== null && $playlist->persona->isManagedBy($user);
    }

    /**
     * Whether the account may edit the playlist (title, description,
     * banner, privacy, tracklist).
     */
    public function update(User $user, Playlist $playlist): bool
    {
        return $this->managesPersonaContent($user, $playlist->persona);
    }

    /**
     * Whether the account may delete the playlist.
     */
    public function delete(User $user, Playlist $playlist): bool
    {
        return $this->managesPersonaContent($user, $playlist->persona);
    }

    /**
     * Whether the account may add a track to the playlist.
     */
    public function addTrack(User $user, Playlist $playlist): bool
    {
        return $this->update($user, $playlist);
    }

    /**
     * Whether the account may remove a track from the playlist.
     */
    public function removeTrack(User $user, Playlist $playlist): bool
    {
        return $this->update($user, $playlist);
    }

    /**
     * Whether the account may re-order the tracklist.
     */
    public function reorder(User $user, Playlist $playlist): bool
    {
        return $this->update($user, $playlist);
    }

    /**
     * Whether the account may put the album in the curated "Hear
     * what's trending" row at the top of the front page.
     *
     * The ability mirrors `TrackPolicy::promote`: the same
     * `promote-tracks` permission curates the public face of the
     * platform, so an administrator who curates the front page
     * tracks curates the trending albums as well.
     */
    public function promote(User $user, Playlist $playlist): bool
    {
        return $this->promoteRefusal($user, $playlist) === null;
    }

    /**
     * Why the actor may not put the album in the trending row (null
     * when they may).
     */
    public function promoteRefusal(User $user, Playlist $playlist): ?string
    {
        if (! $this->permits($user, UserPermission::PromoteTracks)) {
            return __('You are not allowed to promote albums.');
        }

        // Only an ALBUM can be trending: the row is a row of
        // releases, and a playlist is a curation the owner keeps
        // editing.
        if (! $playlist->isAlbum()) {
            return __('Only an album can be trending.');
        }

        // Only a PUBLIC album can be trending: the row renders the
        // cover, the title and the artist, so a private album there
        // would leak exactly what its owner asked to keep private.
        if (! $playlist->is_public) {
            return __('Only a public album can be trending.');
        }

        return null;
    }

    /**
     * Whether the account may CURATE the trending row -- the
     * ordered list of the albums the front page shows.
     *
     * The ability is about the LIST, not about one album, so it
     * takes no album: it only asks for the `promote-tracks`
     * permission (the same one the flag itself needs).
     */
    public function reorderTrending(User $user): bool
    {
        return $this->permits($user, UserPermission::PromoteTracks);
    }
}
