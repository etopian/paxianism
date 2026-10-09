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
        // `peaksLoadFailed` becomes true when the pre-computed
        // peaks JSON can't be fetched. The wavesurfer still
        // works (it falls back to decoding the audio itself)
        // but the user might see a brief re-render of the
        // waveform. Exposed for completeness; not surfaced in UI.
        peaksLoadFailed: false,

        init() {
            if (! this.audioUrl) {
                // Audio file is missing on disk. Don't try to
                // create a WaveSurfer; the page already shows the
                // "audio unavailable" banner.
                return;
            }

            this._setupWaveSurfer();

            window.addEventListener('local-track-playing', () => {
                // A different track-page player is playing
                // (shouldn't happen on this page, but stay
                // defensive).
                if (this.wavesurfer && ! this.wavesurfer.paused) {
                    this.wavesurfer.pause();
                }
            });

            window.addEventListener('global-track-playing', (e) => {
                // The global player is starting playback. Pause
                // our local instance so the user doesn't hear
                // two streams at once.
                if (this.wavesurfer && ! this.wavesurfer.paused) {
                    this.wavesurfer.pause();
                }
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
                });

                this.wavesurfer.on('play',  () => { this.isPlaying = true;  this._announce(); });
                this.wavesurfer.on('pause', () => { this.isPlaying = false; });
                this.wavesurfer.on('finish', () => { this.isPlaying = false; });
                this.wavesurfer.on('timeupdate', (t) => { this.position = t; });

                // Best-effort: fetch the pre-computed peaks JSON
                // in the background and recreate the waveform
                // with the cached peaks. This avoids a brief
                // re-render flash on slow connections. If the
                // fetch fails or the file is missing, the
                // wavesurfer keeps the audio-derived waveform it
                // already has.
                this._maybeSwapToCachedPeaks();
            });
        },

        _maybeSwapToCachedPeaks() {
            if (! this.peaksUrl || ! this.wavesurfer) return;

            fetch(this.peaksUrl, { headers: { Accept: 'application/json' } })
                .then((r) => r.ok ? r.json() : null)
                .catch(() => null)
                .then((payload) => {
                    if (! this.wavesurfer) return;
                    if (! payload || ! Array.isArray(payload.peaks)) {
                        this.peaksLoadFailed = true;
                        return;
                    }
                    // WaveSurfer's `peaks` option is a
                    // constructor-only option. To swap to cached
                    // peaks we have to reload the audio. We pass
                    // the duration so it doesn't have to re-decode
                    // it for the metadata.
                    this.wavesurfer.load(this.audioUrl, [payload.peaks], this.duration);
                });
        },

        togglePlay() {
            if (! this.wavesurfer || ! this.isReady) return;
            this.wavesurfer.playPause();
        },

        // Broadcast that we just started. The global player
        // listens and pauses itself so the two don't overlap.
        _announce() {
            window.dispatchEvent(new CustomEvent('local-track-playing', {
                detail: { track: this.track },
            }));
        },

        formatTime(seconds) {
            if (! Number.isFinite(seconds)) return '0:00';
            const m = Math.floor(seconds / 60);
            const s = Math.floor(seconds % 60).toString().padStart(2, '0');
            return `${m}:${s}`;
        },
    }));
}
