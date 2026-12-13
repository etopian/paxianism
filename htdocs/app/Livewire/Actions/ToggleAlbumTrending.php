<?php

declare(strict_types=1);

namespace App\Livewire\Actions;

use App\Models\Playlist;
use App\Models\User;
use App\Policies\PlaylistPolicy;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * Put an album in the curated "Hear what's trending" row at the top
 * of the front page -- or take it off again.
 *
 * The row is curated by an administrator, exactly like the promoted
 * tracks of the front page (`ToggleTrackPromotion`).
 *
 * The guards (they live in `PlaylistPolicy::promoteRefusal`):
 *
 *  1. The actor needs the `promote-tracks` permission. The `admin`
 *     and `super_admin` roles hold it.
 *  2. Only an ALBUM can be trending -- a playlist is a curation the
 *     owner keeps editing, the row is a row of releases.
 *  3. Only a PUBLIC album can be trending. The row renders the
 *     cover, the title and the artist, so a private album there
 *     would leak exactly what its owner asked to keep private.
 *
 * The action is idempotent per call: it TOGGLES the flag.
 */
class ToggleAlbumTrending
{
    /**
     * Toggle the trending flag of the album.
     *
     * @return bool The new state of the flag.
     *
     * @throws AuthorizationException when the actor is not allowed to do this.
     */
    public function toggle(User $actor, Playlist $album): bool
    {
        // The rule lives in the policy (`PlaylistPolicy::promote`):
        // the `promote-tracks` permission, an album, and a public
        // one.
        $refusal = app(PlaylistPolicy::class)->promoteRefusal($actor, $album);

        if ($refusal !== null) {
            throw new AuthorizationException($refusal);
        }

        $promoting = ! $album->is_trending;

        $album->forceFill([
            'is_trending' => $promoting,
            // A trending album joins the END of the curated list
            // (the administrator reorders it with drag & drop on
            // the admin page); one that leaves the list leaves its
            // place with it.
            'trending_position' => $promoting
                ? (int) (Playlist::query()->where('is_trending', true)->max('trending_position') ?? 0) + 1
                : null,
        ])->save();

        return $album->is_trending;
    }
}
