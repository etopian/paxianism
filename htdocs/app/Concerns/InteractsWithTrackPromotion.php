<?php

declare(strict_types=1);

namespace App\Concerns;

use App\Livewire\Actions\ToggleTrackPromotion;
use App\Models\Track;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;

/**
 * Shared "promote a track" machinery for any Livewire component
 * that renders the `<x-track-card-soundcloud>` card.
 *
 * The card's promote button binds to `wire:click="togglePromote(...)"`,
 * so the host component has to expose that method -- exactly like
 * the like / repost buttons bind to `toggleLike()` /
 * `toggleRepost()` (see `InteractsWithTrackLikesAndReposts`).
 *
 * The components that render the card:
 *  - `Stream\Index`         (anonymous + authed)
 *  - `Library\Tracks`       (authed, own tracks)
 *  - `Library\Likes`        (authed, liked tracks)
 *  - `Search\Index`         (anonymous + authed)
 *  - `Tags\Show`            (anonymous + authed)
 *  - `Playlists\Show`       (anonymous + authed)
 *  - `Communities\Show`     (anonymous + authed)
 *  - `Profiles\Show`        (its own like / repost implementation)
 *
 * The BUTTON is only rendered for the viewers who hold the
 * `promote-tracks` permission; the action re-checks it on the
 * server, because a hidden button is not an authorization check.
 */
trait InteractsWithTrackPromotion
{
    /**
     * Promote (or un-promote) a track from the track card.
     *
     * Guests and viewers without the permission are silently
     * no-op'd -- the button is not rendered for them, and a
     * hand-crafted call must not do anything either.
     */
    public function togglePromote(int $trackId): void
    {
        $actor = Auth::user();

        if ($actor === null) {
            return;
        }

        $track = Track::withoutGlobalScope('processed')->withoutGlobalScope('persona_not_blocked')->find($trackId);

        if ($track === null) {
            return;
        }

        try {
            (new ToggleTrackPromotion)->toggle($actor, $track);
        } catch (AuthorizationException) {
            return;
        }

        // Invalidate the cached track lists so the next render shows
        // the new state (the card's promote label and the promoted
        // badge). The paginator holds a different Eloquent instance
        // than the track we just promoted, so it doesn't see the
        // model's change -- unsetting the computed forces a re-query.
        unset($this->tracks);

        // The profiles page paginates under a different name.
        unset($this->tabContent);
    }
}
