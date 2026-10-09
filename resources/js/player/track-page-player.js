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
        audioUrl: null,
        peaksUrl: initial.peaksUrl,
        duration: initial.duration,
        wavesurfer: null,
        isPlaying: false,
        position: 0,
        isReady: false,

        init() {
            // Ask the server for the audio URL (it can be 404 if
            // the file is missing — handled gracefully).
            this.$wire.audioUrl(this.track.id).then((url) => {
                if (! url) return;
                this.audioUrl = url;
                this.$nextTick(() => this._setupWaveSurfer());
            });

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
            if (! window.WaveSurfer || ! this.$refs.waveform) return;
            if (this.wavesurfer) {
                this.wavesurfer.destroy();
                this.wavesurfer = null;
            }
            if (! this.audioUrl) return;

            const peaksPromise = this.peaksUrl
                ? fetch(this.peaksUrl, { headers: { Accept: 'application/json' } })
                    .then((r) => r.ok ? r.json() : null)
                    .catch(() => null)
                : Promise.resolve(null);

            peaksPromise.then((payload) => {
                if (! this.$refs.waveform) return; // user navigated away

                const peaks = payload && Array.isArray(payload.peaks) ? [payload.peaks] : undefined;

                this.wavesurfer = window.WaveSurfer.create({
                    container: this.$refs.waveform,
                    url: this.audioUrl,
                    peaks,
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
            });
        },

        togglePlay() {
            if (! this.wavesurfer) return;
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
