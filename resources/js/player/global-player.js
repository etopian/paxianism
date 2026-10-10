// Alpine data factory for the persistent global player. Persists
// currentTrackId + position in localStorage so playback survives
// navigation. The WaveSurfer.js instance is created lazily once
// the user has actually selected a track.
//
// Backs onto a server-side queue: the "now playing" / "up next"
// list lives in `play_queue_items` (one row per user-track, ordered
// by position). The global player reads it on mount, syncs on
// every queue mutation, and auto-advances to the next queue item
// on `finish`. The queue is owned by the Livewire GlobalPlayer
// component — Alpine just mirrors the relevant subset locally so
// it can advance without a server roundtrip.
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
    Alpine.data('globalPlayer', (initial = {}) => ({
        storageKey: 'soundcloud.currentTrack',
        positionKey: 'soundcloud.position',

        // Tracks in the user's "now playing" queue, ordered by
        // position. Sourced from the Livewire GlobalPlayer's
        // `$wire.queue` (passed as initial state on first mount,
        // and kept in sync via `$wire.$entangle` on later
        // updates). Empty for guests.
        queue: initial.queue ?? [],
        currentIndex: -1,

        currentTrack: null,
        wavesurfer: null,
        isPlaying: false,
        position: 0,
        duration: 0,
        playCounted: false,

        init() {
            // Keep `queue` in sync with the server. The Livewire
            // GlobalPlayer component owns `$wire.queue`; we mirror
            // it locally so the global player can advance to the
            // next item without a server roundtrip when the current
            // track ends.
            this.$watch('$wire.queue', (value) => {
                this.queue = value ?? [];
                this._reconcileIndex();
            });

            // Keep the layout's bottom padding in sync with the
            // actual player height. The layouts use
            // `padding-bottom: calc(var(--player-height) + 1rem)`,
            // so the last row of content never gets clipped by the
            // bar. The bar's height is measured from
            // getBoundingClientRect (which includes its border +
            // padding, not its box-shadow), and a ResizeObserver
            // keeps the var fresh if the bar ever changes height
            // (e.g. responsive layout, future button additions).
            this.$watch('currentTrack', (value) => {
                if (value) {
                    this.$nextTick(() => this._syncPlayerHeight());
                } else {
                    document.body.style.setProperty('--player-height', '0px');
                    if (this._resizeObserver) {
                        this._resizeObserver.disconnect();
                        this._resizeObserver = null;
                    }
                }
            });
            // Handle the case where a track is already restored
            // from localStorage on first paint — $watch doesn't
            // fire for the initial value, so kick it manually.
            if (this.currentTrack) {
                this.$nextTick(() => this._syncPlayerHeight());
            }

            const stored = localStorage.getItem(this.storageKey);
            if (stored) {
                try {
                    const id = JSON.parse(stored);
                    this.$wire.trackSummary(id).then((summary) => {
                        if (summary) {
                            this.currentTrack = summary;
                            this._reconcileIndex();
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

            // When a track card dispatches `track-queued` (the
            // "Add to queue" button), append to the server queue
            // and let the `$watch` above pull the new state back.
            window.addEventListener('track-queued', (e) => {
                const id = e.detail && e.detail.id;
                if (! id) return;
                this.$wire.call('addToQueue', id);
            });
        },

        // User-initiated "play this track" entry point. Replaces
        // the server queue with just this track (so the user
        // hears only what they clicked) and starts playback.
        // Called from the Blade view's `@track-selected.window`
        // handler.
        async playTrack(track) {
            if (! track) return;
            // Fire-and-forget: the server-side queue update
            // doesn't gate playback, and the `$watch` will pull
            // the refreshed queue into `this.queue` for the
            // next/finish flow to use.
            this.$wire.call('replaceQueue', [track.id]);
            await this.load(track);
        },

        async load(track) {
            if (! track) return;
            this.currentTrack = track;
            localStorage.setItem(this.storageKey, JSON.stringify(track.id));
            localStorage.removeItem(this.positionKey);
            this.playCounted = false;
            this._reconcileIndex();
            this.$nextTick(() => this._setupWaveSurfer(true));
        },

        // Realign this.currentIndex with the current track. The
        // queue is the source of truth; if the current track is
        // not in the queue (e.g. it was removed), we leave
        // currentIndex at -1 and the next/prev buttons become
        // no-ops rather than wrap to a random track.
        _reconcileIndex() {
            if (! this.currentTrack) {
                this.currentIndex = -1;
                return;
            }
            const idx = this.queue.findIndex((t) => t.id === this.currentTrack.id);
            this.currentIndex = idx;
        },

        // Measure the rendered player bar and publish the height
        // as a CSS custom property on <body> so the layout's
        // `padding-bottom: calc(var(--player-height) + 1rem)`
        // always matches. Uses a ResizeObserver so the layout
        // adapts automatically if the bar ever changes height
        // (responsive breakpoints, future button additions, font
        // loading shifting the title row, etc.).
        //
        // Called from the $watch on currentTrack and from init()
        // when a track is restored from localStorage. When no
        // track is loaded the bar isn't in the DOM at all (it's
        // inside a <template x-if>), so we fall back to 0px and
        // the layout collapses to a normal 1 rem bottom padding.
        _syncPlayerHeight() {
            const el = document.querySelector('[data-test="global-player"]');
            if (! el) {
                document.body.style.setProperty('--player-height', '0px');
                return;
            }

            if (this._resizeObserver) {
                this._resizeObserver.disconnect();
            }

            const update = () => {
                const height = el.getBoundingClientRect().height;
                document.body.style.setProperty('--player-height', `${height}px`);
            };

            update();
            this._resizeObserver = new ResizeObserver(update);
            this._resizeObserver.observe(el);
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
                this.wavesurfer.on('finish', () => {
                    this.isPlaying = false;
                    // Auto-advance to the next item in the queue.
                    // If there's no next item (or the current
                    // track was removed from the queue), just
                    // stop. The server-side queue may have
                    // changed since the user last looked; we
                    // always re-read it before deciding.
                    this._advance();
                });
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

        // Move to the next item in the queue (or no-op if there
        // isn't one). Called from the `finish` event handler and
        // from the "next" button in the player bar.
        async _advance() {
            if (this.currentIndex < 0) return;
            // Refresh from the server in case items were added
            // or removed since mount.
            this.queue = (await this.$wire.call('refreshQueue')) ?? [];
            this._reconcileIndex();
            const next = this.queue[this.currentIndex + 1];
            if (! next) return;
            // Wrap into a track summary shape for `load()`.
            await this.load({
                id: next.id,
                slug: next.slug,
                title: next.title,
                artist: next.artist,
                duration_ms: next.duration_ms,
            });
        },

        async next() {
            if (this.currentIndex < 0) return;
            const item = this.queue[this.currentIndex + 1];
            if (! item) return;
            await this.load({
                id: item.id,
                slug: item.slug,
                title: item.title,
                artist: item.artist,
                duration_ms: item.duration_ms,
            });
        },

        async previous() {
            if (this.currentIndex <= 0) {
                // Restart the current track instead of going
                // back further — standard player UX.
                if (this.wavesurfer) {
                    this.wavesurfer.setTime(0);
                }
                return;
            }
            const item = this.queue[this.currentIndex - 1];
            if (! item) return;
            await this.load({
                id: item.id,
                slug: item.slug,
                title: item.title,
                artist: item.artist,
                duration_ms: item.duration_ms,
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

        formatTime(seconds) {
            if (! Number.isFinite(seconds)) return '0:00';
            const m = Math.floor(seconds / 60);
            const s = Math.floor(seconds % 60).toString().padStart(2, '0');
            return `${m}:${s}`;
        },

        // Open the queue panel via the Livewire component. The
        // panel itself lives in the GlobalPlayer's view; this is
        // just a thin wrapper so the bar's button can stay a
        // plain `@click` handler.
        openQueue() {
            this.$wire.call('openQueue');
        },
    }));
}
