// Alpine data factory for the small read-only waveform that
// renders inside each SoundCloud-style track card
// (resources/views/components/track-card-soundcloud.blade.php).
//
// Distinct from `trackPagePlayer` (the inline player on the
// track page) for two reasons:
//
//   - A profile page may render a dozen cards; a dozen
//     audio-decoding WaveSurfer instances is wasteful. This
//     factory creates a peaks-only instance (`peaks: [...]`
//     + `duration`) that does NOT fetch the audio file. The
//     visual is identical, the bandwidth / CPU is a fraction.
//
//   - The card waveform is read-only (`interact: false`).
//     Clicking the waveform does not start playback; the play
//     button on the card does. The track page's full player
//     is interactive; this one is a glanceable preview.
//
// Laziness: each card's WaveSurfer is initialised the first
// time the card scrolls into the viewport. This keeps the
// initial page render cheap (no fetch fanout, no canvas
// creation) and only pays the cost for the cards the user
// actually sees. An IntersectionObserver on a wrapper element
// drives the init; once initialised, the WaveSurfer stays
// alive (no teardown) so the user can scroll back up without
// re-paying the cost.
//
// The factory is intentionally tiny -- no play state, no
// coordination with the global player, no event listeners.
// The play button on the card dispatches the same
// `track-selected` window event the small track-card uses,
// so the global player takes over on click and the card's
// waveform is purely visual.

export function registerCardWaveform(Alpine) {
    Alpine.data('cardWaveform', (config) => ({
        // Three pieces of state from the Blade template:
        // - trackId    used only for the data-test selector
        //              and for debugging logs.
        // - peaksUrl   absolute URL to the cached
        //              tracks/{id}.peaks.json file on the
        //              public disk. Null when the track
        //              hasn't been processed yet (the
        //              ProcessTrackAudio job failed or is
        //              still running); we render a thin
        //              placeholder strip in that case.
        // - duration   track length in seconds. Required
        //              by WaveSurfer when loading from
        //              pre-computed peaks (without it the
        //              x-axis can't scale to the track's
        //              full length).
        trackId: config.trackId,
        peaksUrl: config.peaksUrl,
        duration: config.duration ?? 0,
        wavesurfer: null,
        isReady: false,
        // Failed-state flag: set if the peaks fetch
        // rejected (404 because the file isn't on disk,
        // 500 because the storage disk is broken, etc).
        // The view uses it to render a thin "waveform
        // unavailable" hint instead of an empty
        // container.
        loadFailed: false,

        init() {
            if (! this.peaksUrl) {
                // Track hasn't been processed yet -- the
                // ProcessTrackAudio job either hasn't run
                // or failed. Nothing to render.
                this.loadFailed = true;
                return;
            }
            if (! window.WaveSurfer) {
                // WaveSurfer wasn't loaded (e.g. a unit
                // test that stubs resources/js/app.js).
                // Fail soft: the card still renders the
                // play button + metadata.
                return;
            }
            // Defer init until the card scrolls into
            // view. IntersectionObserver with a 100 px
            // rootMargin so the waveform starts loading
            // a hair before the card is on screen, which
            // is the difference between "ready when the
            // user lands" and "blank flash on first
            // paint".
            this.$nextTick(() => {
                const el = this.$refs.waveform;
                if (! el) {
                    return;
                }
                if (typeof IntersectionObserver === 'undefined') {
                    // Old browser / test env without
                    // IntersectionObserver. Init
                    // immediately.
                    this._setup();
                    return;
                }
                const observer = new IntersectionObserver(
                    (entries, obs) => {
                        for (const entry of entries) {
                            if (entry.isIntersecting) {
                                this._setup();
                                obs.disconnect();
                                break;
                            }
                        }
                    },
                    { rootMargin: '100px' },
                );
                observer.observe(el);
            });
        },

        _setup() {
            const el = this.$refs.waveform;
            if (! el) {
                return;
            }
            if (this.wavesurfer) {
                return;
            }

            fetch(this.peaksUrl, { headers: { Accept: 'application/json' } })
                .then((response) => {
                    if (! response.ok) {
                        throw new Error(`peaks fetch ${response.status}`);
                    }
                    return response.json();
                })
                .then((data) => {
                    // The peaks file is an OBJECT
                    // written by
                    // App\Jobs\ProcessTrackAudio
                    // with the shape
                    //   { duration_ms: int,
                    //     bucket_count: int,
                    //     peaks: number[] }
                    // The peaks ARRAY we want is
                    // the inner `peaks` field.
                    // Reading the whole response
                    // as the peaks array is the
                    // bug that hid the waveform
                    // for the first round of
                    // cards rendered on /u/hamza
                    // after the factory was
                    // shipped -- the file parsed
                    // as an object (not an
                    // array), so the
                    // `Array.isArray(peaks)`
                    // guard short-circuited and
                    // `loadFailed = true` was
                    // set, collapsing the
                    // waveform row to the
                    // placeholder strip.
                    //
                    // `data.peaks` is the array
                    // of 512 bucket amplitudes
                    // WaveSurfer needs.
                    const peaks = data && Array.isArray(data.peaks)
                        ? data.peaks
                        : null;
                    if (peaks === null || peaks.length === 0) {
                        this.loadFailed = true;
                        return;
                    }
                    // Prefer the file's own
                    // duration_ms over the
                    // config-passed duration
                    // when the file is well-
                    // formed: the config is
                    // rounded to whole seconds
                    // (the Blade template
                    // divides duration_ms by
                    // 1000), and the file has
                    // the full millisecond
                    // precision. WaveSurfer
                    // uses `duration` to scale
                    // the x-axis, so the file
                    // value gives a slightly
                    // more accurate render.
                    const duration = (typeof data.duration_ms === 'number' && data.duration_ms > 0)
                        ? data.duration_ms / 1000
                        : this.duration;
                    if (! window.WaveSurfer) {
                        return;
                    }
                    this.wavesurfer = window.WaveSurfer.create({
                        container: el,
                        // Wrap the peaks in an array
                        // because WaveSurfer expects
                        // one peaks array per channel;
                        // mono audio has a single
                        // channel.
                        peaks: [peaks],
                        duration: duration,
                        // Read-only: clicks don't
                        // seek or start playback.
                        // The play button on the
                        // card dispatches the
                        // `track-selected` event
                        // for the global player.
                        interact: false,
                        height: 40,
                        waveColor: '#a1a1aa',
                        progressColor: '#f43f5e',
                        // Match the track-page
                        // preview strip's
                        // proportions so the
                        // cards look consistent
                        // with the full player.
                        barWidth: 2,
                        barGap: 1,
                        barRadius: 1,
                        normalize: true,
                    });
                    this.wavesurfer.on('ready', () => {
                        this.isReady = true;
                    });
                    // WaveSurfer 7 emits a 'decode' event
                    // when the peaks finish rendering.
                    // We don't need to listen for it --
                    // the visual is up by the time
                    // 'ready' fires -- but a console
                    // error is helpful for debugging
                    // empty renders.
                    this.wavesurfer.on('error', () => {
                        this.loadFailed = true;
                    });
                })
                .catch(() => {
                    // Network blip, 404, malformed
                    // JSON -- all collapse to a
                    // graceful "no waveform" state.
                    this.loadFailed = true;
                });
        },
    }));
}
