<?php

declare(strict_types=1);

namespace App\Concerns;

use App\Livewire\Actions\ToggleRepost as ToggleRepostAction;
use App\Livewire\Actions\ToggleTrackLike as ToggleTrackLikeAction;
use App\Models\Like;
use App\Models\Repost;
use App\Models\Track;
use App\Support\ActingPersona;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;

/**
 * Shared like / repost machinery for any Livewire
 * component that renders the
 * `<x-track-card-soundcloud>` card.
 *
 * The SoundCloud-style card binds to
 * `$this->likedTrackIds` and
 * `$this->repostedTrackIds` for its
 * filled / outlined state, and
 * dispatches `wire:click="toggleLike(...)"`
 * / `wire:click="toggleRepost(...)"`
 * for its buttons. Both of those
 * bindings expect the host component
 * to expose the same contract.
 *
 * Six components need this contract:
 *  - `Stream\Index`         (anonymous + authed)
 *  - `Library\Tracks`       (authed, own tracks)
 *  - `Library\Likes`        (authed, liked tracks)
 *  - `Search\Index`         (anonymous + authed)
 *  - `Tags\Show`            (anonymous + authed)
 *  - `Playlists\Show`       (anonymous + authed)
 *
 * Before this trait existed, the
 * `Profiles\Show` component was the
 * only one that had these methods,
 * and every other page that wanted
 * to show a SoundCloud-style card
 * would have to copy them. This
 * trait centralises the contract
 * so a new page can `<use
 * InteractsWithTrackLikesAndReposts;`
 * and immediately get the same
 * behavior.
 *
 * After `toggleLike` /
 * `toggleRepost` run, the trait
 * ALSO unsets `$this->tracks` so
 * the parent component's paginator
 * re-queries and the `likes_count`
 * / `reposts_count` counter caches
 * picked up from the Like /
 * Repost model events show up on
 * the next render. The profiles
 * page uses a different paginator
 * name (`tabContent`), so it does
 * NOT use this trait -- it keeps
 * its own implementation and
 * unsets `tabContent` manually.
 */
trait InteractsWithTrackLikesAndReposts
{
    /**
     * IDs of tracks the current viewer has liked.
     * `null` for guests (so the like button renders
     * in its neutral state instead of pretending
     * the user hasn't liked anything). The list is
     * computed once per request and invalidated by
     * `toggleLike()`.
     *
     * @return list<int>|null
     */
    #[Computed]
    public function likedTrackIds(): ?array
    {
        $actingPersonaId = ActingPersona::id();
        if ($actingPersonaId === null) {
            return null;
        }

        return array_values(Like::query()
            ->where('persona_id', $actingPersonaId)
            ->pluck('track_id')
            ->map(fn ($id): int => (int) $id)
            ->all());
    }

    /**
     * IDs of tracks the current viewer has reposted.
     * Mirrors `likedTrackIds` (same shape, same
     * invalidation pattern via `toggleRepost`).
     *
     * @return list<int>|null
     */
    #[Computed]
    public function repostedTrackIds(): ?array
    {
        $actingPersonaId = ActingPersona::id();
        if ($actingPersonaId === null) {
            return null;
        }

        return array_values(Repost::query()
            ->where('persona_id', $actingPersonaId)
            ->pluck('track_id')
            ->map(fn ($id): int => (int) $id)
            ->all());
    }

    /**
     * Toggle the viewer's like on a track from the
     * SoundCloud-style track card. Guest viewers
     * are silently no-op'd (the card's like button
     * isn't rendered for guests because it's
     * inside the `@auth` block; the guard here is
     * defence in depth in case a hand-crafted
     * call bypasses the UI).
     */
    public function toggleLike(int $trackId): void
    {
        if (Auth::id() === null) {
            return;
        }

        $track = Track::withoutGlobalScope('processed')->withoutGlobalScope('persona_not_blocked')->find($trackId);
        if ($track === null) {
            return;
        }

        (new ToggleTrackLikeAction)->toggle($track);

        // Invalidate the cached list so the next
        // render sees the new state (the like
        // button's filled / outlined state, the
        // card's like count, etc.).
        unset($this->likedTrackIds);

        // Invalidate the parent's track paginator
        // so the `likes_count` counter cache
        // updated by the Like model's `created` /
        // `deleted` event shows up on the next
        // render. The paginator's underlying
        // collection holds a different Eloquent
        // instance than the track we just liked,
        // so it doesn't see the model's event
        // fire -- unsetting the computed forces a
        // re-query.
        unset($this->tracks);
    }

    /**
     * Toggle the viewer's repost on a track from
     * the SoundCloud-style track card. Self-reposts
     * are blocked at the action layer (and at the
     * button level via the `disabled` attribute
     * when the viewer is the track's owner); the
     * guard here is defence in depth in case a
     * hand-crafted call bypasses the disabled
     * state.
     */
    public function toggleRepost(int $trackId): void
    {
        $authId = Auth::id();
        if ($authId === null) {
            return;
        }

        $track = Track::withoutGlobalScope('processed')->withoutGlobalScope('persona_not_blocked')->find($trackId);
        if ($track === null) {
            return;
        }

        // A persona never reposts its own track.
        $acting = ActingPersona::current();

        if ($acting !== null && (int) $track->persona_id === (int) $acting->id) {
            return;
        }

        (new ToggleRepostAction)->toggle($track);

        // Invalidate the cached list so the next
        // render sees the new state.
        unset($this->repostedTrackIds);

        // Invalidate the parent's track paginator
        // (same reasoning as `toggleLike`).
        unset($this->tracks);
    }
}
