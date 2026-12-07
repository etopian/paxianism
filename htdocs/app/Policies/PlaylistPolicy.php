<?php

declare(strict_types=1);

namespace App\Policies;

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
}
