// Alpine data factory for the persistent global player. Persists
// currentTrackId + position in localStorage so playback survives
// navigation. The WaveSurfer.js instance is created lazily once
// the user has actually selected a track.
//
// Exposed as `globalPlayer` to match the `x-data="globalPlayer()"`
// in resources/views/livewire/player/global-player.blade.php.
//
// Imported from resources/js/app.js so this registration happens
// before Alpine.start() — putting it in a Blade @push('head')
// block would not work because (a) the head partial doesn't
// render @stack('head') and (b) an inline script in the head can
// run after Alpine has already booted.

export function registerGlobalPlayer(Alpine) {
    Alpine.data('globalPlayer', () => ({
        storageKey: 'soundcloud.currentTrack',
        positionKey: 'soundcloud.position',

        currentTrack: null,
        wavesurfer: null,
        isPlaying: false,
        position: 0,
        duration: 0,
        playCounted: false,

        init() {
            const stored = localStorage.getItem(this.storageKey);
            if (stored) {
                try {
                    const id = JSON.parse(stored);
                    this.$wire.trackSummary(id).then((summary) => {
                        if (summary) {
                            this.currentTrack = summary;
                            this.$nextTick(() => this._setupWaveSurfer(false));
                        }
                    });
                } catch (e) {
                    localStorage.removeItem(this.storageKey);
                }
            }

            // Coordinate with the inline track-page player:
            // when the local player starts, pause the global
            // player so the two streams don't overlap.
            window.addEventListener('local-track-playing', () => {
                if (this.wavesurfer && ! this.wavesurfer.paused) {
                    this.wavesurfer.pause();
                }
            });
        },

        async load(track) {
            if (! track) return;
            this.currentTrack = track;
            localStorage.setItem(this.storageKey, JSON.stringify(track.id));
            localStorage.removeItem(this.positionKey);
            this.playCounted = false;
            this.$nextTick(() => this._setupWaveSurfer(true));
        },

        resume() {
            if (this.currentTrack && this.wavesurfer) {
                this.isPlaying = ! this.wavesurfer.paused;
                this.position = this.wavesurfer.getCurrentTime();
                this.duration = this.wavesurfer.getDuration();
            }
        },

        _setupWaveSurfer(autoPlay) {
            if (! window.WaveSurfer) return;
            if (this.wavesurfer) {
                this.wavesurfer.destroy();
                this.wavesurfer = null;
            }
            if (! this.currentTrack) return;

            const $wire = this.$wire;
            Promise.all([
                $wire.audioUrl(this.currentTrack.id),
                $wire.peaksUrl(this.currentTrack.id),
            ]).then(([audioUrl, peaksUrl]) => {
                if (! audioUrl) return;

                console.log('setup wavesurfer')

                if(!this.wavesurfer){
                    this.wavesurfer = window.WaveSurfer.create({
                        container: this.$refs.waveform,
                        url: audioUrl,
                        height: 40,
                        waveColor: '#a1a1aa',
                        progressColor: '#f43f5e',
                        cursorColor: '#18181b',
                        barWidth: 2,
                        barGap: 1,
                        barRadius: 1,
                        normalize: true,
                    });
                }


                this.wavesurfer.on('ready', () => {
                    this.duration = this.wavesurfer.getDuration();
                    const stored = parseFloat(localStorage.getItem(this.positionKey) || '0');
                    if (stored > 0 && stored < this.duration) {
                        this.wavesurfer.setTime(stored);
                    }
                    if (autoPlay) {
                        this.wavesurfer.play();
                    }
                });

                this.wavesurfer.on('play',  () => {
                    this.isPlaying = true;
                    // Tell the track-page player (if any) to
                    // pause so the user doesn't hear two streams
                    // at once.
                    window.dispatchEvent(new CustomEvent('global-track-playing', {
                        detail: { track: this.currentTrack },
                    }));
                });
                this.wavesurfer.on('pause', () => { this.isPlaying = false; });
                this.wavesurfer.on('finish', () => { this.isPlaying = false; });
                this.wavesurfer.on('timeupdate', (t) => {
                    this.position = t;
                    localStorage.setItem(this.positionKey, String(t));
                    if (! this.playCounted && t >= 30) {
                        this.playCounted = true;
                        this.$wire.call('recordPlay', this.currentTrack.id);
                    }
                });
            });
        },

        togglePlay() {
            if (this.wavesurfer) {
                this.wavesurfer.playPause();
            }
        },

        seekBy(seconds) {
            if (! this.wavesurfer) return;
            const dur = this.wavesurfer.getDuration();
            if (! Number.isFinite(dur) || dur <= 0) return;
            const current = this.wavesurfer.getCurrentTime();
            const next = Math.min(dur, Math.max(0, current + seconds));
            this.wavesurfer.setTime(next);
        },

        stop() {
            if (this.wavesurfer) {
                this.wavesurfer.destroy();
                this.wavesurfer = null;
            }
            this.currentTrack = null;
            this.isPlaying = false;
            this.position = 0;
            this.duration = 0;
            localStorage.removeItem(this.storageKey);
            localStorage.removeItem(this.positionKey);
        },

        formatTime(seconds) {
            if (! Number.isFinite(seconds)) return '0:00';
            const m = Math.floor(seconds / 60);
            const s = Math.floor(seconds % 60).toString().padStart(2, '0');
            return `${m}:${s}`;
        },
    }));
}
