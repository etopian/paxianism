// Alpine data factory for the small music
// card that appears in a community post
// (see resources/views/components/community-
// track-card.blade.php). The card has a
// play/pause button that needs to:
//   1. Start playback if the global player
//      is paused or playing a different
//      track.
//   2. Pause playback if this card's track
//      is the one currently playing.
//
// The previous implementation dispatched
// `track-selected` unconditionally on every
// click, which meant clicking the button
// while the track was already playing
// re-loaded the track from the start
// instead of pausing it. The user-visible
// symptom: "the play button works, but the
// pause button doesn't" -- because the
// click never reached the global player's
// togglePlay(), it just re-issued
// `track-selected` and the global player
// loaded + auto-played the same track
// again from position 0.
//
// This factory mirrors the smart
// `onPlayClick()` pattern from
// resources/js/player/card-waveform.js
// (used by the full SoundCloud track
// cards) but stripped down to the bits
// the community card actually needs:
// no waveform, no playhead, no
// IntersectionObserver. Just the
// isCurrentTrack / isPlaying watchers
// and the toggle-or-dispatch click
// handler.

export function registerCommunityTrackCard(Alpine) {
    Alpine.data('communityTrackCard', (config = {}) => ({
        trackId: config.trackId ?? null,

        // Reactive flags driven by the global
        // player position store. The store is
        // registered in resources/js/player/
        // player-store.js and updated by the
        // global player on every play/pause/
        // timeupdate event. When this card's
        // trackId matches the store's trackId,
        // `isCurrentTrack` is true; when the
        // store says `isPlaying`, that flag
        // follows.
        isCurrentTrack: false,
        isPlaying: false,
        // True while THIS card's track is the one the
        // global player is currently buffering. Read from
        // the shared store's `loadingTrackId`, so the play
        // button can show a spinner until playback
        // actually starts.
        isLoading: false,

        init() {
            if (Alpine.store && Alpine.store('playerPosition')) {
                Alpine.effect(() => {
                    const store = Alpine.store('playerPosition');
                    this.isCurrentTrack = store
                        ? store.trackId === this.trackId
                        : false;
                    this.isPlaying = store
                        ? !! store.isPlaying
                        : false;
                    this.isLoading = store
                        ? store.loadingTrackId === this.trackId
                        : false;
                });
            }
        },

        // Computed: only the play icon should
        // be shown when this card's track is
        // NOT the one currently playing in
        // the global player. When it IS the
        // current track AND the player is
        // actively playing, show the pause
        // icon. Mirrors `showPauseIcon` in
        // card-waveform.js so the visual
        // language is consistent across all
        // play buttons on the site.
        get showPauseIcon() {
            return this.isCurrentTrack && this.isPlaying && ! this.isLoading;
        },

        // Click handler. The two cases:
        //
        // 1) This card's track is already
        //    loaded in the global player.
        //    Don't re-load it (re-loading
        //    resets the position to 0 and
        //    re-fires the autoPlay path,
        //    which feels like "pause doesn't
        //    work" to the user). Instead,
        //    ask the global player to toggle
        //    its own play/pause state.
        //
        // 2) This card's track is NOT
        //    currently loaded (or the
        //    global player is empty). Tell
        //    the global player to load +
        //    play this track by dispatching
        //    the same `track-selected`
        //    window event the SoundCloud
        //    track cards use. The global
        //    player listens for it and
        //    replaces its queue + starts
        //    playback.
        onPlayClick(payload) {
            if (this.isCurrentTrack) {
                const player = this._getGlobalPlayer();
                if (player && typeof player.togglePlay === 'function') {
                    player.togglePlay();
                }
                return;
            }
            window.dispatchEvent(new CustomEvent('track-selected', {
                detail: payload,
            }));
        },

        // Resolve a direct reference to the
        // global player's Alpine instance.
        // The global player is mounted with
        // `data-test="global-player-root"` in
        // resources/views/livewire/player/
        // global-player.blade.php so we can
        // find it without coupling to Alpine
        // internals. Same pattern as
        // card-waveform.js.
        //
        // Caches the resolution after the
        // first successful lookup. The cache
        // is invalidated on lookup failure
        // so a temporary blank during a
        // Livewire morph doesn't permanently
        // poison it.
        _globalPlayerEl: null,

        _getGlobalPlayer() {
            const el = this._findGlobalPlayerEl();
            if (! el) {
                return null;
            }
            if (this._globalPlayerEl !== el) {
                this._globalPlayerEl = el;
            }
            if (window.Alpine && typeof window.Alpine.$data === 'function') {
                try {
                    return window.Alpine.$data(el);
                } catch (e) {
                    return null;
                }
            }
            return null;
        },

        _findGlobalPlayerEl() {
            if (this._globalPlayerEl
                && this._globalPlayerEl.isConnected) {
                return this._globalPlayerEl;
            }
            const found = document.querySelector(
                '[data-test="global-player-root"]',
            );
            if (! found) {
                this._globalPlayerEl = null;
                return null;
            }
            this._globalPlayerEl = found;
            return found;
        },
    }));
}
