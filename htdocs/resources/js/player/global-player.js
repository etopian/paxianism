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

import { markUnsavedOnUnload, clearUnsavedOnUnload } from '../navigate-away.js';

// Debounce windows for the USER-initiated transport actions.
//
// A flappy double-click on play would fire `track-selected`
// twice and tear the wavesurfer down mid-load (the second
// load() destroys the instance the first one is still waiting
// on), and a rapid play/pause click pair would flip the
// queued-toggle parity counter twice and desync the icon from
// the audio. The locks are set ONLY by the user entry points
// (playTrack, togglePlay, next, previous) -- load() itself is
// never guarded, so the auto-advance on `finish` keeps working
// inside a lock window.
const TRANSPORT_DEBOUNCE_MS = 1000;
const LOAD_DEBOUNCE_MS = 2000;

export function registerGlobalPlayer(Alpine) {
    // The factory accepts an optional `initial` object
    // for backward compatibility with any caller that
    // still passes one (the `initial` parameter is
    // unused now -- the queue is read from `$wire.queue`
    // in `init()` so the `x-data` attribute can stay
    // constant across Livewire re-renders). Removing
    // the parameter would also be fine, but keeping it
    // as an optional no-op argument avoids a breaking
    // change for any test or future caller that
    // constructs the factory directly.
    Alpine.data('globalPlayer', (initial = {}) => ({
        storageKey: 'soundcloud.currentTrack',
        // Per-track resume positions are stored under
        // `soundcloud.position.<trackId>` so each card's
        // play button resumes from the last position the
        // user reached on that track, regardless of
        // where they play it from (the card, the
        // global player bar, the track page, the next
        // / previous buttons, etc.). The legacy single
        // key `soundcloud.position` is no longer
        // written; old values are simply ignored on
        // next read.
        positionKeyPrefix: 'soundcloud.position.',
        // MRU (most-recently-used) ordering of track
        // ids that have a stored position. We use it
        // to evict the least-recently-touched entries
        // when the store fills up, so the user's
        // most-recent listens keep their resume
        // positions even after a long session that
        // touched many tracks. Stored as a JSON array
        // of track ids, most-recent first.
        positionOrderKey: 'soundcloud.positionOrder',
        // Cap on how many distinct tracks we keep a
        // resume position for. 50 is enough that a
        // casual listener can leave and come back to
        // dozens of tracks without losing their
        // place, but small enough that localStorage
        // (5-10 MB on most browsers) never fills up
        // from per-track position writes alone --
        // each entry is ~30 bytes ("soundcloud.position.12345"
        // + a float under "1234.567"), so 50 entries
        // is well under 5 KB. The cap is enforced on
        // every save via `_touchPositionOrder()`,
        // which trims the order array and removes
        // the evicted track ids' position keys.
        maxStoredPositions: 50,
        // Counter of togglePlay() calls that arrived
        // BEFORE the current wavesurfer was ready.
        // `load()` resets this to 0 (so toggles
        // queued for an old track don't bleed into
        // a new one), and every wavesurfer 'ready'
        // handler reads + resets it: an EVEN count
        // means the net user intent is "playing"
        // (autoPlay is honoured), an ODD count
        // means "paused" (autoPlay is suppressed so
        // the track loads in the user's intended
        // paused state rather than briefly playing
        // for half a second before the queued
        // toggle lands).
        //
        // Why a counter and not a boolean: the
        // user can click play, pause, and play again
        // all before the wavesurfer finishes
        // loading (the audio is still being
        // fetched + decoded). A boolean would
        // remember only the LAST toggle and
        // collapse "play, pause, play" (net:
        // playing) to "paused" -- wrong. The
        // counter captures parity and gives the
        // right answer for any number of toggles.
        _pendingToggleCount: 0,

        // The Turnstile gate (docs/TURNSTILE.md): what the gate
        // interrupted, so `turnstile-verified` can resume it. At
        // most ONE thing is pending at a time -- a download click
        // and a play press cannot both be waiting.
        _gatePendingAutoPlay: false,
        _gatePendingDownloadId: null,

        // The direct nginx URL (`/audiofile/...`) of a track the
        // payload did NOT carry one for, cached per track id
        // (including the negatives: a legacy file or a deployment
        // without the secure_link location answers null forever, and
        // a play must not pay a round trip for it every time).
        //
        // WHY IT EXISTS: a guest's payloads are rendered BEFORE they
        // pass the human check, and the server withholds the direct
        // URL from an unverified guest (they would 403 at nginx).
        // `verifyHuman()` mints the cookie, but the payloads already
        // in the DOM stay stale -- without this the guest would keep
        // streaming through PHP until the next full page load. The
        // cache is EMPTIED in `_retryAfterGate()`, which is exactly
        // the moment the visitor became eligible.
        _directUrlCache: new Map(),

        // ONE METHOD PER PLAY. The player delivers the audio through
        // exactly ONE method -- nginx's `/audiofile/` when the server
        // offers it, the PHP stream route `/audio/<stream key>`
        // otherwise -- and never mixes the two inside one play.
        //
        // `_directDisabled` is the session-level switch: it is set
        // only when a direct fetch failed TWICE (after the cookie was
        // refreshed), which means the location does not answer for
        // this browser at all. From then on every play goes straight
        // to PHP, so a broken direct delivery costs one failed attempt
        // per session instead of one per play.
        _directDisabled: false,
        // Whether the URL the wavesurfer is currently loading came
        // from the direct method -- the error handler needs it to
        // decide whether a retry may switch method.
        _lastResolvedDirect: false,

        // Whether THIS session still owes the human check before any
        // audio may flow (docs/TURNSTILE.md). The server only gates
        // the mint -- media requests can never solve a challenge --
        // so the CLIENT must hold playback back until the gate is
        // passed. The value is read from the server-rendered
        // `data-audio-gate` marker in `init()` and flipped locally
        // when verification succeeds (`_retryAfterGate`): the page
        // marker would otherwise stay stale and re-gate every play
        // until a reload.
        audioGateRequired: false,

        // Tracks in the user's "now playing" queue, ordered by
        // position. Sourced from the Livewire GlobalPlayer's
        // `$wire.queue` (read directly via `$wire.queue` in
        // `init()` and kept in sync via `$watch` on later
        // updates). A guest has a queue too -- it lives in the
        // session, so it survives the navigation just like a
        // signed-in user's (database-backed) one.
        //
        // We deliberately do NOT pass the queue through the
        // `x-data` parameter (e.g. `globalPlayer({ queue:
        // @js($initialQueue) })`). If we did, every
        // `replaceQueue` call would change the `x-data`
        // attribute string -- Livewire's morph would update
        // the attribute -- and Alpine would re-evaluate
        // `x-data` and create a BRAND NEW Alpine instance
        // for the same DOM element. That new instance's
        // `init()` would call `_setupWaveSurfer(false)` and
        // create a second wavesurfer (paused) on top of the
        // one already playing. The user's pause click would
        // then run through BOTH the old and the new Alpine
        // instance's listeners: the old one paused its
        // wavesurfer, the new one played its (fresh, paused)
        // wavesurfer, and the user heard audio continue from
        // the new wavesurfer -- the "pause doesn't work"
        // bug. Keeping the `x-data` constant (no queue
        // parameter) means Alpine preserves the instance
        // across re-renders, so the wavesurfer (and its
        // listeners) survives intact.
        queue: [],
        currentIndex: -1,

        // True while the track that is loading is being loaded as
        // part of a QUEUE ADVANCE (the next / previous buttons, the
        // auto-advance on 'finish'). Such a track starts from 0 --
        // the per-track resume position is skipped and cleared.
        // A deliberate play (a track card's play button) leaves it
        // false, so the track resumes where the user left it.
        _startFromZero: false,

        // The queue item that is being dragged (the drag source),
        // the row it would land on, and whether it lands BEFORE or
        // AFTER that row. `null` means "no drag in progress".
        //
        // The list itself is rendered by the SERVER, so a drop does
        // not move a row on its own: the new order is sent to the
        // server (`reorderQueue`), which persists it and re-renders
        // the list.
        queueDragId: null,
        // Whether the `livewire:navigated` safety net (see
        // `init()`) is already installed for this instance.
        _navigatedGuardInstalled: false,
        // Whether the tab-visibility token refresh (see `init()`) is
        // already installed for this instance.
        _tokenRefreshGuardInstalled: false,
        queueDropTargetId: null,
        queueDropPosition: 'before',

        // Whether the signed-in user likes the track that is
        // playing, and how many likes it has. The heart button on
        // the right of the bar shows them.
        //
        // The state is read from the SERVER (a single indexed
        // query) whenever the current track changes -- the player
        // has to be right even when the track was started from a
        // queue row or from the restored session.
        liked: false,
        likesCount: 0,
        // The follow on the ARTIST of the track that is playing.
        // The state comes from the server (one call per track
        // change) -- the same reason as the heart's state.
        followingArtist: false,
        artistId: 0,
        artistIsSelf: false,
        artistFollowersCount: 0,
        // The URL of the TRACK PAGE of the track that is playing.
        // The title in the bar is a link to it.
        //
        // The URL comes from the SERVER (one call per track
        // change), for the same reason as the heart's state: the
        // `track-selected` event has MANY producers and not every
        // one of them carries a URL.
        trackUrl: null,

        // True after the "previous" button has already sent the
        // playhead back to the beginning of the track that is
        // playing. The NEXT press goes to the previous track.
        //
        // This is the classic two-step "previous" button: the
        // first press restarts the track, the second one goes
        // back. The flag is reset whenever a new track is loaded
        // (see load()).
        _previousRestarted: false,

        // Debounce: until this timestamp the user-initiated
        // transport entries (playTrack, togglePlay, next,
        // previous) ignore clicks. See the module constants
        // above for the two windows and why load() itself is
        // never locked.
        _actionLockUntil: 0,

        // Playback preferences.
        //
        // `shuffle` picks the next track at random from the
        // queue instead of walking it in order. `repeat` is
        // 'off' | 'all' | 'one':
        //   - off: playback stops at the end of the queue
        //   - all: the queue wraps around and keeps going
        //   - one: the track that just finished plays again
        //
        // Both are stored in localStorage (like the current
        // track and the resume positions) so the preference
        // survives navigation and a reload. They are playback
        // preferences, not queue data, so they deliberately
        // live on the client -- the server only owns the
        // queue itself.
        shuffle: false,
        repeat: 'off',
        shuffleKey: 'soundcloud.shuffle',
        repeatKey: 'soundcloud.repeat',

        currentTrack: null,
        wavesurfer: null,
        isPlaying: false,
        // The id of the track that is currently buffering
        // (fetching + decoding) before playback starts.
        // Null means nothing is loading. This is the
        // global player's LOCAL mirror of the shared
        // `playerPosition.loadingTrackId` store field --
        // the global player's own view (the transport
        // button and the queue rows) reads this reactive
        // property, while every other play button on the
        // page reads the store. Both are written together
        // by `_publishLoadingState()`.
        loadingTrackId: null,
        position: 0,
        duration: 0,
        // 0-100. Read by the line-style progress bar in the
        // Blade view. Updated on every wavesurfer 'timeupdate'
        // and 'ready' event so the fill width stays in lockstep
        // with the actual audio position. Reset to 0 whenever
        // the track changes.
        progressPercent: 0,
        playCounted: false,
        // The listen clock (see `_maybeCountPlay`): what has been
        // listened to so far, and when the current stretch started.
        _listenedMs: 0,
        _listeningSince: null,

        init() {
            // Read the human-check gate marker the server rendered
            // onto the root element (`data-audio-gate`). A signed-in
            // account, a verified session, and a deployment without
            // Turnstile all render "0", so the overwhelming majority
            // of plays never think about the gate at all.
            this.audioGateRequired = this.$el?.dataset?.audioGate === '1';

            // Restore the playback preferences. A missing (or
            // corrupted) value means "off", which is the default
            // behaviour.
            this.shuffle = localStorage.getItem(this.shuffleKey) === '1';

            const repeat = localStorage.getItem(this.repeatKey);
            this.repeat = repeat === 'all' || repeat === 'one' ? repeat : 'off';

            // Hydrate the local `queue` from the Livewire
            // component's public `queue` property. We do
            // this in `init()` (not in the factory's
            // initial state) because we deliberately don't
            // pass the queue through `x-data` -- see the
            // long comment on the `queue` field above for
            // why a queue-in-x-data would re-create the
            // Alpine instance on every `replaceQueue`
            // and leave a stale wavesurfer playing.
            // `$wire.queue` is a plain JS array (Livewire
            // serialises the public property as JSON and
            // rehydrates it on the client), so we can read
            // it directly. Fall back to [] if `$wire` or
            // `$wire.queue` is unavailable (e.g. a future
            // test that stubs the Livewire layer).
            if (this.$wire && Array.isArray(this.$wire.queue)) {
                this.queue = this.$wire.queue;
            }
            this._reconcileIndex();
            this._publishQueue();

            // Keep `queue` in sync with the server. The Livewire
            // GlobalPlayer component owns `$wire.queue`; we mirror
            // it locally so the global player can advance to the
            // next item without a server roundtrip when the current
            // track ends.
            this.$watch('$wire.queue', (value) => {
                this.queue = value ?? [];
                this._reconcileIndex();
                this._publishQueue();
                // The queue always starts with the track that is
                // playing. Keep it that way -- see
                // _restoreQueueInvariant().
                this._restoreQueueInvariant();
            });

            // THE NAVIGATE-AWAY GUARD: closing / refreshing the tab
            // while a track plays would cut the music off. The
            // token is checked on REAL unloads only -- in-app
            // wire:navigate is deliberately NOT warned about: the
            // player is `@persist`-ed, so the music keeps playing
            // across pages and a dialog on every link click would
            // be maddening (see resources/js/navigate-away.js).
            this.$watch('isPlaying', (playing) => {
                if (playing) {
                    markUnsavedOnUnload('playback');
                } else {
                    clearUnsavedOnUnload('playback');
                }
            });

            // SAFETY NET for the bug `openTrackFromQueue()`
            // prevents: an OPEN modal that got MOVED by a
            // `wire:navigate` swap is no longer modal (it dropped
            // out of the top layer), and Flux still believes it is
            // open. Close it, so a page can never be left with a
            // stuck panel and a locked scroll.
            if (! this._navigatedGuardInstalled) {
                this._navigatedGuardInstalled = true;

                document.addEventListener('livewire:navigated', () => {
                    const dialog = this._queueDialog();

                    if (dialog && dialog.open && ! dialog.matches(':modal')) {
                        dialog.close();
                    }
                });
            }

            // THE AUDIO TOKEN OUTLIVES THE TAB, NOT THE OTHER WAY
            // ROUND. The `audio_token` cookie (nginx's secure_link
            // credential for the direct `/audiofile/` delivery) has a
            // TTL and it is httpOnly, so the client can neither read
            // its expiry nor refresh it by itself -- the only
            // client-visible expiry signal used to be a FAILED fetch,
            // which costs the listener a broken play before the
            // cookie is renewed (the error handler retries it, see
            // `_setupWaveSurfer`).
            //
            // A backgrounded tab is exactly where that bites: the
            // listener leaves the tab open, the cookie expires while
            // it sleeps, and the next play 403s at nginx. Regaining
            // visibility is a cheap, reliable moment to ask the
            // server for a fresh cookie BEFORE any play needs it.
            //
            // The server decides everything (`needsMint()` keeps a
            // still-valid cookie from being churned, and the visitor
            // must be someone the cookie is minted for at all), so
            // this only has to skip the round trip where the cookie
            // cannot matter: a deployment without the secure_link
            // location, or a session that already gave up on the
            // direct delivery.
            if (! this._tokenRefreshGuardInstalled) {
                this._tokenRefreshGuardInstalled = true;

                document.addEventListener('visibilitychange', () => {
                    if (document.visibilityState !== 'visible') return;
                    if (this._directDisabled) return;
                    if (this.$el?.dataset?.audioDirect !== '1') return;
                    if (! this.$wire || ! this.$wire.refreshAudioToken) return;

                    Promise.resolve(this.$wire.call('refreshAudioToken'))
                        .catch(() => {});
                });
            }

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

                    // The heart button follows the track.
                    this._syncLikeState();
                    // ...and so does the artist's follow button.
                    this._syncArtistState();
                    // ...and the title links to the track page.
                    this._syncTrackUrl();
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
                        // Race guard: the user might
                        // have clicked play on a
                        // card between init() and
                        // the trackSummary response
                        // resolving. In that case
                        // the play flow has already
                        // set this.currentTrack and
                        // created its own wavesurfer
                        // (via _setupWaveSurfer(true)
                        // in load()). Don't overwrite
                        // either of those with the
                        // stale localStorage value
                        // -- if we did, the just-
                        // started wavesurfer would be
                        // destroyed and replaced with
                        // a paused one for the wrong
                        // track, and the card's pause
                        // click would then restart
                        // the right track via the
                        // play flow, which the user
                        // experiences as "pause
                        // doesn't work".
                        if (this.currentTrack) {
                            return;
                        }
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

            // When a playlist page dispatches `playlist-queued`
            // (its "Add to play queue" button), append EVERY track of
            // the playlist to the server queue, in the playlist's
            // order. The tracks land at the END of the queue --
            // what the user is listening to (and what is already
            // queued) is never thrown away.
            window.addEventListener('playlist-queued', (e) => {
                const ids = e.detail && e.detail.ids;
                if (! Array.isArray(ids) || ids.length === 0) return;
                this.$wire.call('addTracksToQueue', ids);
            });

            // The OTHER answer of the playlist page's "Add to play
            // queue" dialog: REPLACE the queue with the playlist's
            // tracks and start playing the first one. The server
            // does the swap and dispatches `track-selected` for the
            // first track, which this player picks up below.
            window.addEventListener('playlist-queue-replace', (e) => {
                const ids = e.detail && e.detail.ids;
                if (! Array.isArray(ids) || ids.length === 0) return;
                this.$wire.call('playTracksAsQueue', ids);
            });

            // When a track card dispatches `track-download-request`
            // (the kebab menu's "Download"), the URL is minted HERE
            // (docs/TURNSTILE.md): the card used to render the href
            // into the page, where a scraper could harvest the whole
            // feed's signed URLs without clicking anything. The
            // human check applies to a download exactly as it does
            // to a play.
            window.addEventListener('track-download-request', (e) => {
                const id = e.detail && e.detail.id;
                if (! id) return;
                this._downloadTrack(id);
            });

            // Seek coordination: a comment-row timestamp pill on the
            // track page dispatches `seek-track { trackId, positionMs }`
            // to ask whichever player is playing that track to seek.
            // We're the global player; we only act if our current
            // track id matches the requested one. The positions from
            // the comment rows are in milliseconds so we can pass
            // them straight to wavesurfer.setTime() after dividing by
            // 1000 (wavesurfer works in seconds).
            //
            // The SoundCloud track card's waveform also fires
            // `seek-track` when the user clicks a point on the
            // mini waveform to scrub. Same handler -- we
            // don't need to distinguish who fired the event.
            window.addEventListener('seek-track', (e) => {
                if (! e || ! e.detail) return;
                const { trackId, positionMs } = e.detail;
                if (! this.currentTrack || this.currentTrack.id !== trackId) return;
                if (typeof positionMs !== 'number' || positionMs < 0) return;
                this._seekToMs(positionMs);
                // Publish the new position to
                // the store so the card
                // waveform (and comment
                // composer's "Comment at
                // X:XX" pill) reflect the
                // seek immediately, not on
                // the next 'timeupdate'
                // ~100ms later. The card's
                // Alpine.effect reads
                // `positionMs` and seeks
                // the local wavesurfer.
                this._publishPosition();
            });

            // The SoundCloud track card's play button used to
            // dispatch a `player-toggle-play` window event here,
            // and we used to listen for it with
            // `window.addEventListener('player-toggle-play', ...)`.
            // That worked in isolation but was the source of
            // the "pause button on the card doesn't work" bug:
            // the card's click ran through EVERY listener
            // registered for that event, and if anything
            // (a Livewire morph, a future refactor, a test
            // stub, anything) caused this Alpine instance to
            // be torn down and rebuilt, the old listener
            // stayed in `window`'s handler list while a new
            // one was added on top. A single card click then
            // called `togglePlay` twice -- pause, then
            // immediately play -- and the user saw the track
            // keep playing when they clicked pause.
            //
            // The card now resolves a direct reference to
            // this Alpine instance via `Alpine.$data(rootEl)`
            // and calls `togglePlay()` on it (see
            // `_getGlobalPlayer` in card-waveform.js). One
            // click, one `togglePlay`, no event listener
            // bookkeeping. We deliberately don't add a
            // `player-toggle-play` listener here any more --
            // a stale one from a previous architecture would
            // just reintroduce the race.

            // When this player pauses / stops, clear the store so
            // the comment composer doesn't show "Comment at X:XX"
            // against a track that isn't playing. Listening on
            // 'pause' alone is enough; 'finish' flips `isPlaying`
            // back to false and the next pause fires when the next
            // track loads (or when the user explicitly pauses).
            // We also clear on track swap below in `load()`.
            this.$watch('currentTrack', () => {
                if (! this.currentTrack && window.Alpine && window.Alpine.store) {
                    const store = window.Alpine.store('playerPosition');
                    if (store && store.trackId !== null) {
                        store.trackId = null;
                        store.positionMs = 0;
                    }
                }
            });
        },

        // User-initiated "play this track" entry point. Replaces
        // the server queue with just this track (so the user
        // hears only what they clicked) and starts playback.
        // Called from the Blade view's `@track-selected.window`
        // handler.
        async playTrack(track) {
            if (! track) return;
            // Debounce: a second click while the first load is
            // still in flight would tear the wavesurfer down and
            // restart it -- the double-click-on-a-card race. This
            // is the longest window (2s): the load + peaks fetch
            // is exactly what the extra second protects.
            if (this._isActionLocked()) return;
            this._lockActions(LOAD_DEBOUNCE_MS);
            // Playing a track must NEVER throw the queue away.
            //
            // Two cases:
            //
            //  - `keepQueue` (the queue panel): the track came
            //    out of the queue, so it is already in it. The
            //    queue is left exactly as it was -- the tracks
            //    around it (including the one that was playing
            //    before) stay where they are.
            //
            //  - everything else (a track card): the track
            //    becomes the "now playing" item -- the FIRST
            //    entry -- and everything that was queued stays
            //    in the queue, in order, behind it.
            //
            // The server-side update is fire-and-forget: it
            // doesn't gate playback, and the `$watch` on
            // `$wire.queue` pulls the refreshed queue back into
            // `this.queue` for the next/finish flow to use.
            if (track.keepQueue) {
                // Already queued -- nothing to reorder.
            } else {
                // NOTE: the id is passed as a scalar, NOT wrapped
                // in an array: `$wire.call('method', [id])` would
                // hand the method a single ARRAY argument, which
                // a `playTrackInQueue(int $trackId)` signature
                // rejects with a TypeError (and a 500 in the
                // console).
                this.$wire.call('playTrackInQueue', track.id);
            }
            await this.load(track);
        },

        async load(track, options) {
            if (! track) return;
            this.currentTrack = track;

            // A QUEUE ADVANCE (the next / previous buttons, the
            // auto-advance on 'finish') starts the track from the
            // beginning. The per-track resume position is skipped
            // AND cleared: the track is being played as part of the
            // queue, not as a deliberate re-listen, so jumping
            // back to the old point would fight the user.
            //
            // A deliberate play (a track card's play button, the
            // "now playing" strip) keeps the resume behaviour.
            this._startFromZero = Boolean(options?.fromQueue);

            // A new track starts the two-step "previous" cycle
            // over: the first press restarts IT, the second one
            // goes to the track before it.
            this._previousRestarted = false;
            localStorage.setItem(this.storageKey, JSON.stringify(track.id));
            // Position is now stored per-track under
            // `soundcloud.position.<trackId>` (see the
            // positionKeyPrefix field). We do NOT
            // remove it here -- if the user played
            // this track before, the saved position
            // is exactly what the new card's play
            // button should resume from. The
            // 'ready' handler in _setupWaveSurfer
            // reads the per-track key and seeks to
            // it.
            this.playCounted = false;
            // The listen clock starts empty for every track (see
            // `_maybeCountPlay`).
            this._listenedMs = 0;
            this._listeningSince = null;
            this.progressPercent = 0;
            this.position = 0;
            this.duration = 0;
            this._reconcileIndex();
            // Reset isPlaying so the freshly
            // selected track's card shows the
            // PLAY icon (not the pause icon)
            // until the new wavesurfer has
            // actually finished loading and
            // called play(). Without this
            // reset, a card switched to while
            // another track was still playing
            // would inherit the previous
            // track's `isPlaying = true` and
            // render the pause icon before the
            // new wavesurfer exists. The user
            // would then click "pause" on a
            // not-yet-loaded wavesurfer --
            // WaveSurfer 8's playPause() is
            // `isPlaying() ? pause() : play()`,
            // so it would START the new track
            // playing instead of pausing
            // anything (and the new track
            // would then also auto-play from
            // the `autoPlay` flag in
            // _setupWaveSurfer, leaving the
            // user with no way to stop it from
            // the card).
            //
            // The new track's 'play' event
            // (fired by the autoPlay path in
            // the wavesurfer 'ready' handler)
            // will set isPlaying back to true
            // and the card will swap to the
            // pause icon once playback
            // actually starts. Until then,
            // the play icon is the only thing
            // the user can click and the only
            // thing the user should see.
            this.isPlaying = false;
            // Publish the new current track AND
            // the reset isPlaying to the shared
            // Alpine store immediately, not on
            // the first timeupdate. The
            // SoundCloud track card on a profile
            // sub-page needs to know the new
            // current track BEFORE playback
            // starts (so its play button can
            // show the pause icon when the user
            // clicks play on the same track
            // again). timeupdate only fires
            // during active playback -- if the
            // user pauses and then clicks play
            // on a different card, the old
            // trackId would still be in the
            // store until the new track starts
            // playing and the first timeupdate
            // fires. Writing both fields here
            // (trackId + isPlaying) closes
            // that gap atomically so the card
            // never sees a stale isPlaying
            // alongside the new trackId.
            this._publishCurrentTrack();
            this._publishPlayingState();
            // Mark THIS track as buffering. Every play
            // button for this track (the card, the track
            // page header, the transport, the queue row)
            // flips to a spinner until the wavesurfer's
            // `play` event fires (or the load ends
            // without playback), at which point the
            // loading state is cleared and the button
            // shows the right play / pause icon.
            this._publishLoadingState(track.id);
            // Reset the shared store's
            // `positionMs` to 0 on track
            // swap. The card's Alpine.effect
            // reads `store.positionMs` and
            // syncs the local playhead to it
            // whenever the card becomes
            // ready; if we left the previous
            // track's value in the store, the
            // card for the new track would
            // flash the OLD track's playhead
            // position during the brief
            // window between `load` and the
            // new wavesurfer's `'ready'`
            // event firing (the `setTime` +
            // `_publishPosition` path that
            // would otherwise correct the
            // value is async -- it has to
            // wait for the audio to load).
            // The card's effect guard
            // `store.positionMs > 0` short-
            // circuits on 0, so a 0 reset is
            // the right "I don't know yet,
            // don't sync anything" signal.
            if (window.Alpine
                && window.Alpine.store
            ) {
                const store = window.Alpine.store('playerPosition');
                if (store) {
                    store.positionMs = 0;
                }
            }
            // Reset the queued-toggle counter so
            // any toggles the user fired against
            // the PREVIOUS track (which no-op'd
            // because its wavesurfer was being
            // torn down) don't carry over and
            // suppress autoPlay for the new one.
            this._pendingToggleCount = 0;
            this.$nextTick(() => this._setupWaveSurfer(true));
        },

        // Write the queued track ids into the shared Alpine
        // store. The track cards live in a DIFFERENT Alpine
        // scope (they are rendered inside the page's Livewire
        // component, not inside the player's), so this is how
        // a card learns that its track is already queued and
        // lights its "Add to queue" button up.
        _publishQueue() {
            if (! window.Alpine || ! window.Alpine.store) return;

            const store = window.Alpine.store('playerPosition');

            if (! store) return;

            store.queuedIds = (this.queue ?? []).map((item) => item.id);
        },

        // Write the current track id into the shared
        // Alpine store. Called from `load()` so a freshly
        // selected track is visible to subscribers
        // (SoundCloud track cards, comment composer)
        // even before the first timeupdate fires.
        _publishCurrentTrack() {
            if (! window.Alpine || ! window.Alpine.store) return;
            const store = window.Alpine.store('playerPosition');
            if (store && this.currentTrack) {
                store.trackId = this.currentTrack.id;
            }
        },

        // The queue is ordered "now playing, then up next", so
        // the track that is playing is always the FIRST entry.
        //
        // That invariant can break in two ways:
        //
        //  - the user pressed "Clear" (the queue is emptied --
        //    that is what the button means),
        //  - the user removed the now-playing entry from the
        //    queue.
        //
        // When the queue is NOT empty but the now-playing track
        // is missing from it, the next / previous buttons have
        // nothing to walk: `currentIndex` is -1 and both of them
        // become no-ops. So the now-playing track is put back at
        // the front (the server re-orders the queue through
        // `playTrackInQueue()`).
        //
        // An EMPTY queue is left alone -- that is what "Clear"
        // means, and there is nothing to advance to anyway.
        _restoreQueueInvariant() {
            if (! this.currentTrack) return;
            if (this.queue.length === 0) return;
            if (this.isQueued(this.currentTrack.id)) return;

            // NOTE: the id is passed as a SCALAR, not wrapped in
            // an array -- `$wire.call('method', [id])` would hand
            // the method a single ARRAY argument, which the
            // `playTrackInQueue(int $trackId)` signature rejects
            // with a TypeError.
            this.$wire.call('playTrackInQueue', this.currentTrack.id);
        },

        // Realign this.currentIndex with the current track. The
        // queue is the source of truth; if the current track is
        // not in the queue (e.g. it was removed), we leave
        // currentIndex at -1 and the next/prev buttons become
        // no-ops rather than wrap to a random track.

        // Per-track resume position helpers.
        //
        // Each track's position is stored under
        // `positionKeyPrefix + trackId` (e.g.
        // "soundcloud.position.42") so the next
        // time the user plays track 42 -- whether
        // from a card on /u/<username>, the global
        // player bar, the track page, or the next
        // button -- it resumes from the same point.
        //
        // To keep localStorage from growing without
        // bound, we cap the number of stored
        // positions at `maxStoredPositions` (50 by
        // default) and evict the least-recently-
        // touched entries. The MRU order is
        // maintained in `positionOrderKey` as a JSON
        // array of track ids, most-recent first.
        // Every `_savePosition()` call touches the
        // order; if the array grows past the cap,
        // the evicted ids' position keys are
        // removed and the order is trimmed.
        _positionKey(trackId) {
            return this.positionKeyPrefix + trackId;
        },

        // The track id is an ARGUMENT, not `this.currentTrack.id`.
        //
        // The position belongs to the track a given wavesurfer is
        // playing -- not to whatever happens to be the current track
        // when the event fires. The old wavesurfer keeps emitting
        // events for a moment after a track switch (it is torn down
        // in the next tick), and `this.currentTrack` has already
        // moved on by then: saving under `this.currentTrack.id`
        // wrote the PREVIOUS track's position under the NEW
        // track's key, so the new track resumed from the old
        // track's position ("pressing play on a card starts the
        // previous track's position"). The track id is captured
        // when the wavesurfer is created and passed in here.
        _loadPosition(trackId) {
            if (trackId === null || trackId === undefined) return 0;

            const value = parseFloat(
                localStorage.getItem(this._positionKey(trackId)) || '0',
            );
            return Number.isFinite(value) && value > 0 ? value : 0;
        },

        _savePosition(seconds, trackId) {
            if (trackId === null || trackId === undefined) return;

            try {
                localStorage.setItem(
                    this._positionKey(trackId),
                    String(seconds),
                );
            } catch (e) {
                // QuotaExceededError or localStorage
                // disabled (private browsing on some
                // browsers). Resume positions are a
                // nice-to-have, not a correctness
                // requirement, so we swallow the
                // error and keep playing.
                return;
            }
            this._touchPositionOrder(trackId);
        },

        _clearPosition(trackId) {
            if (trackId === null || trackId === undefined) return;

            try {
                localStorage.removeItem(this._positionKey(trackId));
            } catch (e) {
                // Same rationale as _savePosition.
            }
            this._removeFromPositionOrder(trackId);
        },

        // Move `trackId` to the front of the MRU
        // order and evict any entries past the cap.
        // Returns nothing; the side effect is the
        // updated localStorage keys (position data
        // + order array).
        _touchPositionOrder(trackId) {
            let order;
            try {
                const raw = localStorage.getItem(this.positionOrderKey);
                const parsed = raw ? JSON.parse(raw) : [];
                order = Array.isArray(parsed) ? parsed : [];
            } catch (e) {
                // Corrupted order entry -- start
                // fresh. The position keys
                // themselves are unaffected, so the
                // user keeps their existing resume
                // points even if the index is
                // rebuilt; they just won't be
                // ordered by recency until each
                // position is touched again.
                order = [];
            }
            // De-dupe and move-to-front.
            order = order.filter((id) => id !== trackId);
            order.unshift(trackId);
            // Enforce the cap. If we now have more
            // than maxStoredPositions, the tail is
            // the least-recently-touched entries
            // -- drop their position keys from
            // localStorage so we don't leak entries
            // the order array no longer references.
            if (order.length > this.maxStoredPositions) {
                const evicted = order.splice(this.maxStoredPositions);
                for (const id of evicted) {
                    try {
                        localStorage.removeItem(this._positionKey(id));
                    } catch (e) {
                        // Same rationale as _savePosition.
                    }
                }
            }
            try {
                localStorage.setItem(
                    this.positionOrderKey,
                    JSON.stringify(order),
                );
            } catch (e) {
                // Quota / disabled. The position
                // data is saved (above); only the
                // ordering index is lost. The user
                // still has their resume point for
                // the current track; eviction just
                // becomes best-effort (we'll stop
                // trimming once the next call also
                // can't write the order).
            }
        },

        _removeFromPositionOrder(trackId) {
            let order;
            try {
                const raw = localStorage.getItem(this.positionOrderKey);
                const parsed = raw ? JSON.parse(raw) : [];
                order = Array.isArray(parsed) ? parsed : [];
            } catch (e) {
                return;
            }
            const next = order.filter((id) => id !== trackId);
            if (next.length === order.length) {
                // No change; skip the write to
                // avoid a needless localStorage
                // round-trip and a needless
                // quota-exhaustion risk.
                return;
            }
            try {
                localStorage.setItem(
                    this.positionOrderKey,
                    JSON.stringify(next),
                );
            } catch (e) {
                // Same rationale as elsewhere.
            }
        },
        _reconcileIndex() {
            if (! this.currentTrack) {
                this.currentIndex = -1;
                return;
            }
            const idx = this.queue.findIndex((t) => t.id === this.currentTrack.id);
            this.currentIndex = idx;
        },

        // Is this track the one that is playing right now?
        //
        // The queue panel is rendered by the server, but
        // "which track is playing" is client-side state (the
        // player lives in this Alpine instance), so the panel
        // asks this helper instead of the server. Used to
        // highlight the row of the current track and to label
        // it "Now playing".
        isCurrent(trackId) {
            return Boolean(this.currentTrack) && this.currentTrack.id === trackId;
        },

        // Is the track that is playing (or about to play)
        // currently buffering? True while the global
        // player has selected a track and is fetching +
        // decoding its audio, before the `play` event
        // fires. The transport button and the queue rows
        // read this to show a spinner instead of the
        // play / pause icon. Cleared the moment playback
        // genuinely starts (`play`), when the load ends
        // without playback (`ready` with a net-pause
        // intent, or an `error`), or when the user pauses.
        get isLoading() {
            return Boolean(this.currentTrack)
                && this.loadingTrackId === this.currentTrack.id;
        },

        // Is the given queue row both the current track AND
        // currently buffering? The queue rows use this instead
        // of spelling `isCurrent(id) && isLoading` inline, so
        // the three icon states (spinner / play / pause) read
        // as one predicate each in the Blade view.
        isCurrentLoading(trackId) {
            return this.isCurrent(trackId) && this.isLoading;
        },

        // The cover of the track that is playing (an empty string
        // when it has none).
        get hasCover() {
            return Boolean(this.currentTrack && this.currentTrack.cover_url);
        },

        // The title of the track that is playing.
        //
        // The CSP-safe build of Alpine has no optional chaining
        // (`?.`), so the view cannot write `currentTrack?.title`.
        // The getter does it in JavaScript, where it belongs.
        get currentTitle() {
            return this.currentTrack ? this.currentTrack.title : '';
        },

        // The artist of the track that is playing.
        get currentArtist() {
            return this.currentTrack ? this.currentTrack.artist : '';
        },

        // The duration of the track that is playing (in
        // milliseconds).
        get currentDurationMs() {
            return this.currentTrack && this.currentTrack.duration_ms
                ? this.currentTrack.duration_ms
                : 0;
        },

        // The label of the follow button: "Follow X" /
        // "Unfollow X".
        get followLabel() {
            const artist = this.currentArtist;

            return this.followingArtist
                ? 'Unfollow ' + artist
                : 'Follow ' + artist;
        },

        // The label of the like button: "Like X" / "Unlike X".
        //
        // The two words are translated on the server and handed to
        // the factory through the root element's `data-` attributes
        // -- the CSP-safe Alpine build cannot read a template
        // literal in an attribute, and the `x-data` attribute has
        // to stay CONSTANT across Livewire re-renders (a changed
        // attribute string re-creates the Alpine instance and leaves
        // a stale wavesurfer playing).
        get likeLabel() {
            const title = this.currentTitle;
            const element = this.$el;
            const dataset = element && element.dataset ? element.dataset : {};

            if (this.liked) {
                return (dataset.unlikeLabel || 'Unlike') + ' ' + title;
            }

            return (dataset.likeLabel || 'Like') + ' ' + title;
        },

        // The text of the progress bar's `aria-valuetext`:
        // "0:42 of 3:07".
        get progressAriaText() {
            return this.formatTime(this.position)
                + ' of '
                + this.formatTime(this.duration);
        },

        // The style of the filled part of the progress bar.
        get progressFillStyle() {
            return 'width: ' + this.progressPercent + '%';
        },

        // The style of the handle of the progress bar.
        get progressHandleStyle() {
            return 'left: ' + this.progressPercent + '%';
        },

        // Is this track part of the queue? Used to decide
        // whether the panel needs a separate "Now playing"
        // strip at the top -- when the current track IS in the
        // list, the highlighted row says it, and a second copy
        // of it would just be noise.
        isQueued(trackId) {
            return this.queue.some((item) => item.id === trackId);
        },

        // Format a duration in milliseconds as `m:ss` (or
        // `h:mm:ss`). Mirrors the PHP `durationLabel()` helper
        // on the Livewire component -- the queue rows are
        // rendered by the server, but the "now playing" strip
        // at the top of the panel is rendered from the Alpine
        // state, so it needs its own formatter.
        formatDuration(milliseconds) {
            if (typeof milliseconds !== 'number' || ! Number.isFinite(milliseconds) || milliseconds <= 0) {
                return '--:--';
            }
            const total = Math.round(milliseconds / 1000);
            const hours = Math.floor(total / 3600);
            const minutes = Math.floor((total % 3600) / 60);
            const seconds = total % 60;
            const pad = (n) => n.toString().padStart(2, '0');
            return hours > 0
                ? `${hours}:${pad(minutes)}:${pad(seconds)}`
                : `${minutes}:${pad(seconds)}`;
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
                // Keep the store in lockstep -- if the
                // user opened the page already playing a
                // restored track, the store needs to know
                // it's playing so the card on a profile
                // sub-page shows the pause icon.
                this._publishPlayingState();
            }
        },

        // Write the current play/pause state into the
        // shared Alpine store. Called from the
        // wavesurfer 'play' / 'pause' / 'finish' event
        // handlers, and from `resume()` so a restored
        // track's state is reflected immediately. The
        // store write triggers reactivity in any
        // component that reads it (the SoundCloud
        // track card's play button, in particular) so
        // the icon swaps from play to pause (or back)
        // in real time.
        _publishPlayingState() {
            if (! window.Alpine || ! window.Alpine.store) return;
            const store = window.Alpine.store('playerPosition');
            if (store) {
                store.isPlaying = this.isPlaying;
            }
        },

        // Write the currently-buffering track id into
        // BOTH the local reactive property (read by this
        // global player's own transport / queue views) and
        // the shared `playerPosition` store (read by every
        // other play button on the page). A single writer
        // means the two can never disagree.
        //
        // `trackId` is null to clear the loading state
        // (nothing is buffering any more). It is the track
        // ID -- not a boolean -- so a button can show a
        // spinner only when ITS track is the one buffering;
        // every other button keeps its normal play / pause
        // icon while the selected track loads.
        _publishLoadingState(trackId) {
            this.loadingTrackId = trackId;
            if (! window.Alpine || ! window.Alpine.store) return;
            const store = window.Alpine.store('playerPosition');
            if (store) {
                store.loadingTrackId = trackId;
            }
        },

        // Write the current wavesurfer position
        // (in milliseconds) into the shared Alpine
        // store. Called from the 'timeupdate' event
        // handler (the high-frequency path) and
        // from the 'ready' and 'pause' handlers
        // (the two "I just changed the position
        // for a reason other than playback"
        // paths). The 'ready' publish is what
        // makes the card waveform show the
        // loaded position: the global player
        // seeks the wavesurfer to the stored
        // resume position inside the 'ready'
        // handler, and without this publish the
        // store's `positionMs` would still be 0
        // (or stale from the previous track),
        // so the card's Alpine.effect would
        // never see the new position and the
        // local playhead would stay pinned to
        // the start. The 'pause' publish covers
        // the "user paused a track and then
        // scrolled the card into view" case:
        // 'timeupdate' stops firing on pause, so
        // without this the card would see the
        // last pre-pause position, not the exact
        // pause point.
        _publishPosition() {
            if (! this.wavesurfer || ! this.currentTrack) return;
            if (! window.Alpine || ! window.Alpine.store) return;
            const store = window.Alpine.store('playerPosition');
            if (! store) return;
            store.trackId = this.currentTrack.id;
            store.positionMs = Math.round(
                this.wavesurfer.getCurrentTime() * 1000,
            );
        },

        // ---- The play counter -------------------------------------
        //
        // A play is counted once the listener has been LISTENING
        // for 30 s, or when the track ends -- whichever comes
        // first. It is listening TIME, not the position: a track
        // resumed at 2:00 must not count the instant it starts,
        // and a track shorter than 30 s must still count when it
        // finishes. The clock runs while the wavesurfer plays and
        // stops on pause.

        _startListenClock() {
            if (this._listeningSince === null) {
                this._listeningSince = Date.now();
            }
        },

        _stopListenClock() {
            if (this._listeningSince !== null) {
                this._listenedMs += Date.now() - this._listeningSince;
                this._listeningSince = null;
            }
        },

        _maybeCountPlay(trackId) {
            const listened = this._listenedMs
                + (this._listeningSince !== null ? Date.now() - this._listeningSince : 0);

            if (listened >= 30 * 1000) {
                this._countPlay(trackId);
            }
        },

        async _countPlay(trackId) {
            if (this.playCounted) return;
            this.playCounted = true;

            try {
                // A SCALAR id -- `[trackId]` would hand the method
                // an array. The answer is the track's play count as
                // the server holds it now; the cards on the page
                // show it without a reload.
                const count = await this.$wire.call('recordPlay', trackId);

                if (typeof count === 'number') {
                    window.dispatchEvent(new CustomEvent('track-play-counted', {
                        detail: { id: trackId, count },
                    }));
                }
            } catch {
                // The counter is best effort -- playback must never
                // suffer for it.
            }
        },

        _setupWaveSurfer(autoPlay) {
            if (! window.WaveSurfer) return;
            if (this.wavesurfer) {
                this.wavesurfer.destroy();
                this.wavesurfer = null;
            }
            if (! this.currentTrack) return;

            // THE GATE COMES FIRST. The server only gates the MINT --
            // a media request can never solve a challenge -- so an
            // unverified guest must not fetch the audio at all before
            // the session passed. The flag was rendered by the server
            // (`data-audio-gate`) and is flipped locally when the
            // verification succeeds, so a verified visitor pays ZERO
            // round trips here.
            if (this.audioGateRequired) {
                this._requireGate(autoPlay);
                return;
            }

            // THE URL IS BUILT CLIENT SIDE. The stream endpoint is
            // plain `/audio/<stream key>`: the key is opaque (40 hex
            // characters) and the server authorizes EVERY request
            // against the visibility rule (session + DB), so the URL
            // needs no signature and the player needs no mint round
            // trip -- pressing play goes straight to the audio
            // fetch. A payload without a key (a stale cached card,
            // a restored session) falls back to the server mint.
            // (This used to be `/audio/{slug}` built here, which a
            // signed URL could not allow -- the slug-based shortcut
            // is safe AGAIN only because the address is opaque.)
            //
            // The wavesurfer is created SYNCHRONOUSLY here
            // (before the audioUrl promise resolves) and the
            // event listeners are attached to the SAME
            // instance. The audioUrl is then loaded via
            // `load(url)` inside the `.then()` callback, so the
            // bar still shows the track and reacts to a click
            // immediately -- only the audio waits for the URL.
            // This is the critical fix for the "pause doesn't
            // work on every other card" bug:
            //
            //   - The old code created the wavesurfer AND
            //     attached all event listeners inside the
            //     `.then()` callback, guarded by
            //     `if(!this.wavesurfer)`. When the user
            //     switched tracks, the OLD Alpine instance's
            //     `_setupWaveSurfer` and the NEW Alpine
            //     instance's `init()`-triggered
            //     `_setupWaveSurfer` (from the Livewire
            //     re-render after `replaceQueue`) could
            //     overlap. The second call's `.then()`
            //     callback would see the first call's
            //     wavesurfer already set, skip creating
            //     its own, and attach its event listeners
            //     to the FIRST call's wavesurfer (the
            //     wrong one). Result: on alternating cards,
            //     the user clicks "pause" on a card whose
            //     Alpine instance is wired to a wavesurfer
            //     that's NOT the one currently playing audio
            //     -- togglePlay() either no-ops (if the
            //     wavesurfer was destroyed) or plays a
            //     paused wavesurfer (if it was a fresh
            //     instance from a re-render), so the user
            //     hears the track continue from the
            //     surviving wavesurfer.
            //
            //   - Creating the wavesurfer synchronously
            //     and only deferring the `load(url)` call
            //     eliminates the race: each call to
            //     `_setupWaveSurfer` gets its own
            //     wavesurfer, with its own listeners,
            //     bound to the right `autoPlay` closure.
            //     The destroy() at the top of the method
            //     ensures the old wavesurfer is gone
            //     before the new one is created.
            this.wavesurfer = window.WaveSurfer.create({
                container: this.$refs.waveform,
                // No `url` -- we load it asynchronously
                // below. WaveSurfer 8's constructor only
                // calls `load()` if `url` is set in the
                // options, so omitting it here means the
                // instance is created in a clean "no audio"
                // state. Event listeners attached below
                // will fire once `load(audioUrl)` resolves
                // and the wavesurfer emits 'ready'.
                height: 0,
                waveColor: '#a1a1aa',
                progressColor: '#f43f5e',
                cursorColor: '#18181b',
                barWidth: 2,
                barGap: 1,
                barRadius: 1,
                normalize: true,
            });

            // Captured BEFORE the listener is attached: a second
            // `load()` could flip the flag before this wavesurfer
            // reports 'ready'.
            const startFromZero = this._startFromZero;

            // The track this wavesurfer plays, and the wavesurfer
            // itself. Both are CAPTURED here: the event handlers
            // below must not read `this.currentTrack` /
            // `this.wavesurfer`, because by the time they fire the
            // player may already have moved on to another track
            // (the old wavesurfer keeps emitting events until it is
            // torn down in the next tick).
            //
            // Reading `this.currentTrack` in the 'timeupdate'
            // handler was the "play a card and the track starts at
            // the PREVIOUS track's position" bug: the old
            // wavesurfer's last 'timeupdate' wrote the old track's
            // position under the NEW track's key, and the new
            // track's 'ready' handler then read it back and seeked
            // there. The stale guard below stops the old
            // wavesurfer's events from touching the new track at
            // all, and the captured id makes sure a position is
            // always stored under the track it belongs to.
            const trackId = this.currentTrack.id;
            const wavesurfer = this.wavesurfer;

            // A failed load is retried AT MOST TWICE per setup, and
            // the retry STAYS on the delivery method the play started
            // with (see the 'error' handler): stage 1 refreshes the
            // `audio_token` cookie and re-loads the DIRECT url, stage
            // 2 -- only after a second failure -- switches the
            // session to the PHP stream route for good.
            let retryStage = 0;

            // True when the event came from the wavesurfer that is
            // still playing THIS track. A torn-down wavesurfer keeps
            // emitting 'timeupdate' (and can fire a late 'finish')
            // for a moment -- those events belong to the OLD track
            // and must not touch the new one.
            //
            // Both halves matter: the wavesurfer is replaced in the
            // next tick, but `this.currentTrack` has already moved
            // on by then, so between the switch and the teardown
            // the old wavesurfer is still `this.wavesurfer` while
            // the current track is already the new one.
            const isCurrent = () => this.wavesurfer === wavesurfer
                && this.currentTrack?.id === trackId;

            this.wavesurfer.on('ready', () => {
                if (! isCurrent()) return;

                this.duration = wavesurfer.getDuration();
                this._updateProgressBar();
                // Read the per-track resume position
                // from localStorage. If the user has
                // never played this track, or if the
                // position was evicted by the LRU
                // policy in `_touchPositionOrder()`,
                // `stored` is 0 and the track starts
                // from the beginning.
                //
                // A queue advance starts from 0: the saved
                // position is skipped AND cleared, so the track
                // does not jump back to the old point the next
                // time it is loaded either.
                const stored = startFromZero ? 0 : this._loadPosition(trackId);
                if (stored > 0 && stored < this.duration) {
                    wavesurfer.setTime(stored);
                }
                if (startFromZero) {
                    this._clearPosition(trackId);
                }
                // Publish the freshly-loaded
                // position to the shared store
                // so the card's waveform shows
                // the resume point as soon as
                // it scrolls into view (and so
                // the comment composer's
                // "Comment at X:XX" pill is
                // accurate from the first frame
                // after load, not from the first
                // timeupdate ~100ms later). See
                // _publishPosition for the
                // full rationale.
                this._publishPosition();
                // Read the queued-toggle counter
                // BEFORE deciding whether to autoPlay.
                // An odd count means the user fired
                // a net pause at us before we were
                // ready -- honour it by loading the
                // track paused (no autoPlay). An even
                // count (including 0) means the net
                // intent is "playing" -- fall through
                // to the autoPlay branch. The counter
                // is reset to 0 after we read it so
                // the next track load starts fresh
                // (load() also resets it as a
                // belt-and-braces in case 'ready'
                // never fires for a destroyed wavesurfer).
                const queuedToggles = this._pendingToggleCount;
                this._pendingToggleCount = 0;
                if (queuedToggles % 2 === 1) {
                    // Odd: net user intent was
                    // pause. Skip autoPlay; the
                    // wavesurfer stays paused and
                    // the user can hit play when
                    // they're ready.
                    this._publishLoadingState(null);
                    return;
                }
                if (autoPlay) {
                    wavesurfer.play();
                } else {
                    // Loaded paused (a restored track,
                    // or a track selected without
                    // autoPlay). Playback is NOT about
                    // to start, so stop showing the
                    // spinner and let the button return
                    // to the play icon.
                    this._publishLoadingState(null);
                }
            });

            this.wavesurfer.on('play',  () => {
                if (! isCurrent()) return;

                this.isPlaying = true;
                this._startListenClock();
                // Playback has genuinely started: the
                // buffering spinner can go and the
                // pause icon can take its place.
                this._publishLoadingState(null);
                // Publish the playing state into the
                // shared Alpine store so other
                // components (the SoundCloud track
                // cards' play button, in particular)
                // can swap the icon from "play" to
                // "pause" when this card's track is
                // the one currently playing. Without
                // this, the card's play button would
                // always show the play icon even when
                // its track is the one the user is
                // listening to.
                this._publishPlayingState();
                // Tell the track-page player (if any) to
                // pause so the user doesn't hear two streams
                // at once.
                window.dispatchEvent(new CustomEvent('global-track-playing', {
                    detail: { track: this.currentTrack },
                }));
            });
            this.wavesurfer.on('pause', () => {
                if (! isCurrent()) return;

                this.isPlaying = false;
                this._stopListenClock();
                this._publishPlayingState();
                // The user paused (or a pause arrived
                // during a load): whatever was buffering
                // is no longer heading for playback, so
                // clear the spinner.
                this._publishLoadingState(null);
                // Publish the exact pause point
                // so the card's waveform shows
                // the playhead at the right
                // position (timeupdate stops
                // firing on pause, so without
                // this the card would only see
                // the last pre-pause value).
                this._publishPosition();
            });
            this.wavesurfer.on('error', () => {
                if (! isCurrent()) return;

                // The fetch / decode failed. Playback
                // will NOT start, so the spinner must
                // not stay stuck on the button -- clear
                // it and leave the play icon showing.
                this._publishLoadingState(null);

                // ONE METHOD PER PLAY. The retry STAYS on the method
                // the play started with; the two are never mixed:
                //
                //  - a DIRECT (`/audiofile/...`) failure is almost
                //    always the `audio_token` cookie (it is httpOnly,
                //    so a 403/410 is the only client-visible expiry
                //    signal). Ask the server for a fresh cookie on
                //    THIS request and re-ask for the direct URL, then
                //    load the SAME method again.
                //  - only when the direct method fails a SECOND time
                //    does the session switch to the PHP stream route
                //    (`_directDisabled`), and it stays there -- so a
                //    direct delivery that does not answer for this
                //    browser costs one failed attempt per SESSION,
                //    not one per play, and the network tab never
                //    shows both methods for one play.
                //
                // The 'ready' handler restores the position from
                // localStorage, so playback continues where it
                // stopped.
                if (retryStage >= 2) return;

                const wasPlaying = this.isPlaying;

                const load = (url) => {
                    if (! url) return;
                    if (! isCurrent()) return;
                    if (this.wavesurfer.isDestroyed) return;

                    // The main 'ready' handler honours `autoPlay`,
                    // which is true for a deliberate play. If the
                    // listener had PAUSED before the error, the retry
                    // must not start the music again on its own --
                    // this one-shot listener runs after that handler
                    // and pauses again.
                    if (! wasPlaying) {
                        this.wavesurfer.once('ready', () => {
                            if (! isCurrent()) return;
                            this.wavesurfer.pause();
                        });
                    }

                    this.wavesurfer.load(url).catch(() => {});
                };

                // Stage 1: the play started on the DIRECT method and
                // it failed -- refresh the cookie and retry the SAME
                // method with a freshly-asked URL.
                if (this._lastResolvedDirect && retryStage === 0) {
                    retryStage = 1;

                    this.$wire.call('refreshAudioToken')
                        .then(() => this._directUrlFor(this.currentTrack, { force: true }))
                        .then((direct) => {
                            if (direct) {
                                load(direct);

                                return;
                            }

                            // The server no longer offers a direct URL
                            // for this track: switch method for good.
                            this._directDisabled = true;
                            this._lastResolvedDirect = false;
                            load(this._streamUrlFor(this.currentTrack, { direct: false }));
                        })
                        .catch(() => {});

                    return;
                }

                // Stage 2 (a second failure, or a play that started on
                // the PHP route): the PHP stream route re-checks the
                // visibility rule per request and always answers. A
                // payload without a stream key asks the server for a
                // FRESH url instead -- its minted URL carries an
                // expiry.
                retryStage = 2;

                if (this._lastResolvedDirect) {
                    this._directDisabled = true;
                    this._lastResolvedDirect = false;
                }

                const phpUrl = this._streamUrlFor(this.currentTrack, { direct: false });

                if (phpUrl !== null) {
                    load(phpUrl);

                    return;
                }

                this.$wire.audioUrl(trackId).then((freshUrl) => {
                    load(freshUrl);
                }).catch(() => {});
            });
            this.wavesurfer.on('finish', () => {
                if (! isCurrent()) return;

                this.isPlaying = false;
                this._stopListenClock();
                // A track that plays to the end has been listened
                // to, however short it is -- a 3 s jingle could
                // never cross the 30 s threshold and was never
                // counted before.
                if (! this.playCounted) {
                    this._countPlay(trackId);
                }
                this._publishPlayingState();
                this.progressPercent = 0;
                // A finished track should start from
                // 0 next time the user plays it, not
                // from the last fraction-of-a-second
                // before 'finish' fired (the last
                // 'timeupdate' is typically within
                // 0.25s of the end, so without this
                // clear the resume would be "start at
                // 3:42 of a 3:45 track" and the
                // 'ready' handler would seek there
                // only for 'finish' to fire
                // immediately). Clear the per-track
                // position AND the MRU order entry
                // so the slot is freed for the next
                // track the user touches.
                //
                // The position belongs to the track THIS
                // wavesurfer played -- not to whatever is
                // current now.
                this._clearPosition(trackId);
                // Auto-advance to the next item in the queue.
                // If there's no next item (or the current
                // track was removed from the queue), just
                // stop. The server-side queue may have
                // changed since the user last looked; we
                // always re-read it before deciding.
                this._advance();
            });
            this.wavesurfer.on('timeupdate', (t) => {
                // A torn-down wavesurfer can still emit a
                // 'timeupdate' after a track switch. Its value
                // belongs to the OLD track: applying it would
                // move the new track's playhead to the old
                // track's position.
                if (! isCurrent()) return;

                this.position = t;
                this._updateProgressBar();
                // Save the position under a per-track
                // key (soundcloud.position.<trackId>)
                // and update the MRU order so the
                // most-recently-played tracks keep
                // their resume points. `_savePosition`
                // also enforces `maxStoredPositions`
                // by evicting the least-recently-touched
                // entries' position keys.
                //
                // The position is stored under the track this
                // wavesurfer plays (the captured id), NOT under
                // `this.currentTrack.id` -- the two differ for the
                // few milliseconds between a track switch and the
                // old wavesurfer's teardown, and writing the old
                // track's position under the new track's key made
                // the new track resume from the old position.
                this._savePosition(t, trackId);
                // Publish position into the shared Alpine
                // store so other components (the comment
                // composer on the track page, the card
                // waveform's local playhead) can read the
                // current playback position in
                // milliseconds. Stored as ms (not seconds)
                // so the comment composer doesn't have to
                // multiply up — and so the
                // `Comment.timestamp_ms` column holds a
                // single unit end-to-end. DRY: the
                // 'ready' and 'pause' handlers also call
                // this helper for their "I just changed
                // the position for a reason other than
                // playback" publishes (see
                // _publishPosition).
                this._publishPosition();
                if (! this.playCounted) {
                    this._maybeCountPlay(trackId);
                }
            });

            const audioUrlPromise = this._resolveStreamUrl(this.currentTrack);

            audioUrlPromise.then(async (audioUrl) => {
                // If the wavesurfer was destroyed between
                // the create() above and the URL resolving
                // (a rapid track switch, or a Livewire
                // re-render that triggered another
                // _setupWaveSurfer), bail. The new
                // call's _setupWaveSurfer will have
                // already created its own wavesurfer
                // and started its own load().
                if (! audioUrl) {
                    // A null is only possible on the MINT fallback
                    // path (the payload had no stream key): the track
                    // may be invisible to the caller, or the server
                    // may be holding the URL back for the human check
                    // (docs/TURNSTILE.md). _requireGate() asks and
                    // puts the widget up only for the gate.
                    await this._requireGate(autoPlay);
                    return;
                }
                if (! this.wavesurfer || this.wavesurfer.isDestroyed) return;
                this.wavesurfer.load(audioUrl).catch(() => {
                    // load() rejects if the wavesurfer is
                    // destroyed mid-load, or if the audio
                    // fetch / decode fails. The 'error'
                    // event handler above catches real
                    // load failures; this catch is just
                    // to keep an unhandled promise
                    // rejection out of the console when
                    // the user rapidly switches tracks
                    // and the in-flight load is aborted
                    // by destroy().
                });
            });
        },

        // The stream URL for a track payload, or null when the
        // payload carries no stream key (a stale cached card, or a
        // session restored before its track summary arrived -- the
        // mint path covers those). The URL is path-relative: it
        // resolves against the page's origin, like every other URL
        // the app hands to the browser, so a mismatched APP_URL can
        // never turn the audio into a cross-origin request.
        // The URL for a track's audio, built CLIENT SIDE -- zero round
        // trips before the first byte.
        //
        // `audio_file_url` (when the payload carries one) is the nginx
        // direct-delivery URL: nginx validates the visitor's
        // audio_token cookie locally and serves the file itself, so
        // neither a mint nor a range request ever reaches PHP. It is
        // null on deployments without the secure_link location, and
        // for legacy files not yet in the stream-key layout -- those
        // fall back to the PHP stream route, which checks the same
        // visibility rule per request.
        //
        // `options.direct === false` asks for the PHP route even when
        // a direct URL exists: the error-retry path uses it after a
        // failed direct fetch (an expired cookie mid-session) -- the
        // PHP route is authoritative and always works.
        _streamUrlFor(track, options) {
            const useDirect = !options || options.direct !== false;

            if (! track || typeof track.stream_key !== 'string' || track.stream_key === '') {
                return null;
            }

            if (useDirect && typeof track.audio_file_url === 'string' && track.audio_file_url !== '') {
                return track.audio_file_url;
            }

            return '/audio/' + track.stream_key;
        },

        // The URL the wavesurfer loads for a track payload.
        //
        // EXACTLY ONE METHOD PER PLAY, and the DIRECT nginx method
        // (`/audiofile/...`) is the preferred one:
        //
        //  1. the payload carries the direct URL -> use it, zero round
        //     trips (a signed-in account, a verified session);
        //  2. the payload carries a KEY but no direct URL -> THE PLAY
        //     STARTS ON THE PHP ROUTE RIGHT AWAY, and the question
        //     "does a direct URL exist now?" runs in the BACKGROUND
        //     (`_directUrlFor`): it warms the cache and writes the
        //     URL onto the payload, so the NEXT play of this track
        //     (and the error retry) goes out through nginx with zero
        //     round trips. Awaiting the answer here delayed every
        //     first play of a track by a full Livewire round trip of
        //     silence -- the guest whose payloads were rendered
        //     before the human check paid it on EVERY track;
        //  3. only when there is NO PHP url either (a stale cached
        //     session without a stream key) does the resolver WAIT:
        //     a direct answer may make the mint round trip
        //     unnecessary altogether, and there is nothing to start
        //     without one of them.
        //
        // A play that started on PHP records that in
        // `_lastResolvedDirect`, so the error retry stays on the
        // method the play started with (one method per play).
        async _resolveStreamUrl(track) {
            const phpUrl = this._streamUrlFor(track, { direct: false });

            // The session already proved the direct method does not
            // answer here: go straight to PHP, no round trip.
            if (this._directDisabled) {
                this._lastResolvedDirect = false;

                return phpUrl !== null ? phpUrl : this.$wire.audioUrl(track.id);
            }

            // The payload already carries the direct nginx URL.
            if (typeof track?.audio_file_url === 'string' && track.audio_file_url !== '') {
                this._lastResolvedDirect = true;

                return track.audio_file_url;
            }

            // This deployment has no secure_link location at all
            // (`data-audio-direct="0"`): never spend a round trip.
            if (this.$el?.dataset?.audioDirect !== '1') {
                this._lastResolvedDirect = false;

                return phpUrl !== null ? phpUrl : this.$wire.audioUrl(track.id);
            }

            // THE LOOKUP NEVER HOLDS THE PLAY BACK. The PHP route is
            // already in the payload (the stream key), so this play
            // starts on it NOW; the background lookup only prepares
            // the direct method for later.
            if (phpUrl !== null) {
                this._directUrlFor(track);
                this._lastResolvedDirect = false;

                return phpUrl;
            }

            // No stream key in the payload (a stale cached session):
            // nothing to start yet, so the lookup is worth waiting
            // for -- it may spare the mint round trip entirely.
            const direct = await this._directUrlFor(track);

            if (direct !== null) {
                this._lastResolvedDirect = true;

                return direct;
            }

            this._lastResolvedDirect = false;

            return this.$wire.audioUrl(track.id);
        },

        // ONE round trip for the WHOLE PAGE. After the human check
        // the page's payloads are stale (`audio_file_url: null` --
        // they were rendered while the visitor was still gated), and
        // asking per click would spend a lookup on every first play.
        // This collects the ids the page can play and asks ONCE; the
        // answers warm `_directUrlCache`, so every later play click
        // on this page starts on the nginx delivery with zero round
        // trips. The single lookup in `_resolveStreamUrl` stays as
        // the fallback for tracks that appear or become visible
        // later.
        //
        // A WEBSOCKET was considered for this and rejected: the URL
        // is inert without the audio_token cookie (nginx checks it
        // per request), the eligibility moment is already a
        // synchronous Livewire call, a deployment without a
        // broadcaster must not lose the upgrade path, and a fresh
        // navigation re-renders the payloads with URLs anyway -- a
        // plain batched call is the whole job.
        _prefetchDirectUrls() {
            if (this._directDisabled) return;
            if (this.$el?.dataset?.audioDirect !== '1') return;
            if (! this.$wire || ! this.$wire.audioFileUrls) return;

            const ids = this._collectPageTrackIds();

            if (ids.length === 0) return;

            this.$wire.call('audioFileUrls', ids).then((map) => {
                if (! map || typeof map !== 'object') return;

                for (const key of Object.keys(map)) {
                    const id = Number.parseInt(key, 10);

                    if (! Number.isInteger(id)) continue;

                    const url = map[key];
                    this._directUrlCache.set(id, typeof url === 'string' && url !== '' ? url : null);
                }

                // The track that is playing right now (or pending):
                // write the URL onto its payload too, so the error
                // retry and the next play see it without asking.
                const currentId = this.currentTrack?.id;

                if (currentId !== undefined) {
                    const currentUrl = map[String(currentId)];
                    if (typeof currentUrl === 'string' && currentUrl !== '') {
                        this.currentTrack.audio_file_url = currentUrl;
                    }
                }
            }).catch(() => {});
        },

        // The track ids this page can play: every playable card
        // carries a `data-track-id` marker (the SoundCloud card, the
        // playlist row, the article embed), and the queue panel's
        // rows are in `this.queue`. Deduped and capped to the limit
        // the server enforces.
        _collectPageTrackIds() {
            const ids = new Set();

            document.querySelectorAll('[data-track-id]').forEach((el) => {
                const id = Number.parseInt(el.getAttribute('data-track-id'), 10);
                if (Number.isInteger(id) && id > 0) ids.add(id);
            });

            for (const item of this.queue ?? []) {
                if (item && Number.isInteger(item.id) && item.id > 0) ids.add(item.id);
            }

            return Array.from(ids).slice(0, 200);
        },

        // Ask the server for the track's direct nginx URL, once per
        // track id. The answer is written back onto the payload, so
        // every later play of this track uses it without asking
        // again. `options.force` bypasses the cache -- the error path
        // uses it to re-ask after a failed fetch.
        async _directUrlFor(track, options) {
            const id = track?.id;

            if (! id || ! this.$wire || ! this.$wire.audioFileUrl) return null;

            const force = Boolean(options && options.force);

            if (! force && this._directUrlCache.has(id)) {
                return this._directUrlCache.get(id);
            }

            let url = null;

            try {
                const answer = await this.$wire.call('audioFileUrl', id);
                url = typeof answer === 'string' && answer !== '' ? answer : null;
            } catch (error) {
                // A failed round trip must never break playback: the
                // PHP stream route is the fallback.
                url = null;
            }

            this._directUrlCache.set(id, url);

            if (url !== null && this.currentTrack && this.currentTrack.id === id) {
                this.currentTrack.audio_file_url = url;
            }

            return url;
        },

        // Ask the server whether a null audio URL was the human
        // check; if it was, remember what to resume and surface the
        // widget (resources/js/turnstile-gate.js listens for the
        // window event and shows it).
        async _requireGate(autoPlay) {
            if (! this.$wire || ! this.$wire.turnstileGateRequired) return;

            const required = await this.$wire.turnstileGateRequired();
            if (! required) return;

            this._gatePendingAutoPlay = autoPlay === true;
            // The loading spinner must not spin forever under the
            // gate strip.
            this._publishLoadingState(null);
            window.dispatchEvent(new CustomEvent('turnstile-required'));
        },

        // The gate was passed (`turnstile-verified` from the gate
        // module): resume whatever it interrupted -- the pending
        // download, or the play that never loaded. A play is
        // retried through the SAME path a card's play button takes
        // (a fresh _setupWaveSurfer), so the whole pipeline -- the
        // signed URL, the resume position, the auto-play -- runs
        // again with the gate open.
        async _retryAfterGate() {
            // The session passed the check on the server
            // (`verifyHuman()` marked it); the page-rendered marker is
            // now stale -- clear it so this retry and every later
            // play skip the gate without a round trip.
            this.audioGateRequired = false;
            // The visitor just became eligible for the direct nginx
            // delivery: every payload on the page was rendered while
            // they were not, so whatever the upgrade path cached
            // (all nulls) must go.
            this._directUrlCache = new Map();
            // ONE round trip for the WHOLE page: ask for every
            // track's direct URL now, so the plays that follow start
            // on the nginx delivery without a per-click lookup. This
            // is fire-and-forget -- the pending play below starts on
            // the PHP route immediately and never waits for it.
            this._prefetchDirectUrls();

            const downloadId = this._gatePendingDownloadId;
            const autoPlay = this._gatePendingAutoPlay;
            this._gatePendingDownloadId = null;
            this._gatePendingAutoPlay = false;

            if (downloadId !== null) {
                await this._downloadTrack(downloadId);

                return;
            }

            if (autoPlay && this.currentTrack) {
                this._setupWaveSurfer(true);
            }
        },

        // Mint the download URL for a track card's "Download" item
        // and hand it to the browser (the URL carries ?download=1,
        // so the controller answers with the attachment
        // disposition). A gated guest gets the widget instead; the
        // mint is retried from _retryAfterGate().
        async _downloadTrack(id) {
            if (! id || ! this.$wire || ! this.$wire.mintDownload) return;

            const url = await this.$wire.mintDownload(id);
            if (url) {
                window.location.href = url;

                return;
            }

            if (! this.$wire.turnstileGateRequired) return;
            const required = await this.$wire.turnstileGateRequired();
            if (! required) return;

            this._gatePendingDownloadId = id;
            window.dispatchEvent(new CustomEvent('turnstile-required'));
        },

        // Recompute progressPercent from the wavesurfer's
        // currentTime / duration. Called on 'ready' (so the
        // bar reflects the freshly-decoded duration) and on
        // every 'timeupdate' (so the fill tracks playback in
        // real time). Clamps to [0, 100] so a seek past the
        // end (which can briefly produce > 100 % from
        // wavesurfer's internal state) never overflows the
        // bar visually.
        _updateProgressBar() {
            if (! this.wavesurfer) return;
            const dur = this.wavesurfer.getDuration();
            if (! Number.isFinite(dur) || dur <= 0) {
                this.progressPercent = 0;
                return;
            }
            const ratio = this.wavesurfer.getCurrentTime() / dur;
            this.progressPercent = Math.max(0, Math.min(100, ratio * 100));
        },

        // Translate a click anywhere along the progress bar
        // into a wavesurfer seek. The click's x coordinate
        // relative to the bar's bounding box is the seek
        // percentage. Called via `@click` on the progress bar
        // container in the Blade view. If wavesurfer hasn't
        // finished loading yet (no duration), the call is a
        // no-op so the user doesn't get a frozen UI.
        _seekFromClick(event) {
            if (! this.wavesurfer) return;
            const dur = this.wavesurfer.getDuration();
            if (! Number.isFinite(dur) || dur <= 0) return;
            const bar = event.currentTarget;
            const rect = bar.getBoundingClientRect();
            const x = event.clientX - rect.left;
            const ratio = Math.max(0, Math.min(1, x / rect.width));
            this.wavesurfer.seekTo(ratio);
        },

        // Move to the next item in the queue (or no-op if there
        // isn't one). Called from the `finish` event handler and
        // from the "next" button in the player bar.
        async _advance() {
            if (this.currentIndex < 0) return;

            // "Repeat one": the track that just finished plays
            // again, and the queue is not touched at all.
            if (this.repeat === 'one') {
                this._restartCurrent();
                return;
            }

            // Refresh from the server in case items were added
            // or removed since mount.
            //
            // `refreshQueue()` returns NOTHING (it fills the
            // Livewire property), so the return value of the
            // call is null. Assigning it would WIPE the local
            // mirror -- and with an empty mirror the
            // auto-advance could never find a next track, which
            // is exactly what used to happen: the queue was
            // emptied right before the advance looked at it.
            // The refreshed queue is read back from the
            // Livewire property instead.
            await this.$wire.call('refreshQueue');
            this.queue = Array.isArray(this.$wire.queue) ? this.$wire.queue : this.queue;
            this._reconcileIndex();

            // Honours the shuffle and repeat settings.
            const next = this._nextInQueue();
            if (! next) return;
            // Wrap into a track summary shape for `load()`.
            //
            // `fromQueue: true` -- the track starts from 0, not
            // from its saved resume position.
            await this.load({
                id: next.id,
                slug: next.slug,
                title: next.title,
                artist: next.artist,
                duration_ms: next.duration_ms,
                cover_url: next.cover_url ?? null,
            }, { fromQueue: true });
        },

        // Turn shuffle on / off. The preference is remembered
        // across navigation and reloads.
        toggleShuffle() {
            this.shuffle = ! this.shuffle;

            try {
                localStorage.setItem(this.shuffleKey, this.shuffle ? '1' : '0');
            } catch (e) {
                // Private browsing / quota exceeded -- the
                // preference is a nicety, not a correctness
                // requirement, so we keep playing.
            }
        },

        // Cycle the repeat mode: off -> all -> one -> off.
        cycleRepeat() {
            this.repeat = this.repeat === 'off' ? 'all' : (this.repeat === 'all' ? 'one' : 'off');

            try {
                localStorage.setItem(this.repeatKey, this.repeat);
            } catch (e) {
                // Same rationale as _savePosition.
            }
        },

        // The track that should play next, honouring the
        // shuffle and repeat settings. Returns null when the
        // playback should stop.
        _nextInQueue() {
            // "Repeat one": the track that just finished plays
            // again -- there is nothing to pick from the queue.
            if (this.repeat === 'one') {
                return null;
            }

            if (this.shuffle) {
                // A random track from the queue, never the one
                // that is playing.
                const candidates = this.queue.filter((item) => item.id !== this.currentTrack?.id);

                if (candidates.length > 0) {
                    return candidates[Math.floor(Math.random() * candidates.length)];
                }

                // Only one track in the queue: with "repeat
                // all" it plays again, otherwise playback stops.
                return this.repeat === 'all' ? (this.queue[0] ?? null) : null;
            }

            const next = this.queue[this.currentIndex + 1];

            if (next) {
                return next;
            }

            // End of the queue: wrap around when the queue
            // repeats. The track that just finished is skipped,
            // so a one-track queue does not play the same track
            // twice in a row.
            if (this.repeat === 'all' && this.queue.length > 0) {
                const first = this.queue[0];

                if (first && first.id !== this.currentTrack?.id) {
                    return first;
                }

                return this.queue[1] ?? null;
            }

            return null;
        },

        // Move the playhead back to the beginning of the track
        // that is playing.
        //
        // The playback state is NOT touched: a paused track stays
        // paused, a playing track keeps playing (from 0). This is
        // the first half of the "previous" button.
        _seekToStart() {
            if (this.wavesurfer) {
                this.wavesurfer.setTime(0);
            }

            this.position = 0;
            this.progressPercent = 0;
            this._publishPosition();
        },

        // Restart the track that is playing (from the start).
        // Used by "repeat one" -- the track keeps playing.
        _restartCurrent() {
            if (! this.wavesurfer) return;

            this.wavesurfer.setTime(0);
            this.wavesurfer.play();
            this.position = 0;
            this._publishPosition();
        },

        async next() {
            if (this.currentIndex < 0) return;

            // Debounce: a flappy double-click would advance one
            // track, then immediately advance again. Short window
            // -- skipping through a queue must stay snappy.
            if (this._isActionLocked()) return;
            this._lockActions(TRANSPORT_DEBOUNCE_MS);

            // "Repeat one" ignores the queue: the same track
            // plays again.
            if (this.repeat === 'one') {
                this._restartCurrent();
                return;
            }

            const item = this._nextInQueue();
            if (! item) return;
            // `fromQueue: true` -- the next track starts from 0,
            // not from the position it was left at the last time.
            await this.load({
                id: item.id,
                slug: item.slug,
                title: item.title,
                artist: item.artist,
                duration_ms: item.duration_ms,
                cover_url: item.cover_url ?? null,
            }, { fromQueue: true });
        },

        async previous() {
            // TWO-STEP "PREVIOUS" BUTTON.
            //
            // The FIRST press sends the playhead back to the
            // beginning of the track that is playing; the SECOND
            // press goes to the previous track in the queue.
            //
            // The flag is what makes the second press different
            // from the first one -- without it, every press would
            // restart the track and the user could never go back.
            // It is reset in load(), so a new track starts the
            // two-step cycle over.
            // The RESTART press is not debounced: seeking the
            // playhead back to 0 twice is harmless, and the
            // two-step button must stay fast (a quick press pair
            // means "restart, then go back"). The GO-BACK press
            // (which loads the previous track) is debounced below.
            if (this._previousRestarted && this._isActionLocked()) return;
            if (! this._previousRestarted) {
                this._previousRestarted = true;
                this._seekToStart();

                return;
            }

            // The go-back branch loads a track: open the same
            // short window the other transport buttons use.
            this._lockActions(TRANSPORT_DEBOUNCE_MS);
            if (this.shuffle) {
                // A random other track from the queue.
                const candidates = this.queue.filter((item) => item.id !== this.currentTrack?.id);

                if (candidates.length > 0) {
                    const item = candidates[Math.floor(Math.random() * candidates.length)];
                    this._previousRestarted = false;
                    await this.load({
                        id: item.id,
                        slug: item.slug,
                        title: item.title,
                        artist: item.artist,
                        duration_ms: item.duration_ms,
                        cover_url: item.cover_url ?? null,
                    }, { fromQueue: true });

                    return;
                }
            }

            const item = this.queue[this.currentIndex - 1];

            if (! item) {
                // There is no previous track (the current one is
                // the first in the queue) -- restart it again
                // rather than doing nothing.
                this._seekToStart();

                return;
            }

            this._previousRestarted = false;
            // `fromQueue: true` -- the previous track starts from
            // 0 as well.
            await this.load({
                id: item.id,
                slug: item.slug,
                title: item.title,
                artist: item.artist,
                duration_ms: item.duration_ms,
                cover_url: item.cover_url ?? null,
            }, { fromQueue: true });
        },

        // ----------------------------------------------------------------
        // The queue panel's play button.
        //
        // The button sits ON the cover -- pressing the row's text does
        // not play anything. When the row IS the track that is
        // playing, the button pauses (and resumes) the music instead
        // of starting the track over.
        // ----------------------------------------------------------------
        onQueueItemPlay(trackId) {
            if (this.isCurrent(trackId)) {
                this.togglePlay();

                return;
            }

            // A different track: ask the server to play it. The
            // server dispatches the `track-selected` event with the
            // full payload (the player needs more than the id).
            //
            // The id is passed as a SCALAR, not wrapped in an array:
            // `$wire.call('method', [id])` would hand the method a
            // single ARRAY argument, which the
            // `playFromQueue(int $trackId)` signature rejects with a
            // TypeError.
            this.$wire.call('playFromQueue', trackId);
        },

        // ----------------------------------------------------------------
        // Drag & drop re-ordering of the queue panel.
        //
        // The rows are rendered by the server, so the drop does not
        // move anything on its own -- the new order is sent to the
        // server, which persists it and re-renders the list.
        //
        // Native HTML5 drag and drop is used (no library): the row is
        // the drag source, the row under the pointer is the drop
        // target, and the pointer's position inside the target
        // decides whether the item lands BEFORE or AFTER it.
        // ----------------------------------------------------------------
        onQueueDragStart(event, queueItemId) {
            if (queueItemId === null || queueItemId === undefined) {
                return;
            }

            this.queueDragId = queueItemId;
            this.queueDropTargetId = null;
            this.queueDropPosition = 'before';

            if (event.dataTransfer) {
                event.dataTransfer.effectAllowed = 'move';

                // Firefox refuses to start a drag without a payload.
                event.dataTransfer.setData('text/plain', String(queueItemId));
            }
        },

        onQueueDragOver(event, queueItemId) {
            if (this.queueDragId === null || this.queueDragId === queueItemId) {
                return;
            }

            // Allow the drop.
            event.preventDefault();

            if (event.dataTransfer) {
                event.dataTransfer.dropEffect = 'move';
            }

            // The pointer's half of the row decides whether the
            // dragged item lands before or after it.
            const rect = event.currentTarget.getBoundingClientRect();
            const offset = event.clientY - rect.top;

            this.queueDropTargetId = queueItemId;
            this.queueDropPosition = offset > rect.height / 2 ? 'after' : 'before';
        },

        onQueueDrop(event, queueItemId) {
            event.preventDefault();

            const from = this.queueDragId;
            const position = this.queueDropPosition;

            this.onQueueDragEnd();

            if (from === null || from === queueItemId) {
                return;
            }

            // The queue item ids, in their current order.
            const ids = (this.queue ?? []).map((item) => item.queue_item_id);
            const fromIndex = ids.indexOf(from);

            if (fromIndex === -1) {
                return;
            }

            // Take the dragged item out...
            ids.splice(fromIndex, 1);

            let targetIndex = ids.indexOf(queueItemId);

            if (targetIndex === -1) {
                return;
            }

            if (position === 'after') {
                targetIndex += 1;
            }

            // ...and drop it back in at its new place.
            ids.splice(targetIndex, 0, from);

            // Persist the new order on the server. The list is
            // re-rendered from the server's answer, so the rows move
            // with it.
            this.$wire.call('reorderQueue', ids);
        },

        onQueueDragEnd() {
            this.queueDragId = null;
            this.queueDropTargetId = null;
            this.queueDropPosition = 'before';
        },

        // Read the like state of the track that is playing. The
        // request is guarded: the track may have changed while it
        // was in flight.
        _syncLikeState() {
            const id = this.currentTrack?.id;

            if (! id) return;

            this.$wire.call('likeState', id).then((state) => {
                if (this.currentTrack?.id !== id) return;

                this.liked = Boolean(state?.liked);
                this.likesCount = Number(state?.count ?? 0);
            });
        },

        // Like / unlike the track that is playing.
        //
        // The heart fills (or empties) right away -- the server's
        // answer then corrects the optimistic state (and undoes it
        // for a guest, who cannot like anything).
        async toggleLike() {
            if (! this.currentTrack) return;

            const id = this.currentTrack.id;

            this.liked = ! this.liked;
            this.likesCount = Math.max(0, this.likesCount + (this.liked ? 1 : -1));

            const state = await this.$wire.call('toggleLike', id);

            if (this.currentTrack?.id !== id) return;

            this.liked = Boolean(state?.liked);
            this.likesCount = Number(state?.count ?? this.likesCount);
        },

        // Read the URL of the track page of the track that is
        // playing, so the title in the bar can link to it. The
        // request is guarded: the track may have changed while it
        // was in flight.
        _syncTrackUrl() {
            const id = this.currentTrack?.id;

            if (! id) return;

            this.$wire.call('trackUrl', id).then((url) => {
                if (this.currentTrack?.id !== id) return;

                this.trackUrl = url ? String(url) : null;
            });
        },

        // Read the follow state on the artist of the track that is
        // playing. The request is guarded: the track may have
        // changed while it was in flight.
        _syncArtistState() {
            const id = this.currentTrack?.id;

            if (! id) return;

            this.$wire.call('artistState', id).then((state) => {
                if (this.currentTrack?.id !== id) return;

                this.artistId = Number(state?.artist_id ?? 0);
                this.followingArtist = Boolean(state?.following);
                this.artistIsSelf = Boolean(state?.is_self);
                this.artistFollowersCount = Number(state?.followers_count ?? 0);
            });
        },

        // Follow / unfollow the artist of the track that is playing.
        //
        // The button flips right away -- the server's answer then
        // corrects the optimistic state (and undoes it for a guest,
        // who cannot follow anybody).
        async toggleArtistFollow() {
            if (! this.currentTrack || ! this.artistId) return;

            const id = this.currentTrack.id;

            this.followingArtist = ! this.followingArtist;
            this.artistFollowersCount = Math.max(
                0,
                this.artistFollowersCount + (this.followingArtist ? 1 : -1),
            );

            const state = await this.$wire.call('toggleArtistFollow', id);

            if (this.currentTrack?.id !== id) return;

            this.followingArtist = Boolean(state?.following);
            this.artistIsSelf = Boolean(state?.is_self);
            this.artistFollowersCount = Number(state?.followers_count ?? this.artistFollowersCount);
        },

        // -- Action debounce --------------------------------------

        // True while the window opened by the last user-initiated
        // action is still open.
        _isActionLocked() {
            return Date.now() < this._actionLockUntil;
        },

        // Opens the debounce window for `ms` more milliseconds.
        _lockActions(ms) {
            this._actionLockUntil = Date.now() + ms;
        },

        togglePlay() {
            // Debounce: swallow flappy double-clicks -- a
            // play/pause pair inside one load would flip the
            // queued-toggle parity counter twice and desync the
            // icon from the audio. The window is short (1s):
            // pausing must stay responsive.
            if (this._isActionLocked()) return;
            this._lockActions(TRANSPORT_DEBOUNCE_MS);
            if (this.wavesurfer) {
                // Only call playPause() if the
                // wavesurfer has actually finished
                // loading the audio. WaveSurfer 8's
                // playPause() is
                // `isPlaying() ? pause() : play()`,
                // and on a not-yet-loaded wavesurfer
                // `isPlaying()` returns `false` --
                // so playPause() would call play()
                // and START the track playing
                // instead of pausing it. That is
                // the "pause button doesn't work"
                // bug: the user clicks the pause
                // icon, the wavesurfer is mid-load,
                // playPause() is a no-op-then-play,
                // the audio kicks in, and the
                // wavesurfer's 'play' event then
                // fires after the autoPlay path
                // would have fired anyway, leaving
                // the user with no way to stop the
                // track from the card.
                //
                // We detect "loaded" via
                // getDuration(): it returns 0 (not
                // a finite number) until the
                // 'ready' event fires. Same
                // pattern as seekBy() below.
                const dur = this.wavesurfer.getDuration();
                if (Number.isFinite(dur) && dur > 0) {
                    this.wavesurfer.playPause();
                    return;
                }
            }
            // The wavesurfer isn't ready yet
            // (load() scheduled _setupWaveSurfer
            // via $nextTick and the audio is
            // still being fetched / decoded), or
            // it has been destroyed mid-load
            // (the .then() in _setupWaveSurfer
            // bails on isDestroyed). Without
            // this branch the click would be
            // silently lost -- the user sees
            // the pause icon (or play icon) on
            // the card briefly, clicks it, nothing
            // happens, the wavesurfer finishes
            // loading, autoPlay kicks in, and the
            // track plays even though the user
            // wanted pause. This is the
            // "play/pause works sometimes but
            // sometimes does not" bug.
            //
            // Queue the toggle by incrementing
            // the parity counter. The wavesurfer
            // 'ready' handler reads the counter
            // and either honours autoPlay (even
            // count -- net user intent was
            // "playing") or suppresses it (odd
            // count -- net intent was "paused").
            // Incrementing the counter rather
            // than setting a boolean matters for
            // the "play, pause, play" sequence:
            // two toggles should leave the track
            // playing, not paused.
            this._pendingToggleCount += 1;
        },

        seekBy(seconds) {
            if (! this.wavesurfer) return;
            const dur = this.wavesurfer.getDuration();
            if (! Number.isFinite(dur) || dur <= 0) return;
            const current = this.wavesurfer.getCurrentTime();
            const next = Math.min(dur, Math.max(0, current + seconds));
            this.wavesurfer.setTime(next);
        },

        // Seek to an absolute position expressed in milliseconds.
        // Public so other Alpine components (the comment-row
        // timestamp pill) can drive it via a window event. Clamps
        // to [0, duration] so callers can't crash wavesurfer by
        // passing an out-of-range value. Starts playback if we
        // were paused — the user just clicked a comment that
        // says "2:42", they expect to hear from there.
        _seekToMs(positionMs) {
            if (! this.wavesurfer) return;
            const dur = this.wavesurfer.getDuration();
            if (! Number.isFinite(dur) || dur <= 0) return;
            const target = Math.max(0, Math.min(dur, positionMs / 1000));
            this.wavesurfer.setTime(target);
            if (this.wavesurfer.paused) {
                this.wavesurfer.play();
            }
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

        // The queue panel's Flux modal, as a DOM node.
        //
        // There is exactly ONE global player per page, and the
        // modal carries `data-modal="queue-modal"`, so the lookup
        // goes through the document (the panel may be rendered
        // outside `this.$root` when the layout mounts it).
        _queueDialog() {
            return document.querySelector('dialog[data-modal="queue-modal"]');
        },

        // Close the queue panel on the CLIENT, synchronously.
        //
        // Flux's modal watches the `<dialog>`'s `open` attribute:
        // `close()` makes it drop the state, unlock the page
        // scroll and dispatch `input` / `change` (which is what
        // `wire:model` listens to), so the client half of the
        // close needs no Livewire round trip.
        _closeQueueModal() {
            const dialog = this._queueDialog();

            if (dialog && dialog.open) {
                dialog.close();
            }
        },

        // The "open the track" link of a queue row.
        //
        // THE BUG THIS PREVENTS: navigating with `wire:navigate`
        // FROM INSIDE the open modal. The player is `@persist`ed,
        // so Livewire's swap MOVES the panel's `<dialog>` to the
        // new page -- and an open native dialog that is moved in
        // the DOM drops out of the top layer (it stops being
        // modal) while Flux's state still says "open". The result
        // is a panel that can never be opened again: the next
        // "Queue" click sets `showQueue` to a value the server
        // already holds, so nothing changes and nothing opens.
        //
        // So the modal is closed FIRST -- on the client right
        // away, and on the SERVER before the navigation starts,
        // so `showQueue` is really `false` on the other side --
        // and only then does the in-app navigation run. The music
        // keeps playing (the player is persisted) and the panel
        // stays usable afterwards.
        openTrackFromQueue(event) {
            if (! event) return;

            // A modified click (new tab / new window / download)
            // is the BROWSER's business: leave the panel open and
            // let the anchor do its native job.
            const plainLeftClick = event.button === 0
                && ! event.metaKey && ! event.ctrlKey && ! event.shiftKey && ! event.altKey;

            const link = event.currentTarget;
            const url = link ? link.getAttribute('href') : null;

            if (! plainLeftClick || ! url) return;

            event.preventDefault();

            // 1. the client half, synchronously -- the panel
            //    disappears before anything is swapped;
            this._closeQueueModal();

            // 2. the server half, then the navigation. The state
            //    has to be false BEFORE the swap, otherwise the
            //    persisted component would carry `showQueue: true`
            //    into the new page and the panel could not be
            //    opened again.
            const navigate = () => {
                if (window.Livewire && typeof window.Livewire.navigate === 'function') {
                    window.Livewire.navigate(url);
                } else {
                    window.location.href = url;
                }
            };

            if (this.$wire && typeof this.$wire.set === 'function') {
                Promise.resolve(this.$wire.set('showQueue', false))
                    // A failed round trip must never strand the
                    // click: the panel is already closed on the
                    // client, so navigate anyway.
                    .catch(() => {})
                    .then(navigate);
            } else {
                navigate();
            }
        },
    }));
}
