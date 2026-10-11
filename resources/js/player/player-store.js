// Shared Alpine store + window event bus for player-position
// coordination across the global player and the inline track-page
// player.
//
// The track page needs to:
//   - know what position (if any) the user is currently listening at,
//     so the comment composer can capture "Comment at 2:42" timestamps
//     when the user hits Post;
//   - let a click on a comment-row timestamp pill seek whichever
//     player is currently active to that position.
//
// We could solve the "current position" half with one Player and the
// "seek" half with another, but the cleanest contract is: there is
// exactly one "active" player per page. Both players volunteer their
// position into `$store.playerPosition` on every `timeupdate`, and
// listen for a `seek-track` window event that names the target
// track id. The player whose current track matches the event target
// (or, for the inline track-page player which is always pinned to
// its single track, the inline player when its `track.id` matches)
// is the one that actually seeks.
//
// The store is intentionally tiny: { trackId, positionMs }. Both
// fields are writable from Alpine factories via direct property
// assignment (`Alpine.store('playerPosition').trackId = id`) —
// Alpine wraps those assignments to trigger reactivity, so
// components reading via `$store.playerPosition.positionMs` re-render
// automatically as playback advances.
//
// Seek coordination is via a window CustomEvent (`seek-track`) so
// Alpine listeners elsewhere on the page (the comment-row timestamp
// pill) don't have to reach into either player's internals.
//
// Registered from resources/js/app.js during `alpine:init`, so the
// store exists before the player factories and the show page
// instantiate.

export function registerPlayerStore(Alpine) {
    Alpine.store('playerPosition', {
        // Id of the track the *currently dominant* player is showing.
        // Null means no player has reported a position yet.
        trackId: null,
        // Position in milliseconds.
        positionMs: 0,
    });

    // Document the seek contract on the `window` so other plugins
    // (and human readers) can find it. Listener registration happens
    // in each player factory because the listener body differs (the
    // global player checks `currentTrack.id`; the inline player
    // always matches its pinned track id).
    window.__SC_PLAYER_BUS__ = {
        SEEK_EVENT: 'seek-track',
    };
}
