// Alpine data factory for the inline "track page" player that
// lives above the comments. Pairs with the persistent global
// player at the bottom of the page:
//
//   - Each player has its own WaveSurfer instance and its own
//     play/pause controls. The user can start either one
//     independently.
//   - They're mutually exclusive: starting one pauses the
//     other. Coordination is via window CustomEvents:
//       `local-track-playing` — fires from the track-page player
//         when the user starts local playback. The global player
//         listens and pauses its own instance.
//       `global-track-playing` — fires from the global player
//         when the user starts global playback. The track-page
//         player listens and pauses its own instance.
//   - Either one can be "off" (paused/stopped) without affecting
//     the other; toggling is local state, not shared.

export function registerTrackPagePlayer(Alpine) {
    Alpine.data('trackPagePlayer', (initial) => ({
        track: initial.track,
        // URLs are computed server-side at render time and
        // passed in as initial state. We do NOT call
        // $wire.audioUrl(...) because on the track page $wire is
        // Tracks\\Show, not GlobalPlayer — Tracks\\Show has no
        // audioUrl method and Livewire throws
        // MethodNotFoundException when init runs. The GlobalPlayer
        // component is a separate Livewire root; we don't depend
        // on it from here.
        audioUrl: initial.audioUrl ?? null,
        peaksUrl: initial.peaksUrl ?? null,
        duration: initial.duration,
        wavesurfer: null,
        isPlaying: false,
        position: 0,
        // Unique ID for this player instance. Used to ignore
        // coordination events that we dispatched ourselves
        // (e.g. when this player starts, the play handler
        // fires `local-track-playing` and our own listener
        // would otherwise see it and pause us right back
        // down — the bug that broke the track-page player
        // on Oct 9 2026).
        playerId: Math.random().toString(36).slice(2, 10),
        // `isReady` is false until the WaveSurfer instance has
        // finished loading the audio and decoding the waveform.
        // Before that, the Play button is disabled and shows
        // a "Loading…" label — otherwise the user would click
        // an unresponsive button, which is the bug we hit on
        // /track/test (the wavesurfer is created asynchronously
        // after the peaks fetch resolves; clicks during that
        // window were silently dropped by `if (! this.wavesurfer)
        // return;`).
        isReady: false,
        // `peaksLoadFailed` is no longer set — the inline
        // track-page player now uses WaveSurfer's audio-derived
        // peaks at creation time and never swaps to the cached
        // peaks JSON. Swapping was a footgun: WaveSurfer 7's
        // `load()` is the only way to set pre-computed peaks,
        // and calling it on an already-loaded instance resets
        // position to 0 and re-fires `ready`, which interrupts
        // any in-progress playback. The global player still
        // uses the cached peaks because it constructs a fresh
        // WaveSurfer on each track load, so there's nothing
        // to interrupt. Field retained for backwards compat
        // with the Alpine data contract.
        peaksLoadFailed: false,

        init() {
            if (! this.audioUrl) {
                // Audio file is missing on disk. Don't try to
                // create a WaveSurfer; the page already shows the
                // "audio unavailable" banner.
                return;
            }

            this._setupWaveSurfer();

            window.addEventListener('local-track-playing', (e) => {
                // A *different* track-page player is playing.
                // Ignore events from ourselves — the play
                // handler below dispatches `local-track-playing`
                // for cross-player coordination, and without
                // this guard we'd pause ourselves in the same
                // event-loop tick. The playerId is included
                // in the event detail precisely so this is
                // cheap to check.
                if (e && e.detail && e.detail.playerId === this.playerId) {
                    return;
                }
                if (this.wavesurfer && ! this.wavesurfer.paused) {
                    this.wavesurfer.pause();
                }
            });

            window.addEventListener('global-track-playing', (e) => {
                // The global player is starting playback. Pause
                // our local instance so the user doesn't hear
                // two streams at once. We never dispatch this
                // event ourselves, so no self-pause guard is
                // needed here.
                if (this.wavesurfer && ! this.wavesurfer.paused) {
                    this.wavesurfer.pause();
                }
                // The global player just took over; the inline
                // player is no longer the source of truth. Clear
                // the store so the comment composer doesn't
                // attribute timestamps to this player.
                if (window.Alpine && window.Alpine.store) {
                    const store = window.Alpine.store('playerPosition');
                    if (store) {
                        store.trackId = null;
                        store.positionMs = 0;
                    }
                }
            });

            // Seek coordination: a comment-row timestamp pill on
            // the track page dispatches `seek-track { trackId,
            // positionMs }` asking whichever player is playing
            // that track to seek. We're the inline track-page
            // player and pinned to a single track, so we always
            // match against `this.track.id`. If the request is
            // for a different track (e.g. a stale event when the
            // user navigated between track pages) we ignore it.
            window.addEventListener('seek-track', (e) => {
                if (! e || ! e.detail) return;
                const { trackId, positionMs } = e.detail;
                if (trackId !== this.track.id) return;
                if (typeof positionMs !== 'number' || positionMs < 0) return;
                this._seekToMs(positionMs);
            });
        },

        _setupWaveSurfer() {
            if (! window.WaveSurfer) return;

            // $refs may not be available yet on the very first
            // tick of Alpine init; defer the container check to
            // the next tick. We register the event listeners
            // *after* the wavesurfer is created, so the missing
            // refs at this point aren't a problem.
            this.$nextTick(() => {
                if (! this.$refs.waveform) return;
                if (this.wavesurfer) {
                    this.wavesurfer.destroy();
                    this.wavesurfer = null;
                }
                if (! this.audioUrl) return;

                this.wavesurfer = window.WaveSurfer.create({
                    container: this.$refs.waveform,
                    url: this.audioUrl,
                    duration: this.duration,
                    // No pre-computed peaks: WaveSurfer
                    // decodes them from the audio. We tried
                    // swapping in the cached peaks.json
                    // after creation, but WaveSurfer 7's
                    // load() resets position to 0 and
                    // re-fires 'ready', which interrupted
                    // playback. The cached peaks JSON is
                    // still passed in (peaksUrl) and is
                    // used by the global player.
                    height: 64,
                    waveColor: '#a1a1aa',
                    progressColor: '#f43f5e',
                    cursorColor: '#18181b',
                    cursorWidth: 1,
                    barWidth: 2,
                    barGap: 1,
                    barRadius: 1,
                    normalize: true,
                });

                this.wavesurfer.on('ready', () => {
                    this.duration = this.wavesurfer.getDuration();
                    this.isReady = true;
                    // TEMP debug logging — remove once we confirm play works
                    // eslint-disable-next-line no-console
                    console.log('[trackPagePlayer] wavesurfer ready', {
                        duration: this.duration,
                        hasMediaElement: !! this.wavesurfer.getMediaElement(),
                        src: this.wavesurfer.getMediaElement()?.src,
                        readyState: this.wavesurfer.getMediaElement()?.readyState,
                    });
                });

                this.wavesurfer.on('play',  () => {
                    this.isPlaying = true;
                    // TEMP debug logging
                    // eslint-disable-next-line no-console
                    console.log('[trackPagePlayer] play event');
                    this._announce();
                });
                this.wavesurfer.on('pause', () => {
                    this.isPlaying = false;
                    // TEMP debug logging
                    // eslint-disable-next-line no-console
                    console.log('[trackPagePlayer] pause event');
                    // We paused (or were paused by the global player
                    // via 'global-track-playing'); clear the store so
                    // the comment composer doesn't show "Comment at
                    // X:XX" against a track that isn't actively
                    // playing here.
                    if (window.Alpine && window.Alpine.store) {
                        const store = window.Alpine.store('playerPosition');
                        if (store) {
                            store.trackId = null;
                            store.positionMs = 0;
                        }
                    }
                });
                this.wavesurfer.on('finish', () => {
                    this.isPlaying = false;
                    // TEMP debug logging
                    // eslint-disable-next-line no-console
                    console.log('[trackPagePlayer] finish event');
                    // Same store-clear as pause(): we no longer have a
                    // valid current position.
                    if (window.Alpine && window.Alpine.store) {
                        const store = window.Alpine.store('playerPosition');
                        if (store) {
                            store.trackId = null;
                            store.positionMs = 0;
                        }
                    }
                });
                this.wavesurfer.on('timeupdate', (t) => {
                    this.position = t;
                    // Publish position into the shared Alpine store so
                    // the comment composer can capture it on Post.
                    // Only do this when the inline player is the
                    // currently dominant one (i.e. global isn't
                    // playing a different track). The store gets
                    // overwritten whenever *any* player reports a
                    // position, so it's effectively last-writer-wins
                    // — which is fine because both players pause the
                    // other when they start (see `local-track-playing`
                    // / `global-track-playing` coordination). Storing
                    // in milliseconds to match the `comments.timestamp_ms`
                    // column.
                    if (window.Alpine && window.Alpine.store) {
                        const store = window.Alpine.store('playerPosition');
                        if (store) {
                            store.trackId = this.track.id;
                            store.positionMs = Math.round(t * 1000);
                        }
                    }
                });

                this.wavesurfer.on('error', (err) => {
                    // TEMP debug logging — surface decoder/load failures
                    // eslint-disable-next-line no-console
                    console.error('[trackPagePlayer] wavesurfer error', err);
                });

                this.wavesurfer.on('decode', () => {
                    // TEMP debug logging
                    // eslint-disable-next-line no-console
                    console.log('[trackPagePlayer] wavesurfer decode event');
                });

                this.wavesurfer.on('loading', (pct) => {
                    // TEMP debug logging
                    // eslint-disable-next-line no-console
                    console.log('[trackPagePlayer] wavesurfer loading', pct);
                });
            });
        },

        togglePlay() {
            // TEMP debug logging — remove once we confirm play works
            // eslint-disable-next-line no-console
            console.log('[trackPagePlayer] togglePlay', {
                hasWavesurfer: !! this.wavesurfer,
                isReady: this.isReady,
                isPlaying: this.isPlaying,
                audioUrl: this.audioUrl,
            });
            if (! this.wavesurfer || ! this.isReady) return;
            const result = this.wavesurfer.playPause();
            // playPause returns a Promise — surface rejections
            if (result && typeof result.catch === 'function') {
                result.catch((err) => {
                    // eslint-disable-next-line no-console
                    console.error('[trackPagePlayer] playPause rejected', err);
                });
            }
        },

        // Broadcast that we just started. The global player
        // listens and pauses itself so the two don't overlap.
        // The playerId lets the listener ignore events from
        // itself (see init()'s local-track-playing handler).
        _announce() {
            window.dispatchEvent(new CustomEvent('local-track-playing', {
                detail: { track: this.track, playerId: this.playerId },
            }));
        },

        formatTime(seconds) {
            if (! Number.isFinite(seconds)) return '0:00';
            const m = Math.floor(seconds / 60);
            const s = Math.floor(seconds % 60).toString().padStart(2, '0');
            return `${m}:${s}`;
        },

        // Seek to an absolute position (ms). Public so the
        // `seek-track` window listener can drive it. Mirrors the
        // global player's `_seekToMs` so the contract is identical
        // for both players; clamping stays local to each so we
        // don't need a shared helper for two-line functions.
        _seekToMs(positionMs) {
            if (! this.wavesurfer || ! this.isReady) return;
            const dur = this.wavesurfer.getDuration();
            if (! Number.isFinite(dur) || dur <= 0) return;
            const target = Math.max(0, Math.min(dur, positionMs / 1000));
            this.wavesurfer.setTime(target);
            if (this.wavesurfer.paused) {
                this.wavesurfer.play();
            }
        },
    }));
}
