<div
    x-data="globalPlayer()"
    x-init="init()"
    @track-selected.window="load($event.detail)"
    @track-resumed.window="resume()"
    class="pointer-events-none fixed inset-x-0 bottom-0 z-40 flex justify-center px-4 pb-4"
>
    <template x-if="currentTrack">
        <div
            class="pointer-events-auto w-full max-w-3xl rounded-xl border border-zinc-200 bg-white/95 shadow-lg backdrop-blur focus-within:ring-2 focus-within:ring-rose-500 dark:border-zinc-700 dark:bg-zinc-900/95"
            data-test="global-player"
            role="region"
            aria-label="Audio player"
            tabindex="0"
            @keydown.space.prevent="togglePlay"
            @keydown.k.prevent="togglePlay"
            @keydown.arrow-left.prevent="seekBy(-5)"
            @keydown.arrow-right.prevent="seekBy(5)"
        >
            <div class="flex items-center gap-4 p-3">
                <button
                    type="button"
                    @click="togglePlay"
                    class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-zinc-900 text-white transition hover:bg-zinc-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-rose-500 dark:bg-white dark:text-zinc-900 dark:hover:bg-zinc-200"
                    :aria-label="isPlaying ? 'Pause' : 'Play'"
                    :aria-pressed="isPlaying ? 'true' : 'false'"
                    data-test="global-player-toggle"
                >
                    <svg x-show="! isPlaying" class="h-4 w-4" viewBox="0 0 24 24" fill="currentColor">
                        <path d="M8 5v14l11-7z"/>
                    </svg>
                    <svg x-show="isPlaying" x-cloak class="h-4 w-4" viewBox="0 0 24 24" fill="currentColor">
                        <path d="M6 5h4v14H6zm8 0h4v14h-4z"/>
                    </svg>
                </button>

                <div class="min-w-0 flex-1">
                    <div class="flex items-baseline gap-2 truncate">
                        <span class="truncate text-sm font-medium" x-text="currentTrack.title"></span>
                        <span class="truncate text-xs text-zinc-500 dark:text-zinc-400" x-text="currentTrack.artist"></span>
                    </div>

                    <div
                        x-ref="waveform"
                        class="mt-1 h-10 w-full"
                        role="img"
                        :aria-label="`Audio waveform for ${currentTrack.title}`"
                        data-test="global-player-waveform"
                    ></div>
                </div>

                <div class="shrink-0 text-xs tabular-nums text-zinc-500 dark:text-zinc-400" aria-live="polite">
                    <span x-text="formatTime(position)"></span>
                    <span> / </span>
                    <span x-text="formatTime(duration)"></span>
                </div>

                <button
                    type="button"
                    @click="stop"
                    class="shrink-0 rounded-md p-2 text-zinc-500 hover:bg-zinc-100 hover:text-zinc-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-rose-500 dark:text-zinc-400 dark:hover:bg-zinc-800 dark:hover:text-zinc-100"
                    aria-label="Close player"
                >
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 6l12 12M18 6L6 18"/>
                    </svg>
                </button>
            </div>
        </div>
    </template>
</div>

@once
    @push('head')
        <script>
            // Alpine data for the persistent global player. Persists
            // currentTrackId + position in localStorage so playback
            // survives navigation. The WaveSurfer.js instance is created
            // lazily once the user has actually selected a track.
            document.addEventListener('alpine:init', () => {
                Alpine.data('globalPlayer', () => ({
                    storageKey: 'soundcloud.currentTrack',
                    positionKey: 'soundcloud.position',

                    currentTrack: null,
                    wavesurfer: null,
                    isPlaying: false,
                    position: 0,
                    duration: 0,
                    playCounted: false,
                    _saveHandler: null,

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
                        // Called on navigation back to a page that had a
                        // playing track; audio was kept in wavesurfer, but
                        // we re-bind the UI.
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
                            this.wavesurfer = WaveSurfer.create({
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

                            this.wavesurfer.on('play',  () => { this.isPlaying = true;  });
                            this.wavesurfer.on('pause', () => { this.isPlaying = false; });
                            this.wavesurfer.on('finish', () => { this.isPlaying = false; });
                            this.wavesurfer.on('timeupdate', (t) => {
                                this.position = t;
                                localStorage.setItem(this.positionKey, String(t));
                                // Once-only play-counting: fire the
                                // server action when the listener
                                // crosses 30 s for the first time in
                                // this session.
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
            });
        </script>
    @endpush
@endonce