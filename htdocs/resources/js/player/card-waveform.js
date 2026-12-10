// Alpine data factory for the small read-only waveform that
// renders inside each SoundCloud-style track card
// (resources/views/components/track-card-soundcloud.blade.php)
// AND the track page's hero waveform.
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
//   - The card waveform is read-only at the WaveSurfer level
//     (`interact: false`). Click-to-seek is handled at the
//     wrapper level -- the factory translates the click x
//     coordinate into a `seek-track` window event for the
//     global player. The local WaveSurfer does not play
//     audio, so an internal seek would do nothing useful.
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
// Reactive "now playing" sync: the factory reads the shared
// `Alpine.store('playerPosition')` store to know whether
// its track is the one the global player is currently
// showing. When it is, the play button on the card swaps
// from the play icon to the pause icon -- matching the
// behaviour on the global player bar -- AND the local
// WaveSurfer's playhead is moved to the global player's
// current position so the rose-coloured `progressColor`
// highlights the bars before the playhead (the "now
// playing" progress effect). The store is the single source
// of truth, so navigating between a track page and a
// profile page (where the global player bar stays mounted
// via @persist('player')) doesn't desync the card icon or
// playhead from the actual playing state.
//
// Optional `coverColors`: the track page's hero waveform
// passes the server-extracted dominant / light / dark
// colors (sourced from `$track->cover_*_color` columns
// populated at upload / update time by
// `Track::extractAndSaveCoverColors()`) so the factory
// can re-tint the waveform's `waveColor` / `progressColor`
// to match the cover. The card grid doesn't pass this
// (the bars are too small to read the tint at 40 px
// tall, and the same colors are already in the hero
// gradient for the track page). When `coverColors` is
// omitted (or null), the waveform uses the default zinc
// / rose colors. See `_applyExtractedColors` for the
// setOptions() race handling.
//
// The HERO gradient (`coverTintStyle`) has the opposite
// fallback: when `coverColors` is omitted (a track with no
// cover picture), it applies the DEFAULT brand gradient --
// violet into rose, the logo's palette (light stops in dark
// mode, deep stops in light mode) -- so a cover-less track
// never shows a bare hero. The cover placeholder in the
// view carries the same gradient as a static Tailwind
// class.

// Milliseconds a card's play button ignores clicks after it
// dispatches a play. A flappy double-click would fire
// `track-selected` twice and tear the global player's
// wavesurfer down mid-load (the second load destroys the
// instance the first one is still waiting on). The lock is
// PER CARD: another card stays clickable, so switching tracks
// is never blocked -- only re-clicking the card that just
// started playing is.
const CARD_PLAY_DEBOUNCE_MS = 2000;

export function registerCardWaveform(Alpine) {
    Alpine.data('cardWaveform', (config) => ({
        // Three pieces of state from the Blade template:
        // - trackId    used for the data-test selector,
        //              debugging logs, and to compare
        //              against the global player's
        //              current track id.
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
        // - coverColors  OPTIONAL. Object with FOUR
        //              hex strings (`{ color_one_light,
        //              color_one_dark, color_two_light,
        //              color_two_dark }`) extracted
        //              server-side from the track's
        //              cover image at upload time
        //              (see
        //              `App\Support\CoverColorExtractor`).
        //              The two BASE colors (the most
        //              prominent and second most
        //              prominent pixel clusters in
        //              the image) are real. The four
        //              stored hex strings are a
        //              LIGHT derivative of each
        //              (mixed 60% toward white) and
        //              a DARK derivative of each
        //              (darkened 20% toward black).
        //              The user asked: "now switch
        //              to 4 colors. 2 light colors
        //              for the dark mode. 2 dark
        //              versions of colors for light
        //              mode. also add a dark and
        //              light mode." So we store all
        //              four and let the consumers
        //              pick the right pair at
        //              render time:
        //
        //                - The hero gradient reads
        //                  BOTH pairs and picks via
        //                  `$flux.dark` (the light
        //                  pair when the page is
        //                  in dark mode, the dark
        //                  pair when the page is
        //                  in light mode). The
        //                  gradient must have
        //                  enough contrast against
        //                  the page background in
        //                  BOTH modes -- a light
        //                  tint on a white
        //                  background is invisible.
        //
        //                - The WaveSurfer bars use
        //                  only `color_one` (the
        //                  second image color is
        //                  reserved for the gradient;
        //                  using it on the bars
        //                  brought back the "double
        //                  wave" the user
        //                  reported).
        //                  The bar color also
        //                  switches with the mode:
        //                  `color_one_light` in
        //                  dark mode, `color_one_dark`
        //                  in light mode. Detected
        //                  once at WaveSurfer init
        //                  via
        //                  `document.documentElement
        //                  .classList.contains('dark')`
        //                  (matching the class
        //                  Flux toggles).
        //
        //              The bar color is picked
        //              ONCE when the bars are
        //              first created; a mid-play
        //              appearance toggle updates
        //              the gradient (which is
        //              reactive via `$flux.dark`)
        //              but NOT the bars. This is
        //              intentional -- the bars are
        //              re-tinted only when the
        //              track changes, not when
        //              the user toggles dark mode.
        //              Null on the card grid (the
        //              bars are too small at 40
        //              px to read the tint); the
        //              track-page hero passes them
        //              so the hero waveform
        //              "shades" to match the
        //              cover. See
        //              `_applyExtractedColors` for
        //              the race handling.
        trackId: config.trackId,
        peaksUrl: config.peaksUrl,
        duration: config.duration ?? 0,
        // OPTIONAL. When truthy, the WaveSurfer
        // instance renders a 1 px cursor at the
        // current playhead position (the vertical
        // "now playing" line). The track-page hero
        // passes `true`; the card grid doesn't
        // (the cursor would be visual noise on a
        // 40 px-tall mini-waveform where the
        // progressColor bars already convey the
        // playhead).
        showCursor: config.showCursor ?? false,
        // OPTIONAL. Whether the PLAYED part of the
        // waveform wears a second colour.
        //
        // The card asks for it (`twoTone: true`): the
        // played bars take the site's ROSE accent
        // -- the same accent the default (cover-less)
        // waveform uses for its progress -- so the
        // listener can SEE the progress as the track
        // plays. The track page's hero leaves it off:
        // there the bars keep ONE uniform colour (two
        // different bar colours caused a "double
        // wave" on upload), and the 1 px playhead
        // cursor conveys the position.
        twoTone: config.twoTone ?? false,
        // OPTIONAL. WaveSurfer `height` in CSS px.
        // Defaults to 40 (the card grid's compact
        // mini-waveform). The track-page hero
        // passes a larger value so the bars read
        // as a hero on a desktop browser.
        //
        // This is only the FALLBACK: `_setup()`
        // MEASURES the container's real height and
        // prefers it, because the wrapper's height
        // comes from rem utilities and the app's
        // root font size is 14px (so `sm:h-32` is
        // 112px, not 128px). A hard-coded height
        // made the bars spill out of the wrapper's
        // box.
        waveformHeight: config.waveformHeight ?? 40,
        // The server-extracted cover colors,
        // exposed as reactive Alpine state so the
        // Blade view can bind them to the hero's
        // background gradient AND `_applyExtractedColors`
        // can re-tint the WaveSurfer's
        // `waveColor` / `progressColor`. NULL
        // when the track has no cover image (or
        // extraction failed at upload time); the
        // view's `:style` binding checks for null
        // and falls back to the default white /
        // zinc background in that case.
        //
        // Shape: `{ color_one_light, color_one_dark,
        //           color_two_light, color_two_dark }`
        // (all `'#rrggbb'`). The two BASE colors
        // (most prominent + second most prominent
        // pixel clusters from the image) are
        // stored as their light + dark derivatives
        // so the gradient can pick the right pair
        // for the current mode. The hero gradient
        // reads BOTH pairs via `$flux.dark` (light
        // pair in dark mode, dark pair in light
        // mode). The WaveSurfer bars use a SINGLE
        // color from the pair appropriate to the
        // current mode (`color_one_light` in dark
        // mode, `color_one_dark` in light mode) --
        // one color on the bars because the SECOND
        // image color caused a "double wave" on the
        // initial render.
        // The 1 px playhead cursor
        // (`showCursor: true` on the hero) conveys
        // the play position.
        //
        // The PLAYED part of the bars is a second
        // color on the surfaces that ask for it
        // (`twoTone: true` -- the track card): the
        // site's rose accent, the same color the
        // default (cover-less) waveform uses for its
        // progress, so the listener can see the
        // progress as the track plays. The hero
        // leaves the option off: its bars stay one
        // uniform color and the cursor conveys the
        // position.
        //
        // Previously these were extracted
        // client-side via the `colorthief` npm
        // package; they now come from the four
        // `$track->cover_color_*_*` DB columns
        // (set by `Track::extractAndSaveCoverColors()`
        // at upload / update time). See the
        // factory header comment for the
        // migration rationale.
        // The cover colors.
        //
        // They arrive as a JSON STRING (`coverColorsJson`), because
        // the expression language of the CSP-safe Alpine build has
        // no `JSON` global -- a `JSON.parse(...)` call in an
        // attribute would fail ("Undefined variable: JSON") and
        // the whole scope would fail with it (no waveform at all).
        // The string is decoded here, in plain JavaScript.
        coverColors: config.coverColors ?? parseJson(config.coverColorsJson),
        // The actual WaveSurfer instance. NULL while
        // the create() promise is in flight; set on
        // resolve. Read by the position-sync logic in
        // the Alpine.effect callback to know when it's
        // safe to call setTime.
        wavesurfer: null,
        isReady: false,
        // The track's play count as the server holds it. It starts
        // at the rendered value and follows the global player:
        // the player tells the page when it counted a play
        // (`track-play-counted`), so the number moves without a
        // reload.
        playCount: config.playCount ?? null,
        // Failed-state flag: set if the peaks fetch
        // rejected (404 because the file isn't on disk,
        // 500 because the storage disk is broken, etc)
        // OR if the container was detached from the DOM
        // before WaveSurfer could mount into it. The
        // view uses it to render a thin "waveform
        // unavailable" hint instead of an empty
        // container.
        loadFailed: false,
        // True while this card's track is the one the
        // global player is currently showing. Set from
        // the shared Alpine store. Drives the play /
        // pause icon swap on the card's play button
        // AND the playhead sync described below.
        isCurrentTrack: false,
        // True while the global player is actively
        // playing. Independent of `isCurrentTrack` --
        // a card can be the current track but paused,
        // in which case the play icon (not the pause
        // icon) shows. Read from the same shared
        // store.
        isPlaying: false,
        // True while THIS card's track is the one the
        // global player is currently buffering (the
        // audio is being fetched + decoded, before
        // playback has actually started). Read from
        // the shared store's `loadingTrackId`. Drives
        // the spinner on the play button.
        isLoading: false,
        // Last position (ms) we synced to the local
        // WaveSurfer. Used to throttle the setTime
        // updates -- the global player's
        // `timeupdate` event fires ~10 times a second,
        // and we don't need to re-render the canvas
        // for sub-50ms deltas. The throttling lives in
        // the Alpine effect callback, not in
        // WaveSurfer itself, so the global player
        // still updates at full rate.
        _lastSyncedPositionMs: null,

        init() {
            // The global player counts a play when the listener
            // has listened for 30 s (or the track ends) and
            // announces the new number with a window event. The
            // card shows it right away -- a play counter that only
            // moves after a reload looks broken.
            this._onPlayCounted = (event) => {
                const detail = event && event.detail;
                if (! detail) return;
                if (Number(detail.id) !== Number(this.trackId)) return;
                if (typeof detail.count === 'number') {
                    this.playCount = detail.count;
                }
            };
            window.addEventListener('track-play-counted', this._onPlayCounted);

            // Subscribe to the shared playerPosition
            // store. The store exposes
            //   { trackId, positionMs, isPlaying }
            // and is written by the global player
            // (resources/js/player/global-player.js)
            // on every relevant transition. Using
            // Alpine.effect here means the card's
            // reactive flags update automatically as
            // the global player's state changes -- no
            // manual event wiring, no polling.
            //
            // The effect callback ALSO updates the
            // local WaveSurfer's playhead when this
            // card's track is the one currently
            // playing. The rose-coloured
            // `progressColor` on the bars before the
            // playhead is the "now playing" progress
            // effect -- a glanceable visual that
            // mirrors the global player bar's fill.
            //
            // Falls back to a one-shot read for
            // environments where the store isn't
            // registered (e.g. a future test that
            // stubs resources/js/app.js without the
            // store). The card still renders
            // correctly; the icon just doesn't swap
            // when the global player's state
            // changes.
            if (Alpine.store && Alpine.store('playerPosition')) {
                Alpine.effect(() => {
                    const store = Alpine.store('playerPosition');
                    this.isCurrentTrack = store ? store.trackId === this.trackId : false;
                    this.isPlaying = store ? !! store.isPlaying : false;
                    this.isLoading = store ? store.loadingTrackId === this.trackId : false;
                    // Sync the local playhead to
                    // the global player's
                    // position. `isReady` and
                    // `this.wavesurfer` are
                    // both reactive properties of
                    // this factory, so reading
                    // them inside the effect
                    // registers them as
                    // dependencies. When
                    // `isReady` flips from
                    // false to true (the
                    // wavesurfer 'ready' event
                    // fires), the effect
                    // re-runs and the first
                    // sync happens
                    // automatically.
                    if (this.isCurrentTrack
                        && this.isReady
                        && this.wavesurfer
                        && store
                        && store.positionMs > 0
                    ) {
                        this._syncPlayhead(store.positionMs);
                    }
                });
            }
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

        // Derived flag used by the Blade template's
        // icon swap. True only when this card's
        // track is the global player's current track
        // AND the global player is actively playing.
        // (A card can be the current track but paused,
        // in which case we show the play icon so the
        // user can resume.)
        //
        // Getters on Alpine data factories are
        // reactive -- they re-evaluate whenever their
        // dependencies (`isCurrentTrack` and
        // `isPlaying`) change. The Blade template
        // uses `x-show="showPauseIcon"` on the two
        // SVG icons; Alpine swaps them automatically
        // when the underlying store updates.
        get showPauseIcon() {
            return this.isCurrentTrack && this.isPlaying && ! this.isLoading;
        },

        // The cover tint: the gradient behind the
        // track page's hero.
        //
        // The four hex strings come from the
        // server (they are extracted from the
        // uploaded cover at upload time), so the
        // gradient is there on the FIRST paint --
        // no client-side color quantizer.
        //
        // The light pair is used in dark mode, the
        // dark pair in light mode. The mode is read
        // from `window.Flux` (the reactive object
        // Flux exposes) INSIDE a getter, so the
        // style follows the appearance toggle
        // without a round trip.
        //
        // NOTE: this flag means "the tint is derived
        // from a COVER". `coverTintStyle` below also
        // produces the DEFAULT brand gradient when
        // the track has no cover at all -- the flag
        // stays false there, so tests and debugging
        // can still tell the two apart.
        get hasCoverTint() {
            return hasCoverColorSet(this.coverColors);
        },

        get coverTintStyle() {
            const colors = this.coverColors;
            const isDarkMode = Boolean(window.Flux && window.Flux.dark);

            // The gradient is TWO colors -- the primary at the top
            // fading into the secondary at the bottom (the user
            // asked: "make the gradient only two colors" -- the old
            // three-stop ramp read the primary twice, top AND
            // bottom, so it looked like more than two colors). The
            // alpha fades 50% -> 25% so the tint reads at the top
            // and dissolves at the bottom (a transparent bottom
            // stop once made the page background show through and
            // the card read as "black at the bottom" -- 25% keeps
            // the color visible).
            //
            // CARD-ONLY OVERRIDE: the SoundCloud track card passes
            // `primaryOnly: true` and gets a PRIMARY-ONLY gradient
            // instead (the same hex fading 50% -> 25%) -- the user
            // asked: "change the card color to a gradient based on
            // only the primary color with a slight variation of
            // the primary color, ex: linear-gradient(180deg,
            // #a78bfa7f 0%, #a78bfa3f 100%) for the default
            // gradient". The page hero keeps the two-color pair.

            const hasColors = hasCoverColorSet(colors);

            const primary = hasColors
                ? (isDarkMode ? colors.color_one_light : colors.color_one_dark)
                : (isDarkMode ? '#a78bfa' : '#4c1d95');

            const secondary = hasColors
                ? (isDarkMode ? colors.color_two_light : colors.color_two_dark)
                : (isDarkMode ? '#fb7185' : '#881337');

            return 'background-image: linear-gradient(180deg, '
                + primary + '7f 0%, '
                + secondary + '40 100%)';
        },

        // Convenience getter for the shared
        // `playerPosition` store. Returns `null`
        // when the store isn't registered (e.g. a
        // future test that stubs resources/js/app.js
        // without the store) so callers can guard
        // with `if (store)` instead of try/catch.
        //
        // Reactive: any `x-text` bound to this getter
        // re-evaluates when the store changes.
        get store() {
            if (typeof window === 'undefined' || ! window.Alpine) {
                return null;
            }
            if (! window.Alpine.store || ! window.Alpine.store('playerPosition')) {
                return null;
            }
            return window.Alpine.store('playerPosition');
        },

        // Is this card's track already in the player's queue?
        //
        // The queue belongs to the global player (a different
        // Alpine scope than this card), so the player
        // publishes the queued track ids into the shared
        // store and the card reads them from there. The card
        // uses it to light its "Add to queue" button up when
        // the track is queued already.
        get isQueued() {
            const store = this.store;

            if (! store || ! Array.isArray(store.queuedIds)) {
                return false;
            }

            return store.queuedIds.includes(this.trackId);
        },

        // Format a position (in seconds) as m:ss.
        // Used by the track-page hero's time
        // display (`x-text="formatTime(store
        // ? store.positionMs / 1000 : 0)"`).
        // Returns "0:00" for non-finite / negative
        // inputs (defensive: a wavesurfer reading
        // can briefly be < 0 on mount).
        formatTime(seconds) {
            if (! Number.isFinite(seconds) || seconds < 0) {
                return '0:00';
            }
            const s = Math.floor(seconds);
            const mm = Math.floor(s / 60);
            const ss = s % 60;
            return mm + ':' + (ss < 10 ? '0' : '') + ss;
        },

        // Move the local WaveSurfer's playhead to
        // the given position (in milliseconds). The
        // rose-coloured `progressColor` is applied to
        // the bars before the playhead, so this is the
        // "now playing" progress effect.
        //
        // Throttled to 50 ms deltas: the global
        // player's `timeupdate` event fires ~10
        // times a second, and WaveSurfer's setTime
        // does a re-render of the canvas (cheap, but
        // not free). Skipping sub-50 ms updates
        // keeps the playhead smooth without paying
        // for redundant renders. The throttle is
        // per-card (each card has its own
        // `_lastSyncedPositionMs`).
        //
        // The local WaveSurfer is `interact: false`,
        // so setTime only updates the visual; the
        // audio playback happens in the global
        // player's wavesurfer instance.
        // Attach the 'ready' and 'error'
        // listeners to a WaveSurfer
        // instance. Extracted from
        // `_setup()` so both the
        // promise branch
        // (`wavesurfer.then(instance =>
        // ...)`) and the bare-instance
        // branch (the `else if` below
        // it, which is what actually
        // runs against WaveSurfer 8's
        // `create()` because it returns
        // the instance directly) go
        // through the SAME handler
        // attachment. Putting the
        // per-track playhead sync
        // inside the 'ready' handler
        // here is what makes the
        // "you've already started this
        // track" resume cue work on
        // every card on the page -- the
        // store only carries the
        // currently playing track's
        // position, so the per-track
        // cue has to come from
        // localStorage for every other
        // card.
        _attachWaveSurferHandlers(instance) {
            instance.on('ready', () => {
                this.isReady = true;
                // One-time per-track
                // sync: jump the
                // playhead to the
                // stored resume
                // position for THIS
                // specific track
                // (read directly
                // from localStorage
                // via
                // `_loadStoredPositionMs`).
                // The shared Alpine
                // store only carries
                // the currently
                // playing track's
                // position, so for
                // any other card on
                // the page we have
                // to read the
                // per-track key
                // ourselves. This
                // is what makes the
                // "you've already
                // started this
                // track" visual
                // cue (the rose-
                // coloured bars
                // before the
                // playhead) appear
                // on every card on
                // the page, not just
                // the one currently
                // playing -- the
                // user can see at a
                // glance which
                // tracks they've
                // already made
                // progress on and
                // where they left
                // off, even after a
                // page reload.
                const storedMs = this._loadStoredPositionMs();
                if (storedMs !== null) {
                    this._syncPlayhead(storedMs);
                }
                // Then, if this
                // card's track is
                // the one currently
                // playing, also
                // sync to the
                // store's position.
                // The store might be
                // more up-to-date
                // than localStorage
                // (e.g. the user
                // just clicked play
                // and the global
                // player has already
                // seeked to the
                // stored position
                // but localStorage
                // hasn't been
                // updated yet
                // because the
                // 'timeupdate' event
                // hasn't fired). The
                // Alpine.effect
                // above will keep
                // the playhead in
                // sync from here on
                // for the current
                // track, but this
                // prevents a flash
                // of the "not
                // started yet" state
                // when the user
                // navigates to a
                // profile with a
                // track already
                // playing.
                if (this.isCurrentTrack
                    && window.Alpine
                    && window.Alpine.store
                ) {
                    const store = window.Alpine.store('playerPosition');
                    if (store && store.positionMs > 0) {
                        this._syncPlayhead(store.positionMs);
                    }
                }
            });
            // WaveSurfer 7 emits
            // an 'error' event
            // when the peaks
            // engine fails to
            // render. We don't
            // need to listen
            // for it -- the
            // visual is up by
            // the time 'ready'
            // fires -- but a
            // console error is
            // helpful for
            // debugging empty
            // renders.
            instance.on('error', () => {
                this.loadFailed = true;
            });
        },

        _syncPlayhead(positionMs) {
            if (! this.wavesurfer) return;
            if (this._lastSyncedPositionMs !== null
                && Math.abs(positionMs - this._lastSyncedPositionMs) < 50
            ) {
                return;
            }
            this._lastSyncedPositionMs = positionMs;
            this.wavesurfer.setTime(positionMs / 1000);
        },

        // Read the per-track resume position
        // from localStorage. The shared
        // `Alpine.store('playerPosition')` only
        // carries the currently playing track's
        // position, so for any other card on the
        // page we have to read the per-track key
        // directly. Returns the position in
        // MILLISECONDS (so it can be passed
        // straight to `_syncPlayhead`), or null
        // if there is no stored position, the
        // stored value is invalid (NaN, negative,
        // or >= track duration), or the track
        // has no id.
        //
        // The key prefix MUST match the global
        // player's `positionKeyPrefix` (both are
        // `soundcloud.position.`) -- if one side
        // changes, both must change. We
        // deliberately hardcode the prefix here
        // rather than reaching into the global
        // player's Alpine data via
        // `_getGlobalPlayer()` because (a) the
        // card might be rendered before the
        // global player is mounted (a brief
        // window during layout transitions), and
        // (b) the prefix is conceptually a
        // constant shared between the two
        // factories, not a per-mount config.
        _loadStoredPositionMs() {
            if (! this.trackId) return null;
            const key = 'soundcloud.position.' + this.trackId;
            const value = parseFloat(localStorage.getItem(key) || '0');
            if (! Number.isFinite(value) || value <= 0) return null;
            // Guard against a stored position
            // that's past the end of the track
            // (would happen if the user trimmed
            // the audio after the position was
            // saved). WaveSurfer's setTime
            // happily seeks past the end and the
            // playhead lands at the right edge,
            // but for a peaks-only card the
            // effect is jarring (a fully-filled
            // progress bar with no time to play).
            if (! this.duration || value >= this.duration) return null;
            return Math.round(value * 1000);
        },

        // Click handler for the card's play button.
        // Two branches:
        //
        //   1. This card's track IS the global
        //      player's current track. Grab a
        //      DIRECT reference to the global
        //      player's Alpine instance via
        //      `Alpine.$data(rootEl)` and call its
        //      `togglePlay()` method. The wavesurfer
        //      play/pause event handlers will write
        //      the new state back to the shared
        //      store, which flips this card's
        //      `isPlaying` flag and swaps the icon
        //      back.
        //
        //      We deliberately do NOT dispatch a
        //      window CustomEvent here. The
        //      previous implementation dispatched
        //      `player-toggle-play`, which the
        //      global player listened for via
        //      `window.addEventListener` in
        //      `init()`. That worked in isolation
        //      but was fragile: if anything caused
        //      the global player's Alpine instance
        //      to be torn down and rebuilt (a
        //      Livewire re-render that changed an
        //      attribute the morph operation
        //      rewrote, a future refactor, a test
        //      stub, etc.), the old listener stayed
        //      in `window`'s handler list and a new
        //      one was added on top, so a single
        //      card click would call `togglePlay`
        //      twice -- pause, then immediately
        //      play. The user saw the track keep
        //      playing when they clicked pause and
        //      reported the button as broken. A
        //      direct method call on the live
        //      Alpine instance is unambiguous: one
        //      click, one `togglePlay`, no event
        //      listener bookkeeping.
        //
        //   2. This card's track is NOT the global
        //      player's current track (or there's
        //      no current track yet). Dispatch
        //      `track-selected` with the full
        //      track payload; the global player's
        //      `@track-selected.window` handler
        //      loads the track and starts
        //      playback. The payload comes from
        //      the Blade template (which has
        //      direct access to the Track model)
        //      so the global player can build the
        //      audio URL from the slug WITHOUT a
        //      Livewire roundtrip. This is the
        //      same path the small track-card
        //      uses, so the rest of the app
        //      stays in sync. We keep the
        //      window-event path for `track-
        //      selected` because (a) there's no
        //      way for the card to know which
        //      other Alpine instance should
        //      receive the new-track signal --
        //      the global player is always
        //      exactly one, and Alpine's
        //      `@track-selected.window` is the
        //      idiomatic way to fan out a
        //      window-level event to Alpine, and
        //      (b) the global player's
        //      `@track-selected.window` already
        //      works in production and is covered
        //      by tests.
        //
        // Never calls Livewire from this button --
        // a server roundtrip would re-render the
        // card and destroy the WaveSurfer instance
        // in the waveform below.
        // Debounce: until this timestamp this card's play button
        // ignores clicks (set when the card dispatches a play;
        // see the module constant). Per-instance -- other cards
        // are never locked.
        _playLockedUntil: 0,

        onPlayClick(payload) {
            // Debounce: ignore clicks for a couple of seconds
            // after this card started a play (see the module
            // constant) -- the flappy double-click is exactly the
            // race the lock exists to prevent.
            if (Date.now() < this._playLockedUntil) return;

            if (this.isCurrentTrack) {
                const player = this._getGlobalPlayer();
                if (player && typeof player.togglePlay === 'function') {
                    player.togglePlay();
                }
                return;
            }
            this._playLockedUntil = Date.now() + CARD_PLAY_DEBOUNCE_MS;
            window.dispatchEvent(new CustomEvent('track-selected', { detail: payload }));
        },

        // Resolve a direct reference to the global
        // player's Alpine instance. The global
        // player is mounted in the layout with
        // `data-test="global-player-root"` (see
        // resources/views/livewire/player/global-
        // player.blade.php) so we can find it
        // without coupling to Alpine internals --
        // any future refactor that renames the
        // `globalPlayer` factory only has to keep
        // the data-test attribute in sync, not
        // every caller of this method.
        //
        // Caches the resolution in `_globalPlayerEl`
        // / `_globalPlayerData` after the first
        // successful lookup. The cache is keyed on
        // the DOM node identity, not the data-test
        // string, so if Livewire replaces the
        // global player element (e.g. a future
        // refactor that mounts it inside a
        // `wire:replace`) the next call still
        // resolves the current node. We invalidate
        // the cache on lookup failure so a temporary
        // blank during a morph doesn't permanently
        // poison the cache.
        _globalPlayerEl: null,
        _globalPlayerData: null,
        _getGlobalPlayer() {
            // Fast path: cached and still in the DOM.
            if (this._globalPlayerEl
                && this._globalPlayerEl.isConnected
                && this._globalPlayerData
            ) {
                return this._globalPlayerData;
            }
            // Slow path: re-resolve from the DOM.
            if (! window.Alpine) return null;
            const root = document.querySelector('[data-test="global-player-root"]');
            if (! root) {
                this._globalPlayerEl = null;
                this._globalPlayerData = null;
                return null;
            }
            const data = window.Alpine.$data(root);
            if (! data) {
                this._globalPlayerEl = null;
                this._globalPlayerData = null;
                return null;
            }
            this._globalPlayerEl = root;
            this._globalPlayerData = data;
            return data;
        },

        // Click handler on the waveform wrapper. The
        // local WaveSurfer is `interact: false` (read-
        // only), so we compute the click position
        // ourselves and dispatch a `seek-track` window
        // event for the global player. The global
        // player already has a `seek-track` listener
        // (used by the comment-row timestamp pill on
        // the track page) and only acts if its
        // current track id matches -- so clicking
        // another card's waveform while the global
        // player is playing a different track is a
        // no-op (the seek goes to the global player,
        // which is already on a different track, so
        // the listener's id guard returns early).
        //
        // Coordinates:
        //   - `event.currentTarget` is the wrapper
        //     div we attached @click to.
        //   - The wrapper width is the full clickable
        //     area, so a click at x=0 maps to 0% and
        //     a click at x=width maps to 100%.
        //   - `this.duration` is in seconds; the
        //     seek-track event payload is in
        //     milliseconds to match the
        //     `playerPosition.positionMs` field and
        //     the comment-row timestamp contract.
        onWaveformClick(event) {
            if (! this.duration || this.duration <= 0) return;
            const rect = event.currentTarget.getBoundingClientRect();
            if (rect.width <= 0) return;
            const x = event.clientX - rect.left;
            const ratio = Math.max(0, Math.min(1, x / rect.width));
            const positionMs = Math.round(ratio * this.duration * 1000);
            window.dispatchEvent(new CustomEvent('seek-track', { detail: {
                trackId: this.trackId,
                positionMs: positionMs,
            }}));
        },

        // Alpine calls this when the card leaves the DOM. The
        // window listener has to go with it -- a card replaced by a
        // Livewire re-render would otherwise keep answering for a
        // track it no longer shows.
        destroy() {
            if (this._onPlayCounted) {
                window.removeEventListener('track-play-counted', this._onPlayCounted);
                this._onPlayCounted = null;
            }
        },

        _setup() {
            const el = this.$refs.waveform;
            if (! el) {
                return;
            }
            if (this.wavesurfer) {
                return;
            }
            // Tear-down any orphaned
            // WaveSurfer instance that may
            // still be attached to the
            // container from a previous
            // mount. This happens when the
            // x-data factory is re-called
            // (the parent `<article
            // x-data="cardWaveform(...)">`
            // gets re-rendered by Livewire,
            // e.g. after the user updates
            // the cover and
            // `$track->cover_colors`
            // changes, triggering a
            // server roundtrip that
            // re-renders the article).
            // Without this guard, the new
            // x-data's `this.wavesurfer` is
            // null, so the existing
            // `if (this.wavesurfer) return`
            // short-circuit doesn't fire,
            // and a SECOND WaveSurfer is
            // created on the same container
            // -- the user sees two waveforms
            // stacked on top of each other
            // (the "double wave on the track
            // page" the user reported after
            // uploading a new cover). The
            // orphaned instance is stashed on
            // the DOM node itself (see
            // `_stashInstance`) so the
            // re-init can find it; on
            // hit, we call `destroy()` to
            // remove the old shadow-DOM
            // canvas / playhead / event
            // listeners before the new
            // instance takes over the
            // container. We also tear down
            // the orphaned instance if the
            // config has changed in a way
            // that would render the old
            // instance's cached state wrong
            // (different trackId, different
            // peaksUrl, different duration) --
            // reusing a 60-second instance
            // for a 180-second peaks file
            // would scale the x-axis wrong.
            const orphaned = el.__waveSurferInstance;
            if (orphaned) {
                const sameTrack = orphaned.__waveSurferConfig
                    && orphaned.__waveSurferConfig.trackId === this.trackId
                    && orphaned.__waveSurferConfig.peaksUrl === this.peaksUrl
                    && orphaned.__waveSurferConfig.duration === this.duration;
                if (sameTrack) {
                    // Reuse the orphaned
                    // instance -- no need
                    // to re-fetch the
                    // peaks JSON and
                    // re-render the
                    // canvas from
                    // scratch. Just
                    // adopt it, re-attach
                    // our event handlers
                    // (the old ones
                    // reference the old
                    // Alpine data, which
                    // is gone), and
                    // re-apply the
                    // (potentially new)
                    // cover colors.
                    this.wavesurfer = orphaned;
                    delete el.__waveSurferInstance;
                    this._attachWaveSurferHandlers(orphaned);
                    this._applyExtractedColors();
                    return;
                }
                // Different track / peaks /
                // duration. Destroy the
                // orphaned instance so we
                // can create a fresh one.
                try {
                    orphaned.destroy();
                } catch {
                    // already destroyed
                }
                delete el.__waveSurferInstance;
            }
            // Belt-and-braces: even if
            // we didn't find a stashed
            // orphaned instance, the
            // container might still have
            // residual children (a shadow
            // root, a canvas, etc.) from
            // a prior wavesurfer that
            // never registered itself
            // (e.g. an older version of
            // the factory). Clear them
            // so the new instance gets a
            // clean container. (We use
            // `replaceChildren()` rather
            // than `innerHTML = ''` so
            // we don't accidentally
            // delete the container's own
            // attributes or event
            // listeners.)
            if (el.firstChild) {
                el.replaceChildren();
            }
            // WaveSurfer 7's `create()` is asynchronous:
            // it returns a Promise that resolves to the
            // instance after the audio / peaks engine
            // has been initialised. If the container is
            // detached from the DOM, the engine throws
            // "Container not found" inside the promise,
            // which surfaces as an unhandled promise
            // rejection in the console if we don't
            // catch it.
            //
            // The DOM-detached case is the one that
            // bit /u/hamza: after a Livewire re-render
            // of the parent (caused by a sibling
            // wire:click action), the `x-ref="waveform"`
            // element was momentarily detached, and the
            // IntersectionObserver fired against the
            // detached ref. Verifying the element is
            // still in the document before calling
            // create() prevents the rejected promise.
            // The catch() at the end is the second line
            // of defence in case the element is
            // detached between this check and the
            // create() call.
            if (! document.body.contains(el)) {
                this.loadFailed = true;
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
                    // Re-verify the container is
                    // still in the document.
                    // Between the fetch starting
                    // and now, a Livewire
                    // roundtrip could have
                    // detached the element
                    // (sibling wire:click from
                    // the Like / Repost button
                    // on the same card). If
                    // it's gone, skip the
                    // create() and mark the
                    // card as failed; the
                    // placeholder strip will
                    // show. The waveform will
                    // re-initialise on the next
                    // mount via the parent's
                    // init() if the card ever
                    // scrolls back into view
                    // after the re-render.
                    if (! document.body.contains(this.$refs.waveform)) {
                        this.loadFailed = true;
                        return;
                    }
                    const containerEl = this.$refs.waveform;

                    // The canvas pixel height must be the container's
                    // ACTUAL height, not the configured one. The
                    // wrapper's height comes from rem utilities
                    // (`h-24 sm:h-32` on the track page, `h-10` on the
                    // cards) and the app's root font size is 14px
                    // (resources/css/app.css), so `sm:h-32` resolves
                    // to 112px -- a hard-coded 128 spilled 16px of
                    // bars below the waveform's box. Measure, and keep
                    // `waveformHeight` only as the fallback for a
                    // container that cannot be measured (hidden or
                    // zero-height at this moment).
                    const measuredHeight = containerEl.clientHeight > 0
                        ? containerEl.clientHeight
                        : this.waveformHeight;
                    this.wavesurfer = window.WaveSurfer.create({
                        container: containerEl,
                        // Wrap the peaks in an array
                        // because WaveSurfer expects
                        // one peaks array per channel;
                        // mono audio has a single
                        // channel.
                        peaks: [peaks],
                        duration: duration,
                        // Read-only at the WaveSurfer
                        // level: clicks don't seek
                        // the local instance (which
                        // is non-audio anyway) or
                        // start playback. Click
                        // handling is at the
                        // wrapper level -- see
                        // `onWaveformClick()` above,
                        // which dispatches
                        // `seek-track` for the
                        // global player.
                        interact: false,
                        // Configurable height
                        // (40 px on the card
                        // grid, larger on the
                        // track-page hero). The
                        // container's CSS height
                        // (`h-24 sm:h-32` on the
                        // track page, `h-10` on
                        // the card) is the
                        // source of truth for the
                        // wrapper; the
                        // WaveSurfer `height`
                        // option controls the
                        // canvas pixel height
                        // (the bars), not the
                        // container. They MUST
                        // match or the bars
                        // spill out of (or
                        // letterbox inside) the
                        // wrapper -- and they
                        // CANNOT be read from
                        // the config: rem
                        // utilities resolve
                        // against the root font
                        // size, which this app
                        // sets to 14px
                        // (resources/css/app.css),
                        // so `sm:h-32` is 112px
                        // and NOT the 128px a
                        // 16px root would give.
                        // The MEASURED container
                        // height wins; the
                        // configured
                        // `waveformHeight` is
                        // only the fallback for
                        // a container that has
                        // no height yet (a
                        // hidden or detached
                        // element).
                        height: measuredHeight,
                        waveColor: '#a1a1aa',
                        progressColor: '#f43f5e',
                        // The 1 px vertical
                        // cursor at the current
                        // playhead. Only
                        // enabled on the
                        // track-page hero
                        // (`showCursor: true`);
                        // the card grid omits
                        // it to keep the
                        // mini-waveform
                        // uncluttered.
                        cursorWidth: this.showCursor ? 1 : 0,
                        cursorColor: this.showCursor ? '#18181b' : 'transparent',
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
                    // WaveSurfer 7's create()
                    // returns a Promise that
                    // resolves to the
                    // instance. Wait for it
                    // before attaching event
                    // listeners and
                    // considering the
                    // instance "ready". The
                    // .catch() handles the
                    // "Container not found"
                    // case (and any other
                    // init-time failure) --
                    // without it, a rejected
                    // promise would surface
                    // as an unhandled
                    // rejection in the
                    // console even though
                    // we've already set
                    // `loadFailed = true`
                    // (the in-DOM check
                    // above catches most
                    // cases, but this is
                    // belt-and-braces for
                    // anything else that
                    // could go wrong during
                    // init).
                    if (this.wavesurfer && typeof this.wavesurfer.then === 'function') {
                        this.wavesurfer
                            .then((instance) => {
                                this.wavesurfer = instance;
                                this._stashInstance(containerEl, instance);
                                this._attachWaveSurferHandlers(instance);
                                this._applyExtractedColors();
                            })
                            .catch(() => {
                                // Container
                                // not found,
                                // engine
                                // init
                                // failure,
                                // etc. Mark
                                // the card
                                // as failed
                                // and let
                                // the
                                // placeholder
                                // strip
                                // show.
                                this.loadFailed = true;
                            });
                    } else if (this.wavesurfer && typeof this.wavesurfer.on === 'function') {
                        // Defensive: if a future
                        // WaveSurfer returns a
                        // bare instance (not a
                        // Promise), attach the
                        // listeners directly.
                        //
                        // CRITICAL: WaveSurfer
                        // 8's `create()` returns
                        // the instance DIRECTLY
                        // (not a Promise -- see
                        // node_modules/wavesurfer.js/dist/wavesurfer.js
                        // `static create(options)
                        // { return new
                        // WaveSurfer(options); }`).
                        // That means THIS branch
                        // is the one that
                        // actually runs in
                        // production, and the
                        // `.then()` branch above
                        // is the dead code. The
                        // previous version of
                        // this `else if` block
                        // only set
                        // `isReady = true` and
                        // `loadFailed = true` --
                        // which is why my
                        // `_loadStoredPositionMs`
                        // / per-track playhead
                        // sync, added in the
                        // `.then()` branch, was
                        // never being executed
                        // for the per-card
                        // "you've already
                        // started this track"
                        // resume cue. Routing
                        // both branches through
                        // `_attachWaveSurferHandlers`
                        // ensures the per-track
                        // sync runs regardless
                        // of which one fires.
                        this._stashInstance(containerEl, this.wavesurfer);
                        this._attachWaveSurferHandlers(this.wavesurfer);
                        this._applyExtractedColors();
                    }
                })
                .catch(() => {
                    // Network blip, 404, malformed
                    // JSON -- all collapse to a
                    // graceful "no waveform" state.
                    this.loadFailed = true;
                });
        },

        // Re-tint the WaveSurfer's
        // `waveColor` / `progressColor` to
        // match the cover image's
        // server-side extracted colors.
        //
        // Called from the `.then(...)` /
        // `else if (...)` branches in `_setup()`
        // AFTER `_attachWaveSurferHandlers` so the
        // WaveSurfer instance exists.
        //
        // The colors are read from the
        // `coverColors` config (passed
        // from the Blade view, sourced
        // from `$track->cover_*_color`
        // columns on the model). When
        // `coverColors` is null (no cover
        // image, or extraction failed at
        // upload time), the factory keeps
        // the default zinc / rose colors.
        //
        // The `coverColors` state is ALSO
        // published to Alpine reactive
        // state (via the initial config
        // value) so the hero's `:style`
        // binding can read
        // `coverColors.color_one` and
        // `coverColors.color_two` and
        // build a top-to-bottom
        // gradient. The colors are now
        // available IMMEDIATELY on first
        // paint (no 1-2 second wait for
        // a client-side color quantizer).

        // Stash the just-created
        // WaveSurfer instance on the
        // container DOM node so a
        // subsequent re-init (when the
        // x-data factory is re-called
        // because the parent `<article>`
        // was re-rendered by Livewire)
        // can find it. The new
        // `_setup()` reads
        // `el.__waveSurferInstance` and
        // either adopts the instance
        // (same track / peaks / duration)
        // or destroys it (different
        // track). This is what prevents
        // the "second wave" the user
        // reported after editing the
        // cover: without the stash, the
        // new x-data's `this.wavesurfer`
        // is null, the early return
        // `if (this.wavesurfer) return;`
        // doesn't fire, and a second
        // WaveSurfer is created on the
        // same container on top of the
        // first one's still-attached
        // canvas.
        //
        // The `__waveSurferConfig` is
        // a parallel stash of the
        // factory config the instance
        // was created with (trackId,
        // peaksUrl, duration) so the
        // re-init can decide whether
        // the orphaned instance is
        // still "valid" for the new
        // config. The user could
        // navigate from one track to
        // another (the card-waveform
        // factory is reused across
        // tracks) and we'd want to
        // destroy the old instance and
        // build a new one with the new
        // peaks.
        //
        // Both stashes are deleted from
        // the DOM node when the
        // instance is adopted (so they
        // don't leak across multiple
        // re-inits) or when the
        // instance is destroyed.
        _stashInstance(containerEl, instance) {
            containerEl.__waveSurferInstance = instance;
            containerEl.__waveSurferConfig = {
                trackId: this.trackId,
                peaksUrl: this.peaksUrl,
                duration: this.duration,
            };
        },

        _applyExtractedColors() {
            if (! this.coverColors) {
                return;
            }
            if (! this.wavesurfer) {
                // The wavesurfer was
                // destroyed in the
                // meantime (Livewire
                // re-render, user
                // navigated away, etc).
                // Discard the colors.
                return;
            }
            // setOptions() -> reRender() on
            // the renderer; the bars
            // repaint with the new colors.
            // No destroy + recreate (which
            // would re-fetch the peaks JSON
            // and briefly blank the canvas).
            //
            // The user asked: "do not use
            // two colors for the waves,
            // just one color is enough.
            // it's caused a double wave
            // on upload so reduce to a
            // single color as it was
            // before." So the HERO uses ONE
            // color for both `waveColor` and
            // `progressColor` -- a single
            // uniform tint on the bars, not
            // a played / unplayed split.
            //
            // The CARD asks for the two-tone
            // treatment (`twoTone: true`): the
            // PLAYED bars wear the site's rose
            // accent, the same color the
            // default (cover-less) waveform uses
            // for its progress -- so the progress
            // reads at a glance, like it does on
            // the default-coloured cards.
            //
            // The single bar color is picked
            // from the cover color pair that
            // matches the current page mode:
            //
            //   - DARK mode page (background
            //     `#191919`): use
            //     `color_one_light` -- the
            //     light derivative of the
            //     most prominent image
            //     color. Light reads on
            //     dark.
            //
            //   - LIGHT mode page (background
            //     white): use
            //     `color_one_dark` -- the
            //     dark derivative. Dark
            //     reads on white.
            //
            // We detect the mode once at
            // WaveSurfer init via the
            // `<html>` `dark` class that
            // Flux toggles. If the user
            // toggles appearance mid-play,
            // the bars keep their original
            // color for the rest of the
            // track (a re-tint would
            // require a destroy + recreate
            // which would re-fetch the
            // peaks JSON and briefly blank
            // the canvas). The hero gradient
            // behind them DOES update
            // reactively because its
            // `:style` binding re-evaluates
            // on every `$flux.dark` change.
            const isDarkMode = document.documentElement.classList.contains('dark');

            // NO real cover-color set? The track page passes an EMPTY
            // ARRAY for a track without a cover -- reading a color off
            // it yields `undefined`, and an undefined `waveColor` once
            // painted the bars BLACK (the canvas's own default
            // fillStyle; the user saw a cover-less track's waveform go
            // black on the dark page). Without a set the bars fall
            // back to the DEFAULT brand pair -- violet with a rose
            // progress, the same palette as the fallback hero
            // gradient -- and the cover colors take over again the
            // moment a cover is uploaded (the Livewire re-render
            // re-runs this method).
            const hasColors = hasCoverColorSet(this.coverColors);
            const fallback = isDarkMode ? DEFAULT_BARS.dark : DEFAULT_BARS.light;
            const barColor = hasColors
                ? (isDarkMode ? this.coverColors.color_one_light : this.coverColors.color_one_dark)
                : fallback.wave;
            // The PLAYED bars. The card asks for the two-tone
            // treatment (`twoTone: true`): the played part wears
            // the site's ROSE accent -- the same accent the
            // default (cover-less) waveform uses for its progress
            // -- so the progress reads at a glance. Without it the
            // bars keep ONE uniform colour (the single-colour
            // contract of the hero).
            const progressColor = this.twoTone
                ? (isDarkMode ? PROGRESS_BARS.dark : PROGRESS_BARS.light)
                // WITHOUT a cover: the brand pair -- violet wave,
                // rose progress -- so the played / unplayed split
                // survives on a cover-less track too.
                : (hasColors ? barColor : fallback.progress);
            try {
                this.wavesurfer.setOptions({
                    // WITH a cover and WITHOUT the two-tone
                    // treatment: ONE uniform color on the bars
                    // (the single-color contract above).
                    waveColor: barColor,
                    progressColor: progressColor,
                });
            } catch {
                // setOptions throws on a
                // destroyed instance; ignore
                // (the wavesurfer is gone
                // anyway).
            }
        },
    }));
}

/**
 * Decode a JSON string that came from an Alpine attribute.
 *
 * The CSP-safe build of Alpine has no `JSON` in its expression
 * language, so a payload cannot be decoded in an attribute -- it
 * travels as a string and is decoded here.
 */
function parseJson(value) {
    if (typeof value !== 'string' || value === '') {
        return null;
    }

    try {
        const decoded = JSON.parse(value);

        // An empty payload is "nothing", not "an empty list".
        if (decoded === null || typeof decoded !== 'object') {
            return null;
        }

        return decoded;
    } catch {
        return null;
    }
}

/**
 * The DEFAULT bar colors for the track-page hero when the track has
 * NO cover (the view sends an empty `[]` cover-color set): violet
 * bars with a rose progress -- the same brand palette as the
 * fallback hero gradient in `coverTintStyle`.
 */
const DEFAULT_BARS = {
    dark: { wave: '#a78bfa', progress: '#fb7185' },
    light: { wave: '#4c1d95', progress: '#881337' },
};

/**
 * The PLAYED bars of a two-tone waveform (the track card).
 *
 * The rose accent of the site -- the same colour the default
 * (cover-less) waveform uses for its progress -- so the played part
 * of a card's waveform reads at a glance, whichever colour the
 * cover tinted the unplayed bars with.
 */
const PROGRESS_BARS = {
    dark: '#fb7185',
    light: '#f43f5e',
};

/**
 * Is this a REAL cover-color set (the four hex strings the server
 * extracts from a cover image)?
 *
 * The track page passes an EMPTY JSON ARRAY (`[]`) when the track has
 * no cover -- and `typeof []` is `'object'`, so a truthiness + typeof
 * guard alone treats it as a set. That handed `undefined` to the hero
 * gradient (invalid CSS: NO tint behind the waveform) and to
 * WaveSurfer (the bars painted BLACK). An array -- or a set missing
 * the color keys -- is not a set.
 */
function hasCoverColorSet(colors) {
    return Boolean(colors)
        && ! Array.isArray(colors)
        && typeof colors === 'object'
        && typeof colors.color_one_light === 'string'
        && typeof colors.color_two_light === 'string';
}

