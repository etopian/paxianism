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
        // True while the global player's wavesurfer is
        // playing. Set on the wavesurfer `play` event,
        // cleared on `pause` / `finish`. Components that
        // need to render a "pause" state (the play button
        // on a SoundCloud track card, for example) read
        // this so they can swap the icon reactively.
        //
        // Lives in the same store as `trackId` /
        // `positionMs` so subscribers get one reactive
        // source of truth for the global player's state
        // and don't have to wire up a second bus.
        isPlaying: false,
        // Id of the track that is currently buffering
        // (the one the global player has selected and is
        // fetching + decoding, before playback has
        // actually started). Null means nothing is
        // loading. Every play button reads this so it
        // can show a spinner for exactly its own track
        // while the audio buffers, then swap to the
        // play / pause icon once the `play` event fires
        // (or back to play if the load ends without
        // playback).
        loadingTrackId: null,
        // The ids of the tracks in the user's queue ("now
        // playing" / "up next"). Published by the global
        // player whenever the queue changes, so a track
        // card can light its "Add to queue" button up when
        // the track is already queued -- the queue belongs
        // to the player, and the card is a different
        // component with a different Alpine scope.
        queuedIds: [],
    });

    // Document the seek / toggle contracts on the
    // `window` so other plugins (and human readers) can
    // find them. Listener registration happens in each
    // player factory because the listener body differs.
    window.__SC_PLAYER_BUS__ = {
        SEEK_EVENT: 'seek-track',
        // Fired by the SoundCloud track card's play
        // button when the user clicks "pause" on a card
        // whose track is the global player's current
        // track. The global player listens for it and
        // calls `togglePlay()`.
        TOGGLE_EVENT: 'player-toggle-play',
    };
}
