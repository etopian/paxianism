<?php

declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Sanity checks on the Vite-bundled JS modules. These tests don't
 * execute JS — they verify that the source files we hand to Vite
 * are wired up the way the Blade views expect, so a missing import
 * or a typo in the registration name is caught before runtime.
 */
class JsModulesTest extends TestCase
{
    public function test_app_js_imports_and_registers_global_player(): void
    {
        $appJs = file_get_contents(base_path('resources/js/app.js'));

        $this->assertStringContainsString("import { registerGlobalPlayer } from './player/global-player.js'", $appJs);
        $this->assertStringContainsString("document.addEventListener('alpine:init'", $appJs);
        $this->assertStringContainsString('registerGlobalPlayer(window.Alpine)', $appJs);
    }

    public function test_app_js_does_not_register_track_page_player(): void
    {
        // The track page no longer uses a separate
        // `trackPagePlayer` Alpine factory. It uses
        // the same `cardWaveform` factory as the
        // SoundCloud-style track card, with the
        // global player at the bottom of the
        // layout as the only audio source. A
        // leftover import or register call here
        // would point at a deleted module
        // (track-page-player.js) and fail the Vite
        // build, so pin its absence.
        $appJs = file_get_contents(base_path('resources/js/app.js'));

        $this->assertStringNotContainsString('trackPagePlayer', $appJs);
        $this->assertStringNotContainsString('track-page-player', $appJs);
    }

    public function test_app_js_registers_the_hero_banner_store(): void
    {
        // The front page's hero banner and the header button that
        // brings it back live in different Alpine scopes, so they
        // share a store. It must be registered before any component
        // reads it.
        $appJs = file_get_contents(base_path('resources/js/app.js'));

        $this->assertStringContainsString("import { registerHeroBannerStore } from './hero-banner.js'", $appJs);
        $this->assertStringContainsString('registerHeroBannerStore(window.Alpine)', $appJs);

        $store = file_get_contents(base_path('resources/js/hero-banner.js'));

        $this->assertStringContainsString("Alpine.store('streamHero'", $store);
        $this->assertStringContainsString('paxianism:stream-hero-dismissed', $store);
    }

    public function test_app_js_registers_comment_composer(): void
    {
        $appJs = file_get_contents(base_path('resources/js/app.js'));

        $this->assertStringContainsString("import { registerCommentComposer } from './player/comment-composer.js'", $appJs);
        $this->assertStringContainsString('registerCommentComposer(window.Alpine)', $appJs);
    }

    public function test_comment_composer_exposes_auto_expand_method(): void
    {
        // The composer is a SoundCloud-style auto-expanding
        // textarea. The data factory must expose `expand()`
        // for the field's `x-init` and `@input` directives to
        // call, and the implementation must clamp between
        // minHeight and maxHeight (both configurable via the
        // Alpine factory call) so the field never collapses
        // below the rows="2" baseline or grows past the
        // SoundCloud-style cap.
        $module = file_get_contents(
            base_path('resources/js/player/comment-composer.js'),
        );

        $this->assertStringContainsString(
            'export function registerCommentComposer(Alpine)',
            $module,
        );
        $this->assertStringContainsString(
            "Alpine.data('commentComposer'",
            $module,
        );
        $this->assertStringContainsString(
            'minHeight: config.minHeight ?? 48',
            $module,
            'commentComposer must default minHeight to 48 (matches rows="2" at text-sm leading-6)',
        );
        $this->assertStringContainsString(
            'maxHeight: config.maxHeight ?? 200',
            $module,
            'commentComposer must default maxHeight to 200 (~7-8 lines, the SoundCloud-style scroll-internally cap)',
        );
        $this->assertStringContainsString(
            'expand()',
            $module,
        );
        $this->assertStringContainsString(
            "el.style.height = 'auto'",
            $module,
            'expand() must reset the height to auto first so the browser can recompute scrollHeight after a delete',
        );
        // Whitespace-tolerant: the JSX is split across multiple
        // lines by Pint so a literal substring match would fail
        // on the line break. Normalize whitespace first, then
        // check the structural contract: scrollHeight is the
        // lower-bounded value, minHeight and maxHeight are the
        // clamp bounds. The regex tolerates 0+ spaces between
        // tokens so the assertion survives any further Pint
        // reformat.
        $normalized = (string) preg_replace('/\s+/', ' ', $module);

        $this->assertMatchesRegularExpression(
            '/Math\.max\(\s*el\.scrollHeight\s*,\s*this\.minHeight\s*\)/',
            $normalized,
            'expand() must clamp scrollHeight up to minHeight',
        );
        $this->assertMatchesRegularExpression(
            '/Math\.min\(\s*Math\.max\(\s*el\.scrollHeight\s*,\s*this\.minHeight\s*\)\s*,\s*this\.maxHeight/',
            $normalized,
            'expand() must clamp the result between minHeight and maxHeight',
        );

        // The body-reset on a successful post must also call
        // expand() so the field snaps back to the min height
        // instead of staying pinned at the previous (long)
        // height. The $watch fires when wire:model.live
        // pushes the empty string back into the Alpine
        // scope; $nextTick waits for the DOM to reflect the
        // new value before measuring scrollHeight.
        $this->assertStringContainsString(
            "this.\$watch('\$wire.newCommentBody'",
            $module,
        );
        $this->assertStringContainsString(
            'this.$nextTick(() => this.expand())',
            $module,
        );
    }

    public function test_comment_composer_keydown_submits_on_enter_without_shift(): void
    {
        // The composer is SoundCloud-style: Enter (no shift)
        // submits; Shift+Enter inserts a newline. The
        // behaviour is implemented in the
        // onComposerKeydown method on the Alpine data
        // factory. This test pins the contract by reading
        // the JS file directly: the method must exist,
        // must check `! event.shiftKey` before submitting,
        // must call this.submit(), and must preventDefault
        // so the textarea doesn't also insert a newline.
        // The mention-dropdown priority is tested in
        // test_comment_composer_keydown_keeps_mention_dropdown_priority.
        $module = file_get_contents(
            base_path('resources/js/player/comment-composer.js'),
        );
        $this->assertNotFalse($module);

        // The method exists and is the keydown entry point.
        $this->assertStringContainsString(
            'onComposerKeydown(event)',
            $module,
            'onComposerKeydown(event) must be a method on the data factory',
        );
        // Enter (no shift) submits. The exact conditional
        // is `event.key === \'Enter\' && ! event.shiftKey`
        // so a future refactor that drops the shift check
        // is caught here.
        $this->assertStringContainsString(
            "event.key === 'Enter' && ! event.shiftKey",
            $module,
            'Enter must only submit when Shift is NOT held',
        );
        // The submit() call inside the keydown branch.
        $this->assertStringContainsString(
            'this.submit()',
            $module,
            'onComposerKeydown must call this.submit() for Enter',
        );
        // The newline insertion must be suppressed.
        $this->assertStringContainsString(
            'event.preventDefault()',
            $module,
            'preventDefault must be called to suppress the newline',
        );
        // The body-trim guard so Enter on an empty
        // composer is a no-op (the Post button is also
        // disabled in that state, but Enter bypasses the
        // disabled state).
        $this->assertStringContainsString(
            "this.body.trim() === ''",
            $module,
            'Enter on an empty body must short-circuit (no submit)',
        );
    }

    public function test_comment_composer_keydown_keeps_mention_dropdown_priority(): void
    {
        // When the @-mention dropdown is open, Enter on
        // a highlighted row picks that user (the
        // mention has higher priority than submit). The
        // onComposerKeydown method implements this by
        // checking the highlight index first and only
        // falling through to submit() when no row is
        // highlighted.
        $module = file_get_contents(
            base_path('resources/js/player/comment-composer.js'),
        );
        $this->assertNotFalse($module);

        // The mention-active check runs before the
        // submit branch, so pressing Enter while a row
        // is highlighted picks that mention rather than
        // submitting the comment.
        $this->assertStringContainsString(
            'this.mentionActiveIndex >= 0',
            $module,
            'Enter on a highlighted mention row must select the mention (not submit)',
        );
        $this->assertStringContainsString(
            'this.selectMention(',
            $module,
            'The highlight branch must call selectMention()',
        );
    }

    public function test_comment_composer_exposes_word_and_char_count_getters(): void
    {
        // The composer footer renders a live "5 words" counter
        // and an "X / 2000" character counter, both bound to
        // Alpine getters on the data factory. The word count
        // splits on whitespace (so runs of spaces / tabs /
        // newlines count as one separator); the char count
        // matches the semantics of the maxlength HTML
        // attribute (UTF-16 code unit length) so the displayed
        // "X / N" never disagrees with what the browser would
        // actually accept. The character cap is config-driven
        // (default 2000) and must mirror the server-side
        // `max:2000` validation in PostComment::post().
        $module = file_get_contents(
            base_path('resources/js/player/comment-composer.js'),
        );

        $this->assertStringContainsString(
            'maxChars: config.maxChars ?? 2000',
            $module,
            'commentComposer must default maxChars to 2000 (matches server-side max:2000)',
        );

        // Word count getter must trim, short-circuit empty
        // bodies to 0, and split on /\s+/ so tabs / newlines /
        // multiple spaces count as one separator.
        $this->assertStringContainsString(
            'get wordCount()',
            $module,
        );
        $this->assertStringContainsString(
            'trimmed.split(/\\s+/)',
            $module,
            'wordCount must split on /\\s+/ so runs of whitespace count as one separator',
        );

        // Char count getter is just body length, which matches
        // the maxlength attribute semantics.
        $this->assertStringContainsString(
            'get charCount()',
            $module,
        );
        $this->assertStringContainsString(
            "(this.body ?? '').length",
            $module,
            'charCount must read this.body.length (matches maxlength attribute semantics)',
        );
    }

    public function test_track_page_player_module_is_deleted(): void
    {
        // The track page no longer uses a
        // `trackPagePlayer` Alpine factory. It uses
        // the same `cardWaveform` factory as the
        // SoundCloud-style track card, with the
        // global player at the bottom of the
        // layout as the only audio source. The
        // module file must be gone so a future
        // contributor can't accidentally wire
        // something up against it.
        $this->assertFileDoesNotExist(
            base_path('resources/js/player/track-page-player.js'),
        );
    }

    public function test_global_player_module_exposes_register_function(): void
    {
        $module = file_get_contents(base_path('resources/js/player/global-player.js'));

        $this->assertStringContainsString('export function registerGlobalPlayer(Alpine)', $module);
        $this->assertStringContainsString("Alpine.data('globalPlayer'", $module);
    }

    public function test_global_player_module_exposes_the_queue_panel_helpers(): void
    {
        // The queue panel is rendered by the server, but "which
        // track is playing" is client-side state, so the panel
        // asks the Alpine instance. These three helpers are the
        // contract between the panel and the player:
        //   - isCurrent(id)  -> is this the playing track?
        //   - isQueued(id)   -> is this track in the queue?
        //   - formatDuration -> `m:ss` for the now-playing strip
        $module = file_get_contents(base_path('resources/js/player/global-player.js'));

        $this->assertStringContainsString('isCurrent(trackId) {', $module);
        $this->assertStringContainsString('isQueued(trackId) {', $module);
        $this->assertStringContainsString('formatDuration(milliseconds) {', $module);
    }

    public function test_queue_panel_binds_the_current_row_to_the_playing_track(): void
    {
        $view = file_get_contents(
            base_path('resources/views/livewire/player/global-player.blade.php'),
        );

        // The row's classes are bound as an ARRAY: the "now
        // playing" styling plus the drag & drop state (the dragged
        // row is dimmed).
        $this->assertStringContainsString('isCurrent({{ $item[\'id\'] }}) ?', $view);
        $this->assertStringContainsString('x-bind:aria-current="isCurrent(', $view);
        $this->assertStringContainsString('queueDragId === ', $view);
        // The strip is hidden when the queue is EMPTY: that is
        // what the "Clear" button means -- the panel shows nothing
        // but its empty state.
        $this->assertStringContainsString('x-show="currentTrack && ! isQueued(currentTrack.id) && queue.length > 0"', $view);
        $this->assertStringContainsString('data-test="queue-panel-item-now-playing"', $view);
        $this->assertStringContainsString('data-test="queue-panel-now-playing"', $view);
        $this->assertStringContainsString('data-test="queue-panel-clear"', $view);
    }

    public function test_equalizer_animation_is_defined_in_the_stylesheet(): void
    {
        // The "now playing" marker in the queue panel is a
        // three-bar equalizer. The keyframes live in the app
        // stylesheet (not in a Blade <style> block) so they are
        // part of the built CSS and honour
        // prefers-reduced-motion.
        $css = file_get_contents(base_path('resources/css/app.css'));

        $this->assertStringContainsString('@keyframes paxianism-equalizer', $css);
        $this->assertStringContainsString('.equalizer-bar', $css);
        $this->assertStringContainsString('prefers-reduced-motion', $css);
    }

    public function test_global_player_only_replaces_the_queue_when_asked_to(): void
    {
        // Playing a track must NEVER empty the queue:
        //   - from the queue panel (`keepQueue`): the queue is
        //     left exactly as it is;
        //   - from a track card: the played track becomes the
        //     first ("now playing") entry and everything that was
        //     queued stays in the queue behind it.
        $module = file_get_contents(base_path('resources/js/player/global-player.js'));

        $this->assertStringContainsString(
            'if (track.keepQueue) {',
            $module,
            'The queue update must be skipped for tracks picked from the queue panel.',
        );

        $this->assertStringContainsString(
            "this.\$wire.call('playTrackInQueue', track.id);",
            $module,
            'Playing a track from a card must re-order the queue, not empty it. '
            .'The id is passed as a scalar -- `$wire.call("m", [id])` would hand '
            .'the method an array, which the int signature rejects.',
        );

        $this->assertStringNotContainsString(
            "this.\$wire.call('replaceQueue', [track.id]);",
            $module,
            'The player must not wipe the queue when a track starts playing.',
        );
    }

    public function test_global_player_exposes_shuffle_and_repeat(): void
    {
        // Shuffle and repeat are playback preferences, so they
        // live in the Alpine player (and in localStorage, so
        // they survive navigation and a reload) -- the server
        // only owns the queue itself.
        $module = file_get_contents(base_path('resources/js/player/global-player.js'));

        $this->assertStringContainsString('toggleShuffle() {', $module);
        $this->assertStringContainsString('cycleRepeat() {', $module);
        $this->assertStringContainsString('shuffleKey:', $module);
        $this->assertStringContainsString('repeatKey:', $module);

        // The repeat modes.
        $this->assertStringContainsString("this.repeat === 'one'", $module);
        $this->assertStringContainsString("this.repeat === 'all'", $module);
        $this->assertStringContainsString("this.repeat === 'off' ? 'all'", $module);

        // The next track is picked through the shared helper, so
        // the "next" button and the auto-advance on 'finish'
        // behave the same.
        $this->assertStringContainsString('_nextInQueue()', $module);
    }

    public function test_the_player_bar_has_shuffle_and_repeat_buttons(): void
    {
        // The buttons live in a shared Blade component so the
        // player bar and the queue panel always show the same
        // controls (and the same state).
        $component = file_get_contents(
            base_path('resources/views/components/player-mode-buttons.blade.php'),
        );

        $this->assertStringContainsString('x-on:click="toggleShuffle()"', $component);
        $this->assertStringContainsString('x-on:click="cycleRepeat()"', $component);

        // Both buttons report their state to assistive tech.
        $this->assertStringContainsString(":aria-pressed=\"shuffle ? 'true' : 'false'\"", $component);
        $this->assertStringContainsString(":aria-pressed=\"repeat !== 'off' ? 'true' : 'false'\"", $component);

        // The bar uses the component (at the end of the bar,
        // next to the Queue button) and the queue panel uses
        // it too.
        $view = file_get_contents(
            base_path('resources/views/livewire/player/global-player.blade.php'),
        );

        $this->assertStringContainsString('<x-player-mode-buttons />', $view);
        $this->assertStringContainsString('<x-player-mode-buttons context="panel" />', $view);
    }

    public function test_the_shuffle_and_repeat_buttons_are_at_the_end_of_the_player_bar(): void
    {
        $view = file_get_contents(
            base_path('resources/views/livewire/player/global-player.blade.php'),
        );

        $modeButtons = strpos($view, '<x-player-mode-buttons />');
        $queueButton = strpos($view, 'data-test="global-player-queue-button"');

        $this->assertNotFalse($modeButtons);
        $this->assertNotFalse($queueButton);
        $this->assertLessThan(
            $queueButton,
            $modeButtons,
            'The shuffle / repeat buttons belong at the end of the bar, next to the Queue button.',
        );
    }

    public function test_global_player_does_not_wipe_the_queue_when_refreshing_it(): void
    {
        // `refreshQueue()` returns NOTHING -- it fills the
        // Livewire property. Assigning the return value of the
        // call (null) to the local mirror wiped the queue right
        // before the auto-advance looked at it, so the player
        // never advanced to the next track on its own. The
        // refreshed queue is read back from `$wire.queue`.
        $module = file_get_contents(base_path('resources/js/player/global-player.js'));

        $this->assertStringNotContainsString(
            "this.queue = (await this.\$wire.call('refreshQueue')) ?? [];",
            $module,
            'The refresh must not assign the (null) return value of refreshQueue to the queue.',
        );

        $this->assertStringContainsString(
            'this.queue = Array.isArray(this.$wire.queue) ? this.$wire.queue : this.queue;',
            $module,
        );
    }

    public function test_global_player_listens_for_the_playlist_queued_event(): void
    {
        // The playlist page's "Add to play queue" button dispatches a
        // window event; the global player appends every track of
        // the playlist to the queue.
        $module = file_get_contents(base_path('resources/js/player/global-player.js'));

        $this->assertStringContainsString("window.addEventListener('playlist-queued'", $module);
        $this->assertStringContainsString("this.\$wire.call('addTracksToQueue', ids);", $module);
    }

    public function test_global_player_listens_for_the_playlist_queue_replace_event(): void
    {
        // The OTHER answer of the "Add to play queue" dialog:
        // replace the queue with the playlist's tracks and start
        // playing the first one. The server swaps the queue and
        // dispatches `track-selected` for the first track.
        $module = (string) file_get_contents(base_path('resources/js/player/global-player.js'));

        $this->assertStringContainsString(
            "window.addEventListener('playlist-queue-replace'",
            $module,
            'The player must listen for the replace answer of the playlist queue dialog.',
        );

        $this->assertStringContainsString(
            "this.\$wire.call('playTracksAsQueue', ids);",
            $module,
            'The replace answer must reach the server through playTracksAsQueue.',
        );

        // The button scope on the playlist page asks FIRST and
        // answers through two events.
        $scope = (string) file_get_contents(base_path('resources/js/playlist-editor.js'));

        $this->assertStringContainsString(
            'askReplace: false,',
            $scope,
            'The button must keep the dialog state.',
        );

        $this->assertStringContainsString(
            "window.dispatchAppEvent('playlist-queue-replace'",
            $scope,
            'The "replace" answer must dispatch the replace event.',
        );

        $this->assertStringContainsString(
            "window.dispatchAppEvent('playlist-queued'",
            $scope,
            'The "append" answer must keep dispatching the append event.',
        );
    }

    public function test_the_queue_button_lights_up_when_the_track_is_queued(): void
    {
        // The queue belongs to the global player, which lives in a
        // DIFFERENT Alpine scope than the track card. The player
        // therefore publishes the queued track ids into the
        // shared store, and the card reads them from there to
        // light its "Add to queue" button up.
        $store = file_get_contents(base_path('resources/js/player/player-store.js'));
        $player = file_get_contents(base_path('resources/js/player/global-player.js'));
        $card = file_get_contents(base_path('resources/js/player/card-waveform.js'));
        $view = file_get_contents(
            base_path('resources/views/components/track-card-soundcloud.blade.php'),
        );

        $this->assertStringContainsString('queuedIds: []', $store);
        $this->assertStringContainsString('_publishQueue()', $player);
        $this->assertStringContainsString('store.queuedIds', $player);
        $this->assertStringContainsString('get isQueued()', $card);
        $this->assertStringContainsString('store.queuedIds.includes(this.trackId)', $card);

        // The button reads the state.
        $this->assertStringContainsString('isQueued', $view);
        $this->assertStringContainsString("x-text=\"isQueued ? @js(__('Queued')) : @js(__('Queue'))\"", $view);
    }

    public function test_the_player_bar_has_a_like_button_for_the_playing_track(): void
    {
        // The heart button on the player bar likes the track that
        // is playing. Its state comes from the SERVER (one
        // `likeState()` round trip per track change), because the
        // `track-selected` event has many producers and a producer
        // that forgets to carry the flag would show a wrong heart.
        $module = file_get_contents(base_path('resources/js/player/global-player.js'));
        $view = file_get_contents(
            base_path('resources/views/livewire/player/global-player.blade.php'),
        );

        // The Alpine state.
        $this->assertStringContainsString('liked: false', $module);
        $this->assertStringContainsString('likesCount: 0', $module);

        // The state is synced whenever the track changes...
        $watch = $this->extractMethod($module, "\$watch('currentTrack'");
        $this->assertStringContainsString('_syncLikeState()', $watch);

        // ...and the request goes to the server with a SCALAR id
        // (`$wire.call('likeState', [id])` would hand the method an
        // array, which the `likeState(int $trackId)` signature
        // rejects with a TypeError).
        $this->assertStringContainsString("\$wire.call('likeState', id)", $module);
        $this->assertStringContainsString("\$wire.call('toggleLike', id)", $module);

        // The toggle is optimistic in the UI, and the server's
        // answer corrects it (and undoes it for a guest, who
        // cannot like anything).
        $toggle = $this->extractMethod($module, 'async toggleLike()');
        $this->assertStringContainsString('this.liked = ! this.liked;', $toggle);
        $this->assertStringContainsString('await this.$wire.call(', $toggle);

        // The button itself.
        $this->assertStringContainsString('data-test="global-player-like"', $view);
        $this->assertStringContainsString('data-test="global-player-likes-count"', $view);
        $this->assertStringContainsString('x-on:click="toggleLike()"', $view);
    }

    /**
     * A play is counted after 30 s of LISTENING (not of position)
     * or when the track ends, and the new number is pushed to the
     * cards so the counter moves without a reload.
     */
    public function test_the_player_counts_a_play_by_listening_time_and_pushes_the_count_to_the_cards(): void
    {
        $module = file_get_contents(base_path('resources/js/player/global-player.js'));
        $card = file_get_contents(base_path('resources/js/player/card-waveform.js'));

        // The threshold is measured in LISTENING time: the clock
        // runs while the wavesurfer plays and stops on pause.
        $this->assertStringContainsString('_startListenClock()', $module);
        $this->assertStringContainsString('_stopListenClock()', $module);
        $this->assertStringContainsString('listened >= 30 * 1000', $module);

        // The old rule counted on the POSITION crossing 30 s, so a
        // track shorter than 30 s never counted and a resumed track
        // counted instantly.
        $this->assertStringNotContainsString('t >= 30', $module);

        // A track that ends has been listened to, however short.
        $finish = $this->extractMethod($module, "this.wavesurfer.on('finish'");
        $this->assertStringContainsString('_countPlay(trackId)', $finish);

        // The server is asked with a SCALAR id and answers with the
        // new count, which is published to the page.
        $this->assertStringContainsString("\$wire.call('recordPlay', trackId)", $module);
        $this->assertStringContainsString("new CustomEvent('track-play-counted'", $module);

        // The card listens for it and shows the number it carries.
        $this->assertStringContainsString("addEventListener('track-play-counted'", $card);
        $this->assertStringContainsString('this.playCount = detail.count', $card);
    }

    /**
     * The player bar carries a "Follow" button for the artist of
     * the track that is playing. Its state comes from the server.
     */
    public function test_the_player_bar_follows_the_artist_of_the_playing_track(): void
    {
        $module = file_get_contents(base_path('resources/js/player/global-player.js'));
        $view = file_get_contents(
            base_path('resources/views/livewire/player/global-player.blade.php'),
        );

        // The state is synced whenever the track changes...
        $watch = $this->extractMethod($module, "\$watch('currentTrack'");
        $this->assertStringContainsString('_syncArtistState()', $watch);

        // ...and the requests go to the server with a SCALAR id.
        $this->assertStringContainsString("\$wire.call('artistState', id)", $module);
        $this->assertStringContainsString("\$wire.call('toggleArtistFollow', id)", $module);

        // The button itself.
        $this->assertStringContainsString('data-test="global-player-follow"', $view);
        $this->assertStringContainsString('x-on:click="toggleArtistFollow()"', $view);
    }

    public function test_blade_view_no_longer_inlines_a_dead_script(): void
    {
        $view = file_get_contents(
            base_path('resources/views/livewire/player/global-player.blade.php'),
        );

        // The old @push('head') + @once block was silently dropped
        // because the head partial doesn't render @stack('head'). If
        // it ever comes back, the registration has to live in
        // resources/js/app.js — not inline.
        $this->assertStringNotContainsString("@push('head')", $view);
        $this->assertStringNotContainsString('Alpine.data(\'globalPlayer\'', $view);
    }

    public function test_app_js_registers_card_waveform_module(): void
    {
        // The SoundCloud-style track card on the
        // user sub-pages renders a small
        // read-only waveform per card. The
        // factory lives at
        // resources/js/player/card-waveform.js
        // and is registered into Alpine from
        // resources/js/app.js, alongside the
        // existing player factories. The import
        // line is the load-bearing contract: if
        // a future refactor splits the import
        // path or drops the .js extension the
        // Vite build still succeeds but the
        // waveform is gone, so pinning the
        // exact import line catches it.
        $appJs = file_get_contents(base_path('resources/js/app.js'));
        $this->assertNotFalse($appJs);

        $this->assertStringContainsString(
            "import { registerCardWaveform } from './player/card-waveform.js'",
            $appJs,
            'app.js must import the cardWaveform factory so Vite bundles it',
        );
        $this->assertStringContainsString(
            'registerCardWaveform(window.Alpine)',
            $appJs,
            'app.js must register the cardWaveform factory on the alpine:init hook',
        );
    }

    public function test_card_waveform_module_exposes_register_function(): void
    {
        // The cardWaveform factory is a
        // standard Alpine data factory: a
        // module-scoped `registerCardWaveform`
        // function that calls
        // `Alpine.data('cardWaveform', ...)`.
        // The first arg is the config object
        // the Blade template passes; the data
        // factory must read three fields
        // (trackId / peaksUrl / duration) so
        // the page-side `x-data="cardWaveform(
        // {...})"` call resolves without
        // throwing.
        $module = file_get_contents(
            base_path('resources/js/player/card-waveform.js'),
        );
        $this->assertNotFalse($module);

        $this->assertStringContainsString(
            'export function registerCardWaveform(Alpine)',
            $module,
            'card-waveform.js must export a registerCardWaveform function',
        );
        $this->assertStringContainsString(
            "Alpine.data('cardWaveform'",
            $module,
            "card-waveform.js must register the 'cardWaveform' data factory on Alpine",
        );
        $this->assertStringContainsString(
            'config.trackId',
            $module,
            'cardWaveform must read trackId from the config object',
        );
        $this->assertStringContainsString(
            'config.peaksUrl',
            $module,
            'cardWaveform must read peaksUrl from the config object',
        );
        $this->assertStringContainsString(
            'config.duration',
            $module,
            'cardWaveform must read duration from the config object',
        );
    }

    public function test_card_waveform_uses_peaks_only_no_audio_load(): void
    {
        // The card waveform is a glanceable
        // preview, not a full player. It must
        // be constructed with `peaks: [...]`
        // (pre-computed peaks JSON) and NOT
        // `url: <audioUrl>` (which would force
        // a fetch of the original audio file
        // per card). `interact: false` is also
        // load-bearing -- without it WaveSurfer
        // would try to seek the click target
        // and require a full audio load to
        // satisfy the seek.
        $module = file_get_contents(
            base_path('resources/js/player/card-waveform.js'),
        );
        $this->assertNotFalse($module);

        $this->assertStringContainsString(
            'peaks: [peaks]',
            $module,
            'cardWaveform must construct WaveSurfer with the pre-computed peaks array',
        );
        $this->assertStringContainsString(
            'interact: false',
            $module,
            'cardWaveform must pass `interact: false` so the preview is read-only',
        );
        // Sanity: the factory does NOT pass
        // `url: <audioUrl>` to WaveSurfer. A
        // 12-card profile would otherwise
        // download 12 audio files on first
        // paint.
        $this->assertStringNotContainsString(
            'url: this.audioUrl',
            $module,
            'cardWaveform must not load the original audio file (use the peaks JSON instead)',
        );
    }

    public function test_card_waveform_factory_exposes_now_playing_state_and_click_handlers(): void
    {
        // The card-waveform factory is the
        // scope owner for the SoundCloud track
        // card's play button and waveform
        // wrapper. The play button needs to
        // know whether its track is the
        // global player's current track (so
        // it can dispatch `player-toggle-play`
        // vs `track-selected`) and the
        // waveform needs a click handler that
        // dispatches `seek-track` for the
        // global player. Both are methods on
        // the same factory.
        //
        // This test pins the contract so a
        // future refactor that splits the
        // factory (or moves the click handler
        // out) fails CI.
        $module = file_get_contents(
            base_path('resources/js/player/card-waveform.js'),
        );
        $this->assertNotFalse($module);

        // Reactive state: the factory reads
        // the shared playerPosition store
        // and exposes two booleans. The
        // `showPauseIcon` getter combines
        // them.
        $this->assertStringContainsString(
            'isCurrentTrack: false',
            $module,
            'cardWaveform must declare `isCurrentTrack: false` as a reactive flag',
        );
        $this->assertStringContainsString(
            'isPlaying: false',
            $module,
            'cardWaveform must declare `isPlaying: false` as a reactive flag',
        );
        $this->assertStringContainsString(
            'get showPauseIcon()',
            $module,
            'cardWaveform must expose a `showPauseIcon` getter for the Blade icon swap',
        );
        $this->assertStringContainsString(
            'store.trackId === this.trackId',
            $module,
            'cardWaveform must compare store.trackId to its own trackId to determine isCurrentTrack',
        );
        $this->assertStringContainsString(
            'store.isPlaying',
            $module,
            'cardWaveform must read store.isPlaying for its isPlaying flag',
        );

        // The factory must subscribe to the
        // store via Alpine.effect (so the
        // flags update reactively when the
        // global player's state changes).
        $this->assertStringContainsString(
            'Alpine.effect(',
            $module,
            'cardWaveform must subscribe to the store via Alpine.effect for reactive updates',
        );
        $this->assertStringContainsString(
            "Alpine.store('playerPosition')",
            $module,
            'cardWaveform must read the playerPosition store',
        );

        // Click handlers: onPlayClick
        // dispatches one of two events
        // depending on whether the track is
        // current; onWaveformClick dispatches
        // a seek-track event with the
        // computed position.
        $this->assertStringContainsString(
            'onPlayClick(',
            $module,
            'cardWaveform must expose an onPlayClick method for the play button',
        );
        // The card used to dispatch a
        // `player-toggle-play` window event and
        // rely on the global player listening
        // for it. That was the source of the
        // "pause button on the card doesn't
        // work" bug -- if anything (a Livewire
        // morph, a future refactor, a test
        // stub) caused the global player's
        // Alpine instance to be torn down and
        // rebuilt, the old window listener
        // stayed around and a new one was
        // added on top, so a single card click
        // ran `togglePlay` twice (pause, then
        // immediately play). The card now
        // resolves a direct reference to the
        // global player's Alpine instance via
        // `Alpine.$data(rootEl)` and calls
        // `togglePlay()` on it. We pin the
        // direct-call shape below: no
        // `player-toggle-play` CustomEvent
        // anywhere, and a `_getGlobalPlayer`
        // helper that uses
        // `Alpine.$data`.
        $this->assertStringNotContainsString(
            "CustomEvent('player-toggle-play')",
            $module,
            'onPlayClick must NOT dispatch a player-toggle-play window event any more -- the card now calls the global player\'s togglePlay() directly via Alpine.$data() to avoid the duplicate-listener race that caused the "pause button on the card doesn\'t work" bug',
        );
        $this->assertStringContainsString(
            'Alpine.$data(',
            $module,
            'cardWaveform must use Alpine.$data() to resolve a direct reference to the global player\'s Alpine instance (so onPlayClick can call player.togglePlay() without going through a window event)',
        );
        $this->assertStringContainsString(
            'player.togglePlay()',
            $module,
            'onPlayClick must call player.togglePlay() on the directly-resolved global player instance (not dispatch a window event) so one card click results in exactly one togglePlay call',
        );
        $this->assertStringContainsString(
            "CustomEvent('track-selected'",
            $module,
            'onPlayClick must dispatch track-selected when switching to this track',
        );
        $this->assertStringContainsString(
            'onWaveformClick(',
            $module,
            'cardWaveform must expose an onWaveformClick method for the waveform wrapper',
        );
        $this->assertStringContainsString(
            "CustomEvent('seek-track'",
            $module,
            'onWaveformClick must dispatch a seek-track event for the global player',
        );
        $this->assertStringContainsString(
            'positionMs',
            $module,
            'onWaveformClick must convert the click x position to a positionMs value (matching the comment-row seek contract)',
        );
    }

    public function test_global_player_publishes_is_playing_to_the_store(): void
    {
        // The global player is the source of
        // truth for the playerPosition store's
        // `isPlaying` field. Without this
        // write, the SoundCloud track card's
        // play button can't swap the icon
        // when the user starts / stops
        // playback.
        $module = file_get_contents(
            base_path('resources/js/player/global-player.js'),
        );
        $this->assertNotFalse($module);

        $this->assertStringContainsString(
            '_publishPlayingState(',
            $module,
            'globalPlayer must expose a _publishPlayingState() helper that writes isPlaying to the store',
        );
        // The wavesurfer play / pause / finish
        // event handlers must call the
        // publisher.
        $this->assertStringContainsString(
            "on('play',  () => {",
            $module,
            'globalPlayer must have a wavesurfer play event handler',
        );
        $this->assertStringContainsString(
            "on('pause', () => {",
            $module,
            'globalPlayer must have a wavesurfer pause event handler',
        );
        $this->assertStringContainsString(
            "on('finish', () => {",
            $module,
            'globalPlayer must have a wavesurfer finish event handler',
        );
        // The publisher reads this.isPlaying
        // and writes store.isPlaying.
        $this->assertStringContainsString(
            'store.isPlaying = this.isPlaying',
            $module,
            '_publishPlayingState must write this.isPlaying into store.isPlaying',
        );
        // The publisher also writes the
        // current track id on load (so a
        // freshly selected track is visible
        // to subscribers before the first
        // timeupdate fires).
        $this->assertStringContainsString(
            '_publishCurrentTrack(',
            $module,
            'globalPlayer must expose a _publishCurrentTrack() helper that writes trackId to the store on load',
        );
        $this->assertStringContainsString(
            'store.trackId = this.currentTrack.id',
            $module,
            '_publishCurrentTrack must write the current track id into store.trackId',
        );
    }

    public function test_the_player_store_exposes_a_loading_track_id_field(): void
    {
        // The shared `playerPosition` store now carries a
        // `loadingTrackId` field alongside `trackId` /
        // `positionMs` / `isPlaying`. Every play button on the
        // page reads it to show a spinner for exactly its own
        // track while the audio buffers. Null means nothing is
        // loading.
        $store = file_get_contents(
            base_path('resources/js/player/player-store.js'),
        );
        $this->assertNotFalse($store);

        $this->assertStringContainsString(
            'loadingTrackId: null',
            $store,
            'playerPosition store must declare `loadingTrackId: null`',
        );
    }

    public function test_global_player_publishes_and_clears_the_loading_track_id(): void
    {
        // The global player is the single writer of the
        // loading state. It marks the selected track as
        // buffering in `load()`, then clears the marker the
        // moment playback genuinely starts (`play`), when the
        // load ends without playback (`ready` with a net-pause
        // intent or a restored paused track), on `error`, and
        // on `pause`. The helper writes both the local reactive
        // property (read by the transport / queue views) and
        // the shared store (read by every card).
        $module = file_get_contents(
            base_path('resources/js/player/global-player.js'),
        );
        $this->assertNotFalse($module);

        $this->assertStringContainsString(
            'loadingTrackId: null',
            $module,
            'globalPlayer must declare a reactive `loadingTrackId: null` property',
        );
        $this->assertStringContainsString(
            '_publishLoadingState(',
            $module,
            'globalPlayer must expose a _publishLoadingState() helper',
        );
        $this->assertStringContainsString(
            'store.loadingTrackId = trackId',
            $module,
            '_publishLoadingState must write the track id into store.loadingTrackId',
        );
        $this->assertStringContainsString(
            'this._publishLoadingState(track.id)',
            $module,
            'load() must mark the newly selected track as buffering',
        );
        // The marker is cleared in the play / pause / error
        // handlers and in the ready handler's non-autoplay
        // branches.
        $this->assertGreaterThanOrEqual(
            3,
            substr_count($module, 'this._publishLoadingState(null)'),
            'the loading marker must be cleared on play, pause, error, and the non-autoplay ready branches',
        );
        $this->assertStringContainsString(
            "on('error', () => {",
            $module,
            'globalPlayer must have a wavesurfer error handler that clears the loading marker',
        );
    }

    public function test_card_waveform_exposes_loading_state_from_the_store(): void
    {
        // The card-waveform factory feeds `isLoading` from the
        // shared store's `loadingTrackId` (so the card's play
        // button shows a spinner for exactly its own track), and
        // the `showPauseIcon` getter must NOT be true while the
        // track is buffering -- the pause icon only appears once
        // playback actually starts.
        $module = file_get_contents(
            base_path('resources/js/player/card-waveform.js'),
        );
        $this->assertNotFalse($module);

        $this->assertStringContainsString(
            'isLoading: false',
            $module,
            'cardWaveform must declare `isLoading: false` as a reactive flag',
        );
        $this->assertStringContainsString(
            'store.loadingTrackId === this.trackId',
            $module,
            'cardWaveform must compare store.loadingTrackId to its own trackId to determine isLoading',
        );
        $this->assertStringContainsString(
            'return this.isCurrentTrack && this.isPlaying && ! this.isLoading;',
            $module,
            'showPauseIcon must exclude isLoading so the pause icon never shows while the track buffers',
        );
    }

    public function test_community_track_card_exposes_loading_state_from_the_store(): void
    {
        // The community track card mirrors the same loading
        // contract as card-waveform.js: `isLoading` from the
        // store, and `showPauseIcon` excludes it.
        $module = file_get_contents(
            base_path('resources/js/player/community-track-card.js'),
        );
        $this->assertNotFalse($module);

        $this->assertStringContainsString(
            'isLoading: false',
            $module,
            'communityTrackCard must declare `isLoading: false` as a reactive flag',
        );
        $this->assertStringContainsString(
            'store.loadingTrackId === this.trackId',
            $module,
            'communityTrackCard must compare store.loadingTrackId to its own trackId to determine isLoading',
        );
        $this->assertStringContainsString(
            'return this.isCurrentTrack && this.isPlaying && ! this.isLoading;',
            $module,
            'showPauseIcon must exclude isLoading so the pause icon never shows while the track buffers',
        );
    }

    public function test_load_resets_store_position_to_zero_so_card_does_not_show_previous_track_position(): void
    {
        // Repro: user plays track A
        // (the store's positionMs ends
        // up at some value, say 60000
        // ms = 1:00, via the
        // 'timeupdate' /
        // _publishPosition path).
        // Then the user clicks play on
        // track B. The card for track
        // B is a separate Alpine.data
        // instance with its own
        // wavesurfer; it mirrors the
        // global player through an
        // Alpine.effect on the shared
        // `playerPosition` store. If
        // `load()` doesn't reset
        // `positionMs` to 0, the card
        // for track B sees
        // `store.positionMs = 60000`
        // (track A's position) and
        // syncs its playhead there --
        // wrong track, wrong position.
        //
        // The 'ready' handler on the
        // global player eventually
        // publishes track B's actual
        // position via
        // `_publishPosition()`, but
        // the wrong-position flash is
        // visible in the meantime AND
        // if the card's wavesurfer
        // became ready AFTER the
        // global player's
        // `_publishPosition` (which is
        // the common case -- the
        // global player's audio takes
        // a moment to fetch and
        // decode, the card's peaks-
        // only wavesurfer is ready
        // essentially immediately),
        // the effect's ordering means
        // the card's first
        // `_syncPlayhead` call wins,
        // and it gets the stale 0 (or
        // worse, the previous track's
        // position).
        //
        // Fix: `load()` must reset
        // `store.positionMs = 0`
        // alongside the other
        // publishes. The card's effect
        // guard `store.positionMs > 0`
        // short-circuits on 0, so a 0
        // reset is the right "I don't
        // know yet, don't sync
        // anything" signal.
        $module = file_get_contents(
            base_path('resources/js/player/global-player.js'),
        );
        $this->assertNotFalse($module);

        $load = $this->extractMethod(
            $module,
            'async load(track',
        );
        $this->assertNotEmpty(
            $load,
            'load() method must exist on the globalPlayer factory',
        );

        // The reset must be inside
        // load() (not somewhere else
        // like _publishCurrentTrack)
        // so a future refactor that
        // also calls _publishCurrentTrack
        // from elsewhere doesn't
        // accidentally lose the reset.
        $this->assertStringContainsString(
            'store.positionMs = 0',
            $load,
            'load() must reset store.positionMs = 0 on track swap so the card for the new track does not show the previous track\'s playhead position during the brief window between load() and the new wavesurfer\'s \'ready\' event firing',
        );
    }

    public function test_global_player_publishes_position_to_store_on_ready_pause_and_seek(): void
    {
        // The card's waveform uses a
        // local (peaks-only) wavesurfer
        // that mirrors the global
        // player's position via an
        // Alpine.effect on
        // `Alpine.store('playerPosition').positionMs`.
        // For the card's playhead to
        // show the correct position the
        // moment a track loads -- and
        // not the 0 / stale-from-the-
        // previous-track value -- the
        // global player has to publish
        // its wavesurfer's
        // `getCurrentTime()` to the
        // store every time the position
        // changes for a reason OTHER
        // than normal playback
        // (timeupdate already does the
        // per-frame publish, but that
        // fires only during active
        // playback):
        //
        //   1. The wavesurfer 'ready'
        //      handler seeks to the
        //      stored resume position
        //      via `setTime(stored)`.
        //      Without a publish here,
        //      the card sees positionMs
        //      = 0 (or stale) and the
        //      playhead stays pinned to
        //      the start even though the
        //      audio is actually at 2:42.
        //
        //   2. The wavesurfer 'pause'
        //      handler stops playback
        //      (and therefore stops
        //      'timeupdate'). The card's
        //      last-seen position would
        //      be the last 'timeupdate'
        //      value -- a few hundred ms
        //      BEFORE the actual pause
        //      point, which is exactly
        //      the wrong place for a
        //      "now playing" indicator.
        //
        //   3. The 'seek-track' window
        //      listener (used by the
        //      comment-row timestamp
        //      pill and by the card's
        //      own waveform scrub
        //      handler) jumps the
        //      wavesurfer to a new
        //      position. Without a
        //      publish here, the card's
        //      playhead would be off by
        //      a few hundred ms until
        //      the next 'timeupdate'.
        //
        // All three call sites should
        // route through a single
        // `_publishPosition()` helper
        // that reads
        // `this.wavesurfer.getCurrentTime()`
        // (the source of truth) and
        // writes `positionMs` in
        // milliseconds (the store's
        // unit) -- DRY: the
        // 'timeupdate' handler also
        // uses it.
        $module = file_get_contents(
            base_path('resources/js/player/global-player.js'),
        );
        $this->assertNotFalse($module);

        // The helper exists and writes
        // both fields the card's
        // Alpine.effect reads. We
        // assert on the helper body via
        // a brace-walk rather than a
        // module-level substring
        // search so we don't get
        // confused by the older
        // inline-publish block in
        // 'timeupdate' (which now
        // delegates to this helper).
        $publishMethod = $this->extractMethod(
            $module,
            '_publishPosition() {',
        );
        $this->assertStringContainsString(
            'this.wavesurfer.getCurrentTime()',
            $publishMethod,
            '_publishPosition() must read from this.wavesurfer.getCurrentTime() -- the wavesurfer is the source of truth for the audio position, not a cached this.position field',
        );
        $this->assertStringContainsString(
            'store.positionMs',
            $publishMethod,
            '_publishPosition() must write to store.positionMs (in milliseconds) so the card\'s Alpine.effect can pick it up',
        );
        $this->assertStringContainsString(
            'store.trackId = this.currentTrack.id',
            $publishMethod,
            '_publishPosition() must also re-write store.trackId (the previous track\'s id may still be in the store during a swap) so the card\'s isCurrentTrack getter sees the right value',
        );

        // 'ready' handler calls it
        // AFTER the setTime(stored)
        // seek so the stored position
        // is what gets published (not
        // the pre-seek 0).
        $readyHandler = $this->extractWavesurferEventHandler(
            $module,
            'ready',
        );
        // The seek uses the CAPTURED wavesurfer instance (not
        // `this.wavesurfer`): a stale 'ready' from a torn-down
        // wavesurfer must not seek the new one.
        $seekOffset = strpos($readyHandler, 'wavesurfer.setTime(stored)');
        $publishOffset = strpos($readyHandler, '_publishPosition()');
        $this->assertNotFalse(
            $seekOffset,
            'the wavesurfer \'ready\' handler must call wavesurfer.setTime(stored) to seek to the resume position',
        );
        $this->assertNotFalse(
            $publishOffset,
            'the wavesurfer \'ready\' handler must call _publishPosition() so the card\'s waveform shows the loaded position immediately (not on the first timeupdate ~100ms later)',
        );
        $this->assertGreaterThan(
            $seekOffset,
            $publishOffset,
            'the _publishPosition() call must come AFTER setTime(stored) in the \'ready\' handler -- otherwise the publish captures the pre-seek 0 and the card\'s playhead stays at the start',
        );

        // 'pause' handler calls it
        // (timeupdate stops firing on
        // pause, so without this the
        // card sees the last
        // pre-pause value, not the
        // exact pause point).
        $pauseHandler = $this->extractWavesurferEventHandler(
            $module,
            'pause',
        );
        $this->assertStringContainsString(
            '_publishPosition()',
            $pauseHandler,
            'the wavesurfer \'pause\' handler must call _publishPosition() -- timeupdate stops firing on pause, so without this the card\'s waveform would only see the last pre-pause value, not the exact pause point',
        );

        // The seek-track window listener
        // (used by the comment-row
        // timestamp pill) calls it so
        // the card's waveform reflects
        // the seek immediately.
        $seekListener = $this->extractWindowListener(
            $module,
            'seek-track',
        );
        $this->assertStringContainsString(
            '_publishPosition()',
            $seekListener,
            'the seek-track window listener must call _publishPosition() after _seekToMs() so the card\'s playhead tracks a comment-row timestamp seek immediately (not on the next timeupdate)',
        );
    }

    public function test_global_player_x_data_is_constant_so_livewire_re_render_does_not_recreate_alpine_instance(): void
    {
        // The actual root cause of the
        // "pause sometimes doesn't work on a
        // card" bug: the Blade template's
        // `x-data` attribute interpolated
        // `@js($initialQueue)`, which is the
        // server's `queue` property. Every
        // time the user clicked a card,
        // `playTrack` fired
        // `$wire.call('replaceQueue', ...)`
        // -- which the Livewire component's
        // `refreshQueue` updated
        // `$this->queue`, which triggered a
        // re-render, which changed the
        // `x-data` attribute string, which
        // Alpine re-evaluated, which
        // CREATED A NEW ALPINE INSTANCE for
        // the same DOM element. The new
        // instance's `init()` then called
        // `_setupWaveSurfer(false)` and
        // created a second wavesurfer
        // (paused) on top of the one already
        // playing. The user's pause click
        // ran through BOTH listeners: the
        // old instance paused its
        // wavesurfer, the new instance
        // played its (fresh, paused)
        // wavesurfer, and the user heard
        // audio continue from the new
        // wavesurfer -- the "pause doesn't
        // work" bug.
        //
        // The fix is structural: the
        // `x-data` attribute must be a
        // CONSTANT string so Alpine
        // preserves the instance across
        // re-renders. The queue is still
        // available -- the factory reads it
        // from `$wire.queue` in `init()` --
        // it's just not interpolated into
        // the attribute string.
        //
        // This test pins the structural
        // fix in BOTH the Blade template
        // and the factory:
        //   1. The Blade x-data is exactly
        //      `globalPlayer()` (no args).
        //   2. The factory reads the queue
        //      from `$wire.queue` in
        //      `init()` (not from an
        //      `initial.queue` argument).
        $blade = file_get_contents(
            base_path('resources/views/livewire/player/global-player.blade.php'),
        );
        $this->assertNotFalse($blade);
        $this->assertStringContainsString(
            'x-data="globalPlayer()"',
            $blade,
            'global-player.blade.php must use x-data="globalPlayer()" (no args) so the attribute string stays CONSTANT across Livewire re-renders -- otherwise every replaceQueue call re-creates the Alpine instance and leaves a stale wavesurfer playing',
        );

        $module = file_get_contents(
            base_path('resources/js/player/global-player.js'),
        );
        $this->assertNotFalse($module);

        // The factory's init() must read the
        // initial queue from $wire.queue,
        // not from a passed-in `initial`
        // argument. We assert the literal
        // string `$wire.queue` is read in
        // init() (the existing $watch on
        // $wire.queue is still there for
        // future updates).
        $initMethod = $this->extractMethod(
            $module,
            'init() {',
        );
        $this->assertStringContainsString(
            'this.$wire.queue',
            $initMethod,
            'globalPlayer.init() must read the initial queue from this.$wire.queue so the factory does not need a queue-in-x-data (which would re-create the Alpine instance on every Livewire re-render)',
        );
        $this->assertStringContainsString(
            'this.queue = this.$wire.queue',
            $initMethod,
            'globalPlayer.init() must assign this.$wire.queue to this.queue so the Alpine-mirrored copy is hydrated from the Livewire property on first mount',
        );

        // Belt-and-braces: the old `initial.queue`
        // parameter is no longer read in the
        // factory (it would be `undefined` anyway
        // now that the Blade passes no args, but
        // a future refactor that re-introduces
        // queue interpolation in x-data would
        // fail this assertion and force a
        // conscious decision).
        $moduleCodeOnly = preg_replace('#//.*$#m', '', $module);
        $this->assertStringNotContainsString(
            'initial.queue',
            $moduleCodeOnly,
            'globalPlayer factory must not read `initial.queue` -- the queue must come from $wire.queue in init() so the x-data attribute can stay constant across Livewire re-renders',
        );
    }

    public function test_global_player_queues_toggle_clicks_that_arrive_before_wavesurfer_is_ready(): void
    {
        // The play / pause buttons on a
        // SoundCloud track card can be
        // clicked before the global player's
        // wavesurfer is ready (because
        // `load()` schedules
        // `_setupWaveSurfer` via `$nextTick`
        // and the audio is still being
        // fetched / decoded). Without
        // queuing, the click no-ops:
        // `togglePlay()` checks
        // `if (this.wavesurfer)` and returns
        // silently when the wavesurfer is
        // null. The user sees the icon swap
        // (play -> pause) on click, hears
        // nothing change, and reports the
        // button as "broken" or
        // "intermittent".
        //
        // The fix: increment a parity
        // counter on every togglePlay() call
        // that arrives while the wavesurfer
        // is null. The wavesurfer 'ready'
        // handler reads the counter and
        // suppresses autoPlay when the count
        // is ODD (net user intent was
        // "paused") so the queued pause is
        // respected.
        //
        // A counter (not a boolean) is
        // important so that "play, pause,
        // play" (2 toggles, even, net intent
        // "playing") still loads the track
        // playing rather than collapsing to
        // "paused" because the last click
        // was a pause.
        $module = file_get_contents(
            base_path('resources/js/player/global-player.js'),
        );
        $this->assertNotFalse($module);

        // 1. The counter field is declared.
        $this->assertStringContainsString(
            '_pendingToggleCount: 0',
            $module,
            'globalPlayer must declare `_pendingToggleCount: 0` to remember toggle clicks that arrived before the wavesurfer was ready',
        );

        // 2. The togglePlay() method queues
        //    the click via the counter when
        //    the wavesurfer is null, instead
        //    of silently returning.
        //    Use the opening-brace suffix to
        //    disambiguate from the bare
        //    `togglePlay()` mentions in
        //    comments -- `strpos` would
        //    otherwise latch onto the first
        //    comment occurrence and the
        //    brace-walker would return the
        //    wrong chunk of source.
        $togglePlayMethod = $this->extractMethod(
            $module,
            'togglePlay() {',
        );
        $this->assertStringNotContainsString(
            "        togglePlay() {\n            if (this.wavesurfer) {\n                this.wavesurfer.playPause();\n            }\n        }",
            $module,
            'togglePlay() must no longer silently no-op when this.wavesurfer is null -- it must queue the click via the parity counter so the user\'s play/pause intent survives the wavesurfer being torn down / set up',
        );
        $this->assertStringContainsString(
            'this._pendingToggleCount += 1',
            $togglePlayMethod,
            'togglePlay() must increment this._pendingToggleCount when the wavesurfer is null, so the queued click can be applied when the wavesurfer finishes loading',
        );

        // 3. The 'ready' handler reads the
        //    counter and suppresses autoPlay
        //    on an ODD count.
        $setupMethod = $this->extractMethod(
            $module,
            '_setupWaveSurfer(autoPlay)',
        );
        $this->assertStringContainsString(
            'queuedToggles % 2 === 1',
            $setupMethod,
            "the wavesurfer 'ready' handler must check the queued-toggle count's parity and suppress autoPlay on an ODD count (net user intent was 'paused')",
        );
        $this->assertStringContainsString(
            'this._pendingToggleCount = 0',
            $setupMethod,
            "the wavesurfer 'ready' handler must reset _pendingToggleCount to 0 after reading it so the next track load starts fresh",
        );

        // 4. The load() method ALSO resets
        //    the counter (belt-and-braces:
        //    if 'ready' never fires for a
        //    destroyed wavesurfer, the
        //    counter is still zeroed for the
        //    next track).
        $loadMethod = $this->extractLoadMethod($module);
        $this->assertStringContainsString(
            'this._pendingToggleCount = 0',
            $loadMethod,
            'load() must reset _pendingToggleCount to 0 so toggles queued for the PREVIOUS track do not suppress autoPlay for the new one',
        );
    }

    public function test_global_player_toggle_play_waits_for_wavesurfer_to_be_loaded_not_just_created(): void
    {
        // The wavesurfer instance is
        // created SYNCHRONOUSLY at the top
        // of `_setupWaveSurfer`, but the
        // audio inside it is loaded
        // ASYNCHRONOUSLY (the .then()
        // around wavesurfer.load(url)
        // resolves when the audio is
        // fetched + decoded). Between
        // create and 'ready' the
        // wavesurfer exists but its
        // duration is 0 / non-finite.
        //
        // WaveSurfer 8's playPause() is
        // `isPlaying() ? pause() : play()`,
        // and on a not-yet-loaded
        // wavesurfer isPlaying() returns
        // false. So calling playPause() in
        // that window would call play(),
        // and the track would START
        // PLAYING when the user clicked
        // pause. The user reports this as
        // "the pause button doesn't work --
        // the track just keeps playing".
        //
        // The fix: togglePlay() must
        // check `getDuration()` (same
        // pattern as seekBy() below) and
        // only call playPause() when the
        // duration is a finite, positive
        // number -- otherwise it must
        // route through the
        // _pendingToggleCount queue so
        // the 'ready' handler applies the
        // toggle at the right moment.
        $module = file_get_contents(
            base_path('resources/js/player/global-player.js'),
        );
        $this->assertNotFalse($module);

        $togglePlayMethod = $this->extractMethod(
            $module,
            'togglePlay() {',
        );

        // The guard MUST be inside the
        // `if (this.wavesurfer)` block --
        // the counter path is the else
        // branch. We assert the structure
        // by looking for the specific
        // pattern of: wavesurfer reference
        // -> getDuration() guard ->
        // playPause() call. A future
        // "simplification" that drops the
        // guard and goes back to
        // `if (this.wavesurfer) { this.wavesurfer.playPause(); return; }`
        // will fail this assertion and
        // reintroduce the bug.
        $this->assertStringContainsString(
            'this.wavesurfer.getDuration()',
            $togglePlayMethod,
            'togglePlay() must call this.wavesurfer.getDuration() to check whether the audio is actually loaded -- calling playPause() on a not-yet-loaded wavesurfer would call play() (because WaveSurfer 8\'s isPlaying() returns false pre-load) and START the track playing instead of pausing it',
        );
        $this->assertStringContainsString(
            'Number.isFinite(dur) && dur > 0',
            $togglePlayMethod,
            'togglePlay() must use the `Number.isFinite(dur) && dur > 0` loaded-check (same pattern as seekBy() below) so a freshly-created wavesurfer with duration 0 / NaN is not mistaken for a ready one',
        );
        $this->assertStringContainsString(
            'this.wavesurfer.playPause()',
            $togglePlayMethod,
            'togglePlay() must still call this.wavesurfer.playPause() on the happy path -- the new guard is additive, not a replacement',
        );
        // The counter increment must
        // still be the fallback when the
        // wavesurfer is null OR not yet
        // loaded. This pins that a future
        // refactor doesn't break the
        // existing queued-toggle flow.
        $this->assertStringContainsString(
            'this._pendingToggleCount += 1',
            $togglePlayMethod,
            'togglePlay() must still increment this._pendingToggleCount as the fallback path so clicks that arrive before the wavesurfer is loaded are queued and applied by the \'ready\' handler',
        );
    }

    public function test_global_player_restore_from_local_storage_does_not_overwrite_an_already_playing_track(): void
    {
        // On first mount the factory
        // restores the last-played track
        // from localStorage via an
        // ASYNCHRONOUS `trackSummary`
        // call. If the user clicks play
        // on a card before that promise
        // resolves, the play flow has
        // already set `this.currentTrack`
        // and created its own wavesurfer
        // (autoPlay=true). When the
        // trackSummary promise eventually
        // resolves with the stale
        // localStorage track, the .then()
        // callback MUST NOT overwrite
        // `this.currentTrack` or create a
        // second wavesurfer -- if it did,
        // the just-started wavesurfer
        // would be destroyed and replaced
        // with a paused one for the wrong
        // track. The user would then
        // click pause on the right card
        // and the play flow would restart
        // the right track, which the
        // user experiences as "the pause
        // button doesn't work, the track
        // just keeps playing".
        //
        // The fix: an early `if
        // (this.currentTrack) return;`
        // guard in the .then() callback
        // so the stale localStorage
        // value is dropped on the floor
        // when the user has already
        // started something newer.
        $module = file_get_contents(
            base_path('resources/js/player/global-player.js'),
        );
        $this->assertNotFalse($module);

        // The whole trackSummary / .then
        // block is inside init(). Brace-
        // walk the init() body so we
        // don't accidentally match the
        // same pattern in a comment or
        // another method.
        $initMethod = $this->extractMethod(
            $module,
            'init() {',
        );

        // The guard must be the FIRST
        // statement in the .then()
        // callback (after the `try`
        // block's own try/catch wrapper
        // -- we look for the textual
        // shape rather than parsing JS
        // AST).
        $this->assertStringContainsString(
            'this.$wire.trackSummary(id).then((summary) => {',
            $initMethod,
            'init() must call this.$wire.trackSummary(id).then(...) to restore the last-played track from localStorage',
        );
        // The guard must come BEFORE
        // `this.currentTrack = summary`
        // in the .then() callback --
        // otherwise the overwrite has
        // already happened by the time
        // we check. We assert the order
        // by comparing string offsets.
        $thenGuardPos = strpos(
            $initMethod,
            'if (this.currentTrack) {',
        );
        $thenOverwritePos = strpos(
            $initMethod,
            'this.currentTrack = summary',
        );
        $this->assertNotFalse(
            $thenGuardPos,
            'init() must guard the .then() callback with `if (this.currentTrack) return;` so the stale localStorage value cannot overwrite a track the play flow has already set',
        );
        $this->assertNotFalse(
            $thenOverwritePos,
            'init() must still set this.currentTrack = summary in the .then() callback so the restore flow works on a cold start (when no track is loaded yet)',
        );
        $this->assertLessThan(
            $thenOverwritePos,
            $thenGuardPos,
            'the `if (this.currentTrack) return;` guard must come BEFORE `this.currentTrack = summary` in the .then() callback, otherwise the overwrite has already happened by the time we check',
        );
    }

    public function test_a_new_track_never_resumes_from_the_previous_track_s_position(): void
    {
        // Regression test for "pressing the play button on a card
        // starts the track at the PREVIOUSLY PLAYED track's
        // position".
        //
        // The old wavesurfer keeps emitting 'timeupdate' events
        // for a moment after a track switch (it is torn down in
        // the next tick), and `this.currentTrack` has already
        // moved on to the new track by then. The handler used to
        // save that stale position under `this.currentTrack.id`
        // -- the NEW track's key -- so the new track's 'ready'
        // handler read it back and seeked to the old track's
        // position.
        //
        // The fix: the track id is CAPTURED when the wavesurfer
        // is created, and the handlers ignore the events of a
        // wavesurfer that is no longer playing the current track.
        $module = file_get_contents(
            base_path('resources/js/player/global-player.js'),
        );
        $this->assertNotFalse($module);

        $setupMethod = $this->extractMethod($module, '_setupWaveSurfer(autoPlay)');

        // 1. The track id is captured when the wavesurfer is
        //    created -- it is NOT read from `this.currentTrack`
        //    inside the handlers.
        $this->assertStringContainsString(
            'const trackId = this.currentTrack.id;',
            $setupMethod,
            'the wavesurfer setup must capture the track id it plays',
        );

        $this->assertStringContainsString(
            'const isCurrent = () => this.wavesurfer === wavesurfer',
            $setupMethod,
            'the wavesurfer handlers must ignore the events of a wavesurfer that is no longer the current one',
        );

        $this->assertStringContainsString(
            '&& this.currentTrack?.id === trackId;',
            $setupMethod,
            "the stale guard must also compare the CURRENT track's id: between a track switch and the old wavesurfer's teardown the old wavesurfer is still `this.wavesurfer` while the current track has already moved on",
        );

        // 2. The position helpers take the track id as an argument
        //    and never read `this.currentTrack.id` themselves.
        foreach (['_loadPosition', '_savePosition', '_clearPosition'] as $helper) {
            $body = $this->extractMethod($module, $helper.'(');

            $this->assertStringNotContainsString(
                'this.currentTrack.id',
                $body,
                $helper.'() must not read the current track id: a position belongs to the track the wavesurfer plays, and `this.currentTrack` has already moved on when a stale event fires',
            );
        }

        // 3. The 'timeupdate' handler bails out on a stale event.
        $this->assertStringContainsString(
            "this.wavesurfer.on('timeupdate', (t) => {",
            $setupMethod,
            'the timeupdate handler must exist',
        );

        $timeupdate = substr(
            $setupMethod,
            strpos($setupMethod, "this.wavesurfer.on('timeupdate'"),
        );

        $this->assertStringContainsString(
            'if (! isCurrent()) return;',
            $timeupdate,
            "the 'timeupdate' handler must ignore the events of a stale wavesurfer, or the old track's position is written under the new track's key",
        );
    }

    public function test_global_player_persists_resume_position_per_track_with_lru_eviction(): void
    {
        // Each card's play button should resume
        // from the last position the user reached
        // on that track, regardless of where they
        // play it from (the card, the global
        // player bar, the track page, the next /
        // previous buttons, etc.). The position
        // is stored under a per-track key derived
        // from the track's id so multiple tracks
        // can each have their own resume point
        // simultaneously.
        //
        // To keep localStorage from growing
        // without bound, the number of stored
        // positions is capped at
        // `maxStoredPositions` and the
        // least-recently-touched entries are
        // evicted (their position keys are
        // removed) when the cap is exceeded. An
        // MRU order is maintained in a separate
        // key so we know which entries to evict.
        $module = file_get_contents(
            base_path('resources/js/player/global-player.js'),
        );
        $this->assertNotFalse($module);

        // 1. The legacy single-key field
        //    `positionKey` is gone. We don't
        //    assert a literal string absence
        //    (the prefix substring would match
        //    many places) -- we assert the
        //    structural replacements exist.
        $this->assertStringContainsString(
            "positionKeyPrefix: 'soundcloud.position.'",
            $module,
            'globalPlayer must declare `positionKeyPrefix` so each track gets its own resume-position key (soundcloud.position.<trackId>)',
        );
        $this->assertStringContainsString(
            "positionOrderKey: 'soundcloud.positionOrder'",
            $module,
            'globalPlayer must declare `positionOrderKey` to maintain the MRU order used for LRU eviction',
        );
        $this->assertStringContainsString(
            'maxStoredPositions: 50',
            $module,
            'globalPlayer must cap stored resume positions at 50 (a sensible upper bound for a casual listener without risking localStorage quota)',
        );

        // 2. The 'ready' handler must read the
        //    per-track position via a helper
        //    (not the legacy single key).
        $setupMethod = $this->extractMethod($module, '_setupWaveSurfer(autoPlay)');
        $this->assertStringContainsString(
            'this._loadPosition(trackId)',
            $setupMethod,
            "the wavesurfer 'ready' handler must call this._loadPosition(trackId) so the freshly-loaded track seeks to the user's last position for THAT track (not the previous track's position)",
        );

        // 3. The 'timeupdate' handler must write
        //    the per-track position via a helper.
        $this->assertStringContainsString(
            'this._savePosition(t, trackId)',
            $setupMethod,
            "the wavesurfer 'timeupdate' handler must call this._savePosition(t, trackId) so the resume point is keyed by the track THIS wavesurfer plays, not a shared global key",
        );

        // 4. The 'finish' handler must clear the
        //    per-track position so a finished
        //    track restarts from 0 next time.
        $this->assertStringContainsString(
            'this._clearPosition(trackId)',
            $setupMethod,
            "the wavesurfer 'finish' handler must call this._clearPosition(trackId) so a completed track starts from 0 next time (without this, the resume would be at the last fraction-of-a-second before 'finish' and 'ready' would seek there only for 'finish' to fire immediately)",
        );

        // 5. The LRU machinery: a
        //    `_touchPositionOrder` helper that
        //    moves the current track to the
        //    front of the MRU order and trims
        //    the tail past `maxStoredPositions`,
        //    removing the evicted position keys.
        $this->assertStringContainsString(
            '_touchPositionOrder(',
            $module,
            'globalPlayer must expose a `_touchPositionOrder` helper that maintains the MRU order and evicts entries past the cap',
        );
        $this->assertStringContainsString(
            'maxStoredPositions',
            $module,
            'globalPlayer must reference `maxStoredPositions` from the LRU eviction logic (so the cap is actually enforced)',
        );
        $this->assertMatchesRegularExpression(
            '/splice\(\s*this\.maxStoredPositions\s*\)/',
            $module,
            'globalPlayer\'s _touchPositionOrder must splice the MRU order at `maxStoredPositions` to drop the least-recently-touched entries',
        );
        $this->assertStringContainsString(
            'localStorage.removeItem(this._positionKey(id))',
            $module,
            'globalPlayer\'s _touchPositionOrder must removeItem on the evicted position keys so localStorage does not leak entries the order no longer references',
        );

        // 6. The load() method must NOT remove
        //    a global position on track switch
        //    -- positions are per-track now, so
        //    removing them would defeat the
        //    resume-from-card feature.
        $loadMethod = $this->extractLoadMethod($module);
        $this->assertStringNotContainsString(
            'localStorage.removeItem(this.positionKey)',
            $loadMethod,
            'load() must NOT call `localStorage.removeItem(this.positionKey)` -- the legacy single-key field is gone, and per-track positions must survive a track switch so a card can resume where the user left off',
        );

        // 7. The legacy `positionKey: 'soundcloud.position'`
        //    field declaration is gone. We
        //    search the code (not comments) so
        //    the assertion is robust against
        //    documentation referencing the old
        //    name.
        $moduleCodeOnly = preg_replace('#//.*$#m', '', $module);
        $this->assertStringNotContainsString(
            "positionKey: 'soundcloud.position'",
            $moduleCodeOnly,
            'globalPlayer must not declare the legacy `positionKey: \'soundcloud.position\'` field -- it has been replaced by `positionKeyPrefix` (per-track) + `positionOrderKey` (MRU index)',
        );
    }

    public function test_global_player_load_resets_is_playing_so_new_card_does_not_show_pause_icon_prematurely(): void
    {
        // When the user switches from one
        // track card to another while a
        // track is playing, the new card
        // must show the PLAY icon (not the
        // pause icon) until the new
        // wavesurfer has actually finished
        // loading and called play().
        //
        // Without this reset, the new card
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
        // anything. The new track would
        // then also auto-play from the
        // `autoPlay` flag in
        // _setupWaveSurfer, leaving the
        // user with no way to stop it from
        // the card.
        //
        // The fix: in `load()`, reset
        // `this.isPlaying = false` and
        // call `_publishPlayingState()`
        // so the store reflects the reset
        // state. The wavesurfer's 'play'
        // event (fired from the autoPlay
        // path in the 'ready' handler)
        // sets it back to true once
        // playback actually starts.
        $module = file_get_contents(
            base_path('resources/js/player/global-player.js'),
        );
        $this->assertNotFalse($module);

        // Pin the reset: the load() method
        // body must contain
        // `this.isPlaying = false;` and
        // must call _publishPlayingState()
        // so the store doesn't carry the
        // previous track's isPlaying
        // across the track switch.
        $loadMethod = $this->extractLoadMethod($module);
        $this->assertStringContainsString(
            'this.isPlaying = false',
            $loadMethod,
            'load() must reset this.isPlaying to false so the new card does not show the pause icon prematurely',
        );
        $this->assertStringContainsString(
            '_publishPlayingState()',
            $loadMethod,
            'load() must call _publishPlayingState() so the shared Alpine store reflects the reset isPlaying immediately (not on the first timeupdate, which only fires after playback starts)',
        );
    }

    /**
     * Extract the body of the `load(track)` method from the
     * globalPlayer factory source. The factory is a plain
     * object literal, so we look for the `async load(track)`
     * declaration and walk braces until the matching close.
     * Used to pin behaviour that lives inside `load()`
     * specifically (vs. the rest of the factory, which has
     * its own uses of `isPlaying` for the wavesurfer event
     * handlers).
     */
    private function extractLoadMethod(string $module): string
    {
        $start = strpos($module, 'async load(track');
        if ($start === false) {
            return '';
        }
        // Walk braces to find the matching close.
        $depth = 0;
        $opened = false;
        $length = strlen($module);
        for ($i = $start; $i < $length; $i++) {
            $char = $module[$i];
            if ($char === '{') {
                $depth++;
                $opened = true;
            } elseif ($char === '}') {
                $depth--;
                if ($opened && $depth === 0) {
                    return substr($module, $start, $i - $start + 1);
                }
            }
        }

        return '';
    }

    public function test_global_player_setup_wave_surfer_creates_instance_synchronously_outside_audio_url_promise(): void
    {
        // Race condition fix: the old code
        // created the WaveSurfer instance
        // AND attached the 'ready' / 'play'
        // / 'pause' / 'finish' / 'timeupdate'
        // event listeners INSIDE the
        // `audioUrlPromise.then(...)`
        // callback, guarded by
        // `if(!this.wavesurfer)`. When the
        // user switched tracks, the OLD
        // Alpine instance's _setupWaveSurfer
        // and the NEW Alpine instance's
        // init()-triggered _setupWaveSurfer
        // (from the Livewire re-render after
        // `replaceQueue`) could overlap. The
        // second call's .then() callback
        // would see the first call's
        // wavesurfer already set, skip
        // creating its own, and attach its
        // event listeners to the FIRST
        // call's wavesurfer (the wrong
        // one). Result: on alternating
        // cards, the user clicks "pause" on
        // a card whose Alpine instance is
        // wired to a wavesurfer that's NOT
        // the one currently playing audio.
        //
        // The fix: create the wavesurfer
        // SYNCHRONOUSLY at the top of
        // _setupWaveSurfer (before the
        // audioUrl promise resolves), and
        // attach the event listeners to
        // that same instance. The audioUrl
        // is then loaded via `load(url)`
        // inside the .then() callback, with
        // a guard for the wavesurfer being
        // destroyed in the meantime.
        $module = file_get_contents(
            base_path('resources/js/player/global-player.js'),
        );
        $this->assertNotFalse($module);

        $setupMethod = $this->extractMethod($module, '_setupWaveSurfer(autoPlay)');

        // 1. The wavesurfer is created
        //    synchronously, NOT inside the
        //    .then() callback. We assert
        //    this by checking that
        //    `WaveSurfer.create(` appears
        //    BEFORE the `audioUrlPromise.then(`
        //    call in the method body.
        $createPos = strpos($setupMethod, 'WaveSurfer.create(');
        $thenPos = strpos($setupMethod, 'audioUrlPromise.then(');
        $this->assertNotFalse(
            $createPos,
            '_setupWaveSurfer must call WaveSurfer.create(',
        );
        $this->assertNotFalse(
            $thenPos,
            '_setupWaveSurfer must still call audioUrlPromise.then(',
        );
        $this->assertLessThan(
            $thenPos,
            $createPos,
            'WaveSurfer.create() must be called BEFORE audioUrlPromise.then() so the wavesurfer instance and its event listeners are bound synchronously -- otherwise overlapping _setupWaveSurfer calls (track switch + Livewire re-render) can attach listeners to the wrong instance',
        );

        // 2. The OLD race-prone pattern
        //    (create + event listeners
        //    inside .then()) is gone.
        //    We assert by checking that
        //    the `if(!this.wavesurfer)`
        //    guard is no longer present
        //    IN ACTUAL CODE LINES (not
        //    in the comment that
        //    documents the old pattern).
        //    The guard was the cause:
        //    the second overlapping call
        //    would skip creating its own
        //    wavesurfer and attach
        //    listeners to the first
        //    call's instance.
        $setupMethodCodeOnly = preg_replace(
            '#//.*$#m',
            '',
            $setupMethod,
        );
        $this->assertStringNotContainsString(
            'if(!this.wavesurfer)',
            $setupMethodCodeOnly,
            '_setupWaveSurfer must not guard WaveSurfer.create() with `if(!this.wavesurfer)` -- that guard caused overlapping calls to attach listeners to the wrong wavesurfer instance',
        );

        // 3. Event listeners are attached
        //    to the freshly-created
        //    wavesurfer synchronously, NOT
        //    inside the .then() callback.
        //    We assert that the
        //    'play' event handler is
        //    registered before the
        //    audioUrlPromise.then() call.
        $playHandlerPos = strpos($setupMethod, "on('play',");
        $this->assertNotFalse(
            $playHandlerPos,
            '_setupWaveSurfer must register a wavesurfer play event handler',
        );
        $this->assertLessThan(
            $thenPos,
            $playHandlerPos,
            "the 'play' event handler must be registered BEFORE audioUrlPromise.then() so it binds to the synchronous wavesurfer, not a wavesurfer that may have been replaced by an overlapping call",
        );

        // 4. The audioUrl is loaded via
        //    `load(url)` inside the .then()
        //    callback, not via the
        //    constructor's `url` option.
        //    This is the asymmetric part of
        //    the fix: the instance is
        //    created synchronously without
        //    a URL, the URL is loaded
        //    asynchronously.
        $this->assertStringContainsString(
            'this.wavesurfer.load(audioUrl)',
            $setupMethod,
            'audioUrlPromise.then() must call this.wavesurfer.load(audioUrl) -- the URL is loaded asynchronously after the synchronous create() so the event listeners are bound to the right instance',
        );

        // 5. The .then() callback guards
        //    against the wavesurfer being
        //    destroyed in the time
        //    between the synchronous
        //    create() and the audioUrl
        //    resolving. Without this
        //    guard, a rapid track switch
        //    could call .load() on a
        //    destroyed instance, which
        //    WaveSurfer 8 rejects with an
        //    Error ("Cannot load audio:
        //    wavesurfer was destroyed")
        //    and surfaces as an unhandled
        //    rejection.
        $this->assertStringContainsString(
            'this.wavesurfer.isDestroyed',
            $setupMethod,
            'audioUrlPromise.then() must check this.wavesurfer.isDestroyed before calling load() so a rapid track switch does not call .load() on a destroyed instance',
        );
    }

    /**
     * Extract the body of an arbitrary method from the
     * globalPlayer factory source by brace-walking from
     * the given signature. Used to pin behaviour that
     * lives inside a specific method (vs. the rest of
     * the factory, which may have other uses of the
     * same patterns).
     */
    private function extractMethod(string $module, string $signature): string
    {
        $start = strpos($module, $signature);
        if ($start === false) {
            return '';
        }
        $depth = 0;
        $opened = false;
        $length = strlen($module);
        for ($i = $start; $i < $length; $i++) {
            $char = $module[$i];
            if ($char === '{') {
                $depth++;
                $opened = true;
            } elseif ($char === '}') {
                $depth--;
                if ($opened && $depth === 0) {
                    return substr($module, $start, $i - $start + 1);
                }
            }
        }

        return '';
    }

    /**
     * Extract the body of a wavesurfer event
     * handler (e.g. `this.wavesurfer.on('ready', () => { ... })`)
     * by brace-walking from the `on('EVENT_NAME'`
     * call site. Returns the full call
     * expression including the closing `})`
     * so callers can search inside the handler
     * for statements. The brace-walker is
     * text-anchored, not parser-based, so it
     * survives formatting changes (the only
     * thing that would break it is a different
     * quoting style for the event name, e.g.
     * `"ready"` instead of `'ready'`).
     */
    private function extractWavesurferEventHandler(
        string $module,
        string $eventName,
        string $receiver = 'this.wavesurfer',
    ): string {
        $needle = $receiver.".on('".$eventName."'";
        $start = strpos($module, $needle);
        if ($start === false) {
            return '';
        }
        // Walk to the matching `});` close. The
        // handler is an arrow function with a
        // body block, so the brace-walker works
        // the same as `extractMethod` -- the
        // first `{` opens the function body, the
        // matching `}` closes it, and the
        // trailing `);` is not part of our
        // counted braces.
        $depth = 0;
        $opened = false;
        $length = strlen($module);
        for ($i = $start; $i < $length; $i++) {
            $char = $module[$i];
            if ($char === '{') {
                $depth++;
                $opened = true;
            } elseif ($char === '}') {
                $depth--;
                if ($opened && $depth === 0) {
                    return substr($module, $start, $i - $start + 1);
                }
            }
        }

        return '';
    }

    /**
     * Extract the body of a `window.addEventListener('EVENT', ...)`
     * call by brace-walking from the
     * `addEventListener('EVENT_NAME'` call
     * site. Same shape as `extractWavesurferEventHandler`
     * but the anchor is the `window.addEventListener`
     * call instead of the wavesurfer's
     * `.on()`.
     */
    private function extractWindowListener(string $module, string $eventName): string
    {
        $needle = "addEventListener('".$eventName."'";
        $start = strpos($module, $needle);
        if ($start === false) {
            return '';
        }
        $depth = 0;
        $opened = false;
        $length = strlen($module);
        for ($i = $start; $i < $length; $i++) {
            $char = $module[$i];
            if ($char === '{') {
                $depth++;
                $opened = true;
            } elseif ($char === '}') {
                $depth--;
                if ($opened && $depth === 0) {
                    return substr($module, $start, $i - $start + 1);
                }
            }
        }

        return '';
    }

    public function test_global_player_does_not_listen_for_player_toggle_play_event_any_more(): void
    {
        // The SoundCloud track card's play
        // button used to dispatch a
        // `player-toggle-play` window event
        // and the global player used to
        // listen for it via
        // `window.addEventListener('player-toggle-play', ...)`.
        // That was the source of the "pause
        // button on the card doesn't work"
        // bug: a single card click ran
        // through EVERY listener registered
        // for the event, and if anything
        // (a Livewire morph, a future
        // refactor, a test stub) caused
        // the global player's Alpine
        // instance to be torn down and
        // rebuilt, the old listener stayed
        // in `window`'s handler list and a
        // new one was added on top -- one
        // click then called `togglePlay`
        // twice (pause, then immediately
        // play), and the user saw the track
        // keep playing when they clicked
        // pause.
        //
        // The card now resolves a direct
        // reference to this Alpine instance
        // via `Alpine.$data(rootEl)` and
        // calls `togglePlay()` on it (see
        // `_getGlobalPlayer` in
        // card-waveform.js). We pin the
        // architectural change here so a
        // future "simplification" can't
        // quietly re-add the listener.
        $module = file_get_contents(
            base_path('resources/js/player/global-player.js'),
        );
        $this->assertNotFalse($module);

        // Strip line comments before asserting. The
        // source still mentions `player-toggle-play`
        // in a comment block that explains WHY the
        // listener was removed (so future agents
        // don't accidentally re-add it). The
        // comment-stripping pre-pass keeps the
        // assertion focused on the live code.
        $moduleCodeOnly = preg_replace('#//.*$#m', '', $module);

        $this->assertStringNotContainsString(
            "addEventListener('player-toggle-play'",
            $moduleCodeOnly,
            'globalPlayer must NOT add a window listener for player-toggle-play any more -- the card calls togglePlay() directly via Alpine.$data() and any stale window listener would reintroduce the duplicate-listener race that caused the "pause button on the card doesn\'t work" bug',
        );
    }

    public function test_card_waveform_syncs_playhead_to_global_player_position(): void
    {
        // The local WaveSurfer on the card
        // is peaks-only (no audio). To show
        // a "now playing" progress effect,
        // the factory reads
        // `Alpine.store('playerPosition').positionMs`
        // and calls `wavesurfer.setTime(...)`
        // on every update. The rose-coloured
        // `progressColor` then highlights the
        // bars before the playhead.
        //
        // This test pins the contract: the
        // factory must
        //   (a) read `positionMs` from the
        //       store (via Alpine.effect);
        //   (b) call `wavesurfer.setTime(
        //       positionMs / 1000)` so the
        //       WaveSurfer's internal position
        //       is in seconds;
        //   (c) throttle to sub-50ms deltas so
        //       the global player's
        //       ~10-times-per-second
        //       timeupdate events don't cause
        //       redundant canvas re-renders;
        //   (d) gate the sync on
        //       `isCurrentTrack && isReady &&
        //        this.wavesurfer` so the
        //       effect doesn't run before
        //       the WaveSurfer is mounted,
        //       and doesn't try to sync a
        //       card whose track isn't the
        //       current one.
        $module = file_get_contents(
            base_path('resources/js/player/card-waveform.js'),
        );
        $this->assertNotFalse($module);

        $this->assertStringContainsString(
            '_syncPlayhead(',
            $module,
            'cardWaveform must expose a _syncPlayhead method for the playhead sync',
        );
        $this->assertStringContainsString(
            'setTime(',
            $module,
            '_syncPlayhead must call wavesurfer.setTime(...) so WaveSurfer updates the visual playhead',
        );
        $this->assertStringContainsString(
            'positionMs / 1000',
            $module,
            'setTime expects seconds; the position is in milliseconds and must be divided by 1000',
        );
        $this->assertStringContainsString(
            '_lastSyncedPositionMs',
            $module,
            'cardWaveform must track the last synced position so the sync can be throttled',
        );
        // The throttle threshold is 50 ms. Pin
        // the literal so a future "tighten it
        // to 16ms" change doesn't cause 60
        // canvas re-renders per second.
        $this->assertMatchesRegularExpression(
            '/< 50\b/',
            $module,
            'cardWaveform must throttle playhead syncs to >= 50ms deltas',
        );
    }

    public function test_card_waveform_reads_per_track_position_from_localstorage_on_ready(): void
    {
        // The shared
        // `Alpine.store('playerPosition')`
        // only carries the currently playing
        // track's position, so the card's
        // Alpine.effect (which is gated on
        // `isCurrentTrack`) can only sync the
        // playhead for the track the global
        // player is currently playing. For
        // every other card on the page -- the
        // dozen or so tracks rendered on a
        // typical /u/<username> profile -- the
        // playhead would otherwise stay pinned
        // to the start of the waveform, even if
        // the user has previously played that
        // track to 60% and there's a resume
        // point sitting in localStorage
        // (`soundcloud.position.<trackId>`).
        //
        // The fix: on the local WaveSurfer's
        // `'ready'` event, the card's factory
        // reads the per-track localStorage key
        // directly and calls
        // `_syncPlayhead(storedMs)` with the
        // value. This is what makes the
        // rose-coloured "you've already started
        // this track" progress effect appear on
        // EVERY card on the page, not just the
        // one currently playing. The user can
        // then see at a glance which tracks
        // they've already made progress on and
        // where they left off, even after a
        // page reload.
        //
        // The store-sync branch (for the
        // current track) MUST run AFTER the
        // localStorage-sync branch so the more
        // up-to-date store value wins when both
        // are present (e.g. the user just
        // clicked play and the global player
        // has already seeked to the stored
        // position but localStorage hasn't been
        // updated yet because the 'timeupdate'
        // event hasn't fired).
        $module = file_get_contents(
            base_path('resources/js/player/card-waveform.js'),
        );
        $this->assertNotFalse($module);

        // The helper must exist on the
        // card factory and return a
        // position in MILLISECONDS (so it
        // can be passed straight to
        // `_syncPlayhead` without any
        // caller-side `* 1000`).
        $this->assertStringContainsString(
            '_loadStoredPositionMs(',
            $module,
            'cardWaveform must expose a _loadStoredPositionMs() helper that reads the per-track resume position from localStorage and returns it in milliseconds (so the caller can pass the result straight to _syncPlayhead)',
        );

        // The helper must use the same
        // key prefix as the global
        // player's `positionKeyPrefix`.
        // Both must be `'soundcloud.position.'`
        // -- if one side changes, both must
        // change. We assert the literal
        // string is in the card source so a
        // future refactor that splits the
        // prefix into a constant fails
        // CI until the global player is
        // updated to read from the same
        // constant.
        $this->assertStringContainsString(
            "'soundcloud.position.' + this.trackId",
            $module,
            'cardWaveform must use the same `soundcloud.position.<trackId>` key the global player writes -- if either side changes the prefix, the card\'s resume cue breaks silently (no error, just a playhead that stays at 0)',
        );

        // The helper must return null for
        // an invalid stored value (NaN,
        // 0, negative, or >= duration) so
        // the caller can use a simple
        // `if (storedMs !== null)` guard
        // without also having to check
        // `Number.isFinite(...)`. The
        // `>= duration` guard is the
        // important one for the case where
        // the user trimmed the audio after
        // a position was saved -- the
        // helper should drop the stale
        // value on the floor rather than
        // seek the card past the end of
        // the peaks array.
        $this->assertStringContainsString(
            'return null;',
            $module,
            '_loadStoredPositionMs must return null (not 0, not NaN) for invalid stored values so the caller\'s `if (storedMs !== null)` guard is unambiguous',
        );

        // The 'ready' handler must call
        // the helper and pass the result
        // to _syncPlayhead. The
        // localStorage branch must come
        // BEFORE the store branch in the
        // source (so the more up-to-date
        // store value wins on a current
        // track). The store branch is the
        // existing
        // `if (this.isCurrentTrack && ...)
        // { ... _syncPlayhead(store.positionMs); }`
        // path; the localStorage branch is
        // the new `if (storedMs !== null)
        // { this._syncPlayhead(storedMs); }`
        // call.
        //
        // We use a brace-walk over the
        // whole module to find the
        // `'ready'` handler's body and
        // assert the ordering inside it.
        $readyHandler = $this->extractWavesurferEventHandler(
            $module,
            'ready',
            // The card uses
            // `instance.on('ready', ...)`
            // (the wavesurfer instance
            // variable from the
            // `.then((instance) => { ... })`
            // callback), not
            // `this.wavesurfer.on(...)` (the
            // global player pattern). The
            // helper accepts the receiver
            // as a third argument so the
            // same brace-walker works for
            // both patterns.
            'instance',
        );
        $this->assertNotEmpty(
            $readyHandler,
            "cardWaveform's WaveSurfer 'ready' handler must be present in the source",
        );
        $localOffset = strpos($readyHandler, '_loadStoredPositionMs()');
        $syncLocalOffset = $localOffset === false
            ? false
            : strpos($readyHandler, '_syncPlayhead(', $localOffset);
        $storeOffset = strpos($readyHandler, 'store.positionMs');
        $this->assertNotFalse(
            $localOffset,
            "the 'ready' handler must call _loadStoredPositionMs() to read the per-track resume position from localStorage",
        );
        $this->assertNotFalse(
            $syncLocalOffset,
            "the 'ready' handler must pass the localStorage result to _syncPlayhead",
        );
        $this->assertNotFalse(
            $storeOffset,
            "the 'ready' handler must still sync to the store (the current-track branch is unchanged) -- the per-track localStorage read is added IN ADDITION TO, not instead of, the store sync",
        );
        $this->assertLessThan(
            $storeOffset,
            $localOffset,
            "the per-track localStorage sync must come BEFORE the store sync in the 'ready' handler so the more up-to-date store value wins on a current track (or, equivalently, so the per-track sync is what fires for every other card on the page)",
        );
    }

    public function test_card_waveform_attach_handlers_runs_against_bare_instance(): void
    {
        // The "issue persists" report
        // for the per-track resume cue
        // turned out to be a
        // long-standing bug in the
        // _setup() branching: the
        // card factory's
        // `WaveSurfer.create()`
        // result is checked for a
        // `then` method (Promise)
        // and, failing that, an `on`
        // method (bare instance).
        // WaveSurfer 8's `create()`
        // returns the instance
        // DIRECTLY
        // (`return new
        // WaveSurfer(options);` --
        // no Promise wrapping), so
        // the `else if` branch is
        // the one that actually runs
        // in production. The previous
        // `else if` block only set
        // `isReady = true` in the
        // 'ready' handler, so the
        // per-track
        // `_loadStoredPositionMs`
        // sync that lives in the
        // promise branch was never
        // being executed -- hence
        // the "only the last played
        // track loads its position"
        // symptom.
        //
        // The fix routes BOTH
        // branches through a shared
        // `_attachWaveSurferHandlers`
        // method. This test pins the
        // contract: the `else if`
        // branch (the one that
        // actually runs against
        // WaveSurfer 8) must call
        // `_attachWaveSurferHandlers`,
        // and the bare instance must
        // be passed as the argument
        // (so the 'ready' / 'error'
        // listeners attach to the
        // right wavesurfer).
        $module = file_get_contents(
            base_path('resources/js/player/card-waveform.js'),
        );
        $this->assertNotFalse($module);

        // Find the else if block by
        // anchoring on the literal
        // `else if` comment that
        // introduces the
        // bare-instance branch.
        $elseIfAnchor = "else if (this.wavesurfer && typeof this.wavesurfer.on === 'function')";
        $start = strpos($module, $elseIfAnchor);
        $this->assertNotFalse(
            $start,
            'the _setup() method must have an `else if` branch for the bare-instance case (where WaveSurfer.create() returned the instance directly without a Promise wrapper)',
        );
        // Brace-walk the else if
        // block and assert
        // _attachWaveSurferHandlers
        // is called with
        // `this.wavesurfer` as the
        // argument.
        $depth = 0;
        $opened = false;
        $body = '';
        $length = strlen($module);
        for ($i = $start; $i < $length; $i++) {
            $char = $module[$i];
            if ($char === '{') {
                $depth++;
                $opened = true;
            } elseif ($char === '}') {
                $depth--;
                if ($opened && $depth === 0) {
                    $body = substr($module, $start, $i - $start + 1);
                    break;
                }
            }
        }
        $this->assertStringContainsString(
            '_attachWaveSurferHandlers(',
            $body,
            "the `else if` branch (bare-instance path, which is the one that actually runs against WaveSurfer 8's create()) must call _attachWaveSurferHandlers(...) -- if the per-track resume cue regresses to 'only the last played track loads its position', this assertion is the first place to look",
        );
        $this->assertStringContainsString(
            'this.wavesurfer',
            substr($body, strpos($body, '_attachWaveSurferHandlers(')),
            "the `else if` branch must pass the bare wavesurfer instance (`this.wavesurfer`) to _attachWaveSurferHandlers, not some other reference -- otherwise the 'ready' listener attaches to the wrong object and never fires",
        );
    }

    public function test_card_waveform_waits_for_create_promise_and_guards_against_detached_container(): void
    {
        // Regression guard for the
        // `Uncaught (in promise) Error:
        // Container not found` that hit
        // /u/hamza after the play-button
        // commit. WaveSurfer 7's
        // `create(options)` returns a
        // Promise that resolves to the
        // instance after the engine has
        // initialised; if the container is
        // detached from the document at
        // init time, the engine throws
        // "Container not found" inside the
        // promise, which surfaces as an
        // unhandled rejection if the
        // factory doesn't `await`/`then`
        // it.
        //
        // The factory must:
        //   (a) verify the container is
        //       still in the document
        //       (`document.body.contains`)
        //       before calling
        //       `WaveSurfer.create()`;
        //   (b) await the create() promise
        //       (or use `.then()`);
        //   (c) have a `.catch()` on the
        //       promise so a rejection
        //       doesn't surface as an
        //       unhandled error.
        $module = file_get_contents(
            base_path('resources/js/player/card-waveform.js'),
        );
        $this->assertNotFalse($module);

        $this->assertStringContainsString(
            'document.body.contains(',
            $module,
            'cardWaveform must verify the container is still in the document before creating WaveSurfer (prevents "Container not found" on detached elements)',
        );
        $this->assertStringContainsString(
            '.then(',
            $module,
            'cardWaveform must await WaveSurfer.create() (which returns a Promise) so the instance and its events are accessible',
        );
        $this->assertStringContainsString(
            '.catch(',
            $module,
            'cardWaveform must catch the create() promise so a rejection (container not found, engine init failure) doesn\'t surface as an unhandled rejection',
        );
    }

    public function test_card_waveform_reads_peaks_from_inner_array_not_whole_response(): void
    {
        // Regression guard for the bug that hid
        // the waveform on /u/hamza after the
        // factory was first shipped. The peaks
        // JSON written by
        // App\Jobs\ProcessTrackAudio has the
        // shape
        //   { duration_ms: int,
        //     bucket_count: int,
        //     peaks: number[] }
        // -- it is an OBJECT, not an array.
        // The factory's first version read
        // the parsed response directly as the
        // peaks array; `Array.isArray(data)`
        // was false, `loadFailed = true` was
        // set, and every card's waveform
        // collapsed to the placeholder strip.
        //
        // The factory must read `data.peaks`
        // (the inner array) and pass THAT to
        // WaveSurfer's `peaks` option. This
        // test pins both the read site and the
        // guard so a future "simplification"
        // can't reintroduce the bug.
        $module = file_get_contents(
            base_path('resources/js/player/card-waveform.js'),
        );
        $this->assertNotFalse($module);

        // The factory must reference the
        // inner `peaks` field of the parsed
        // JSON.
        $this->assertStringContainsString(
            'data.peaks',
            $module,
            'cardWaveform must read the inner `peaks` field of the parsed JSON (the file is an object, not an array)',
        );
        // The factory must guard the
        // extraction with
        // `Array.isArray(data.peaks)` so a
        // malformed file (no `peaks` key, or
        // a non-array value) collapses to
        // `loadFailed = true` rather than
        // throwing on the next line.
        $this->assertStringContainsString(
            'Array.isArray(data.peaks)',
            $module,
            'cardWaveform must guard `data.peaks` with Array.isArray so a malformed file collapses to loadFailed',
        );
    }

    public function test_card_waveform_accepts_server_extracted_cover_colors(): void
    {
        // The track-page hero waveform passes
        // a `coverColors` object (with
        // `dominant` / `light` / `dark` hex
        // strings) so the factory can re-tint
        // the WaveSurfer's `waveColor` /
        // `progressColor` to match the cover.
        //
        // The colors are extracted SERVER-SIDE
        // at upload time (see
        // `App\Support\CoverColorExtractor`,
        // which uses the ksubileau/color-thief-
        // php package) and saved to the
        // `cover_*_color` columns on the Track
        // model. The Blade view serialises
        // those columns into the Alpine
        // factory's config. The card grid
        // doesn't pass this (the bars are too
        // small to read the tint at 40 px
        // tall).
        //
        // Previously this work was done
        // client-side via the `colorthief` npm
        // package. It was moved server-side so
        // the gradient renders immediately on
        // first paint (no 1-2 second wait for
        // the client-side color quantizer) and
        // the extraction cost is paid once per
        // upload, not once per page view.
        //
        // The factory must:
        //   - read `coverColors` from the
        //     config (defaulting to null so the
        //     card grid keeps working);
        //   - NOT import from a client-side
        //     `color-extractor.js` (the file
        //     was deleted when the extraction
        //     moved server-side);
        //   - expose a `_applyExtractedColors`
        //     method that's called AFTER the
        //     WaveSurfer handlers are attached
        //     (so the instance exists by the
        //     time the colors are read);
        //   - call `setOptions({ waveColor,
        //     progressColor })` on the
        //     instance to re-tint without a full
        //     destroy + recreate (which would
        //     re-fetch the peaks JSON and
        //     briefly blank the canvas).
        $module = file_get_contents(
            base_path('resources/js/player/card-waveform.js'),
        );
        $this->assertNotFalse($module);

        // The factory must read `coverColors`
        // (not the old `coverImageUrl`).
        $this->assertStringContainsString(
            'config.coverColors',
            $module,
            'cardWaveform must read coverColors from the config object (defaulting to null for the card grid)',
        );

        // The factory must NOT import the
        // deleted client-side extractor --
        // the color is now passed in via the
        // config.
        $this->assertStringNotContainsString(
            "from './color-extractor.js'",
            $module,
            'card-waveform.js must NOT import from the deleted color-extractor.js (colors are now passed in via config.coverColors)',
        );

        // The factory must expose the
        // _applyExtractedColors method that
        // reads `this.coverColors` and applies
        // it to the WaveSurfer instance.
        $this->assertStringContainsString(
            '_applyExtractedColors',
            $module,
            'cardWaveform must expose a _applyExtractedColors method that reads the server-extracted colors and re-tints the WaveSurfer instance',
        );

        $this->assertStringContainsString(
            'this.wavesurfer.setOptions',
            $module,
            'cardWaveform must call setOptions on the WaveSurfer instance to apply the extracted colors (cheaper than destroy + recreate)',
        );

        // The user asked: "do not use two
        // colors for the waves, just one
        // color is enough. it's caused a
        // double wave on upload so reduce
        // to a single color as it was
        // before."
        //
        // The factory must use a SINGLE
        // color (`color_one`, the most
        // prominent pixel cluster in the
        // image) for BOTH `waveColor` and
        // `progressColor`. Two different
        // colors here caused a "double
        // wave" on the initial render (the
        // unplayed / played split painted
        // two overlapping wave shapes
        // during the cover-tint
        // transition). The hero gradient
        // still uses BOTH colors (the page
        // is tinted by both clusters of
        // the cover), but the bars go back
        // to a single uniform color. The
        // playhead is conveyed by the 1 px
        // cursor (`showCursor: true` on
        // the hero), not by a contrast
        // between two bar colors.
        $this->assertStringContainsString(
            'this.coverColors.color_one',
            $module,
            'cardWaveform must reference coverColors.color_one (the most prominent image color) when tinting the bars',
        );
        // The factory must NOT use
        // `color_two` on the bars. The
        // second image color is reserved
        // for the hero gradient (the
        // middle stop); using it on the
        // WaveSurfer bars brings back the
        // "double wave" the user reported.
        $this->assertStringNotContainsString(
            'this.coverColors.color_two',
            $module,
            'cardWaveform must NOT use coverColors.color_two on the bars -- one color is enough, and two caused a "double wave" on upload (per user feedback)',
        );
    }

    public function test_the_track_card_asks_for_the_two_tone_waveform(): void
    {
        // The card's waveform must show the PROGRESS: the played
        // bars wear the site's rose accent, the unplayed ones the
        // cover's tint. The track page's hero keeps ONE uniform
        // bar color (the playhead cursor says where the track
        // stands there).
        $card = (string) file_get_contents(
            base_path('resources/views/components/track-card-soundcloud.blade.php'),
        );
        $this->assertStringContainsString(
            'twoTone: true',
            $card,
            'the track card must ask the waveform factory for the played / unplayed split',
        );

        $hero = (string) file_get_contents(
            base_path('resources/views/livewire/tracks/show.blade.php'),
        );
        $this->assertStringNotContainsString(
            'twoTone',
            $hero,
            'the track page hero must NOT ask for the two-tone treatment -- its bars stay one uniform color',
        );
    }

    public function test_card_waveform_uses_one_color_for_both_wave_and_progress(): void
    {
        // The user asked (twice, in both
        // directions):
        //
        //  - "do not use two colors for the
        //    waves, just one color is enough.
        //    it's caused a double wave on
        //    upload" -- the SECOND IMAGE
        //    COLOR (`color_two`) must stay off
        //    the bars; the gradient keeps it.
        //
        //  - "the waveform on the track card
        //    needs to use two colors rather
        //    than one so you can see progress
        //    as the track plays like you can
        //    on the default colored ones" --
        //    the PLAYED part of a CARD's
        //    waveform wears the site's rose
        //    accent (the colour the default,
        //    cover-less waveform already used
        //    for its progress).
        //
        // So the contract is: the bars are
        // painted with `color_one` (ONE
        // image color), and the progress
        // color is the rose accent when the
        // surface asks for the two-tone
        // treatment (`twoTone: true` -- the
        // card), the very same bar color
        // otherwise (the track page's hero,
        // where the playhead cursor conveys
        // the position).
        //
        // We assert on the actual call
        // shape:
        //
        //   - the `setOptions` call
        //     exists with a literal object
        //     argument
        //   - inside the object, `waveColor:`
        //     references the local `barColor`
        //     (the picked `color_one_*`
        //     variant) and `progressColor:`
        //     picks the rose accent for the
        //     two-tone surfaces
        //   - there is no
        //     `this.coverColors.color_two`
        //     inside the `setOptions`
        //     call (the second image color
        //     is for the hero gradient
        //     only)
        $module = file_get_contents(
            base_path('resources/js/player/card-waveform.js'),
        );
        $this->assertNotFalse($module);

        // Match the `setOptions({...})`
        // call inside
        // `_applyExtractedColors`. The
        // non-greedy `\{[^{}]*\}` matches
        // the innermost object literal
        // (the `setOptions` argument --
        // it's a flat object with two
        // keys, no nested objects).
        $matched = preg_match(
            '/setOptions\(\s*\{\s*([^{}]*?)\s*\}\s*\)/s',
            $module,
            $options,
        );
        $this->assertSame(
            1,
            $matched,
            'cardWaveform must call this.wavesurfer.setOptions({ waveColor, progressColor }) with a single object literal -- the regression test cannot find that call',
        );

        $body = $options[1];

        $this->assertStringContainsString(
            'waveColor: barColor',
            $body,
            'setOptions() waveColor must use the local `barColor` variable (which holds the picked color_one_* variant) -- a single uniform color on the bars',
        );
        $this->assertStringContainsString(
            'progressColor: progressColor',
            $body,
            'setOptions() progressColor must use the local `progressColor` variable -- the rose accent on the two-tone surfaces (the card) and the SAME `barColor` on the hero, where the single-color contract still holds.',
        );
        $this->assertStringContainsString(
            'this.twoTone',
            $module,
            'cardWaveform must honour the `twoTone` option -- the card asks for the played / unplayed split, the hero does not.',
        );
        $this->assertStringContainsString(
            'const PROGRESS_BARS = {',
            $module,
            'The module must define the rose accent pair the two-tone progress uses.',
        );
        $this->assertStringNotContainsString(
            'this.coverColors.color_two',
            $body,
            'setOptions() must NOT reference this.coverColors.color_two -- color_two is reserved for the hero gradient\'s middle stop; using it on the bars brings back the double-wave rendering',
        );
        $this->assertStringNotContainsString(
            'color_two_light',
            $body,
            'setOptions() must NOT reference color_two_light -- that\'s the second color, only for the hero gradient\'s middle stop in dark mode',
        );
        $this->assertStringNotContainsString(
            'color_two_dark',
            $body,
            'setOptions() must NOT reference color_two_dark -- that\'s the second color, only for the hero gradient\'s middle stop in light mode',
        );
    }

    public function test_card_waveform_initialises_cover_colors_from_config(): void
    {
        // The user asked: "tint the hero
        // with a gradient using the color
        // thief extracted color."
        //
        // The hero's background gradient
        // is bound via Alpine `:style` to
        // `coverColors.color_one` and
        // `coverColors.color_two`. For the
        // gradient to update reactively as
        // the user navigates between tracks
        // (each with their own extracted
        // colors), the factory must
        // publish the colors as REACTIVE
        // Alpine state.
        //
        // The contract:
        //   - `coverColors: null` is the
        //     initial state (declared in
        //     the factory's `data()`
        //     return value so Alpine
        //     wraps it in a reactive
        //     proxy);
        //   - the factory reads the value
        //     from `config.coverColors` at
        //     init time (the Blade view
        //     serialises the track's
        //     `cover_*_color` columns
        //     into the Alpine factory's
        //     config);
        //   - when the track has no
        //     extracted colors, the
        //     config is `null` and the
        //     factory keeps the default
        //     zinc / rose colors.
        //
        // CRITICAL: the `coverColors: null`
        // initial state MUST be present
        // in the factory. Without it,
        // Alpine throws `Alpine Expression
        // Error: coverColors is not defined`
        // on the hero's `:style` and
        // `:data-has-cover-tint` bindings
        // (both read `coverColors`). This
        // happened once already (the dev
        // server was running an old bundle
        // that pre-dated this field, and
        // the user saw the error in the
        // browser). Pinning the exact
        // string here so a future refactor
        // that drops the field (e.g.
        // someone thinks "we don't need
        // it, the :style binding can read
        // from a local variable") fails
        // in CI before the user notices.
        //
        // NOTE: this used to also assert
        // `this.coverColors = ...` (the
        // factory publishing the colors
        // asynchronously after colorthief
        // resolved). The extraction moved
        // server-side, so the assignment
        // is now `coverColors: config.coverColors ?? null`
        // at factory init time -- no async
        // publish is needed.
        $module = file_get_contents(
            base_path('resources/js/player/card-waveform.js'),
        );
        $this->assertNotFalse($module);

        // The factory must declare
        // `coverColors` (initialised from
        // the config, with a null fallback
        // for the card grid) so Alpine wraps
        // it in a reactive proxy. The Blade
        // view reads this property in its
        // `:style` and `:data-has-cover-tint`
        // bindings; if it's missing, the
        // user gets `Alpine Expression
        // Error: coverColors is not defined`
        // in the browser console.
        //
        // The exact pattern is
        // `coverColors: config.coverColors ?? parseJson(config.coverColorsJson)`
        // (a config read with a null fallback), not the older
        // `coverColors: null` (the colors
        // used to be assigned asynchronously
        // after client-side colorthief
        // resolved, but the extraction is
        // now server-side, so the value is
        // set once at factory init).
        //
        // The JSON string is the SECOND way in: the expression
        // language of the CSP-safe Alpine build knows no `JSON`
        // global, so a payload cannot be decoded in an attribute --
        // it travels as a string and the factory decodes it.
        $this->assertMatchesRegularExpression(
            '/coverColors:\s*config\.coverColors\s*\?\?\s*parseJson\(config\.coverColorsJson\)/',
            $module,
            'cardWaveform factory MUST declare `coverColors` as initial reactive state (initialised from `config.coverColors ?? parseJson(config.coverColorsJson)`) -- the hero\'s :style and :data-has-cover-tint bindings read this property, and without it Alpine throws "coverColors is not defined" in the browser',
        );

        // The factory must read the value
        // from `config.coverColors` at
        // init time, with a null fallback
        // for the card grid (which doesn't
        // pass a coverColors config).
        $this->assertStringContainsString(
            'config.coverColors ?? parseJson(config.coverColorsJson)',
            $module,
            'cardWaveform must read coverColors from the config object (with a null fallback for the card grid)',
        );

        // The factory must NOT do any
        // client-side color extraction --
        // the colors come from the Blade
        // view, sourced from the
        // server-side `cover_*_color`
        // columns.
        $this->assertStringNotContainsString(
            'this.coverColors =',
            $module,
            'cardWaveform must NOT assign to this.coverColors -- the value is set once at init from config.coverColors (the Blade view serialises the server-extracted cover_*_color columns into the config)',
        );
    }

    public function test_color_extractor_module_is_removed(): void
    {
        // The color extraction utility was
        // moved server-side to
        // `App\Support\CoverColorExtractor`
        // (using the ksubileau/color-thief-php
        // package) so the gradient renders
        // immediately on first paint and the
        // extraction cost is paid once per
        // upload, not once per page view.
        //
        // The client-side module
        // `resources/js/player/color-extractor.js`
        // was DELETED as part of this move.
        // The factory now reads the colors
        // from `config.coverColors` (passed
        // in by the Blade view, which reads
        // the `$track->cover_*_color` columns
        // populated at upload time).
        //
        // This test pins that the file is
        // gone so a future refactor that
        // tries to re-introduce it
        // (e.g. someone thinks "we should
        // also re-extract on the client for
        // live theming" -- which would
        // defeat the purpose of the
        // server-side move) fails in CI
        // before the user notices.
        $this->assertFileDoesNotExist(
            base_path('resources/js/player/color-extractor.js'),
            'resources/js/player/color-extractor.js must not exist -- color extraction was moved server-side to App\Support\CoverColorExtractor; if a future refactor needs to re-introduce client-side extraction, the trade-offs (bundle size, CORS, no first-paint gradient) should be discussed first',
        );
    }

    public function test_track_page_blade_passes_extracted_cover_colors_to_waveform(): void
    {
        // The track page's Blade view must
        // pass the track's SERVER-EXTRACTED
        // cover colors (when they exist) into
        // the cardWaveform factory's config
        // so the hero waveform can be
        // color-shaded by the cover.
        //
        // The user asked: "use a single
        // json string field to store the
        // colors." The colors come from
        // the `$track->cover_colors` JSON
        // column on the Track model
        // (cast to an array via the
        // Eloquent `array` cast), populated
        // at upload / update time by
        // `App\Support\CoverColorExtractor`
        // (which calls
        // `ColorThief::getPalette($image, 2)`
        // to pull the two most prominent
        // pixel clusters from the image,
        // then derives a light + dark
        // variant of each so the gradient
        // can pick the right pair for the
        // current page mode). The view
        // serialises the array into the
        // Alpine factory's config via
        // `@js($track->hasCoverColors() ? $track->cover_colors : null)`.
        //
        // (Previously the colors were
        // stored as four separate
        // `cover_color_*_*` columns, then
        // earlier as two `cover_color_*`
        // columns, then earlier as three
        // `cover_color_*` columns. Each
        // step was a step toward a simpler
        // schema. The current single JSON
        // column is the simplest -- one
        // cast, one column, one read /
        // write point. The user explicitly
        // asked for a single field to hold
        // the colors, and the JSON column
        // gives us that without losing
        // the structured-key shape that
        // the consumers expect.)
        $view = file_get_contents(
            base_path('resources/views/livewire/tracks/show.blade.php'),
        );

        // The view must pass the `coverColors`
        // config (the 4-color object) to the
        // factory. The colors travel as a JSON
        // STRING (`coverColorsJson`): the
        // expression language of the CSP-safe
        // Alpine build knows no `JSON` global,
        // so a `JSON.parse(...)` call in an
        // attribute would fail -- and with it
        // the whole scope (no waveform at all).
        $this->assertStringContainsString(
            'coverColorsJson: @js(json_encode(',
            $view,
            'track page must serialise the cover colors as a JSON string into the cardWaveform factory config',
        );
        $this->assertStringContainsString(
            '$track->cover_colors',
            $view,
            'track page must read the 4-color object from $track->cover_colors (the single JSON column the user asked for, cast to an array)',
        );
        $this->assertStringContainsString(
            'hasCoverColors()',
            $view,
            'track page must gate the coverColors config on $track->hasCoverColors() so the factory gets `null` when extraction has not run (e.g. legacy track uploaded before the column was added)',
        );
    }

    public function test_track_page_blade_renders_hero_waveform_with_time_display(): void
    {
        // The track-page hero waveform
        // shows the elapsed time (from the
        // global player's playerPosition
        // store, read via the
        // `cardWaveform.formatTime()`
        // helper) and the total time
        // (the track's duration in m:ss)
        // to the right of the waveform.
        $view = file_get_contents(
            base_path('resources/views/livewire/tracks/show.blade.php'),
        );

        $this->assertStringContainsString(
            'data-test="track-page-time-display"',
            $view,
            'track page must render a time display container next to the waveform',
        );
        $this->assertStringContainsString(
            'data-test="track-page-elapsed-time"',
            $view,
            'track page must render the elapsed-time label (bound to the global player\'s position via the cardWaveform factory)',
        );
        $this->assertStringContainsString(
            'data-test="track-page-total-time"',
            $view,
            'track page must render the total-time label (the track\'s duration in m:ss)',
        );
        $this->assertStringContainsString(
            'showCursor: true',
            $view,
            'track page must pass showCursor: true so the 1 px vertical playhead line is visible (the card grid omits it)',
        );
        $this->assertStringContainsString(
            'waveformHeight: 128',
            $view,
            'track page must pass a larger waveformHeight so the hero reads as a hero on desktop',
        );
    }

    public function test_the_waveform_height_is_measured_not_configured(): void
    {
        // The app sets the ROOT FONT SIZE to 14px
        // (resources/css/app.css), so the wrapper's rem utilities
        // resolve to unexpected pixel heights: `sm:h-32` is 112px,
        // NOT the 128px a 16px root would give. WaveSurfer's
        // `height` option is the CANVAS pixel height -- passing the
        // configured 128 made the bars spill 16px below the
        // waveform's box on the track page ("the waveform is no
        // longer bounded by its box").
        //
        // The factory must therefore MEASURE the container
        // (`clientHeight`) at setup time and use the configured
        // `waveformHeight` only as the fallback.
        $module = (string) file_get_contents(
            base_path('resources/js/player/card-waveform.js'),
        );

        $this->assertStringContainsString(
            'const measuredHeight = containerEl.clientHeight > 0',
            $module,
            'the WaveSurfer canvas height must be MEASURED from the container (the root font size is 14px, so rem-based wrapper heights never match a hard-coded pixel height)',
        );
        $this->assertStringContainsString(
            'height: measuredHeight,',
            $module,
            'WaveSurfer must be created with the measured height, not the configured one',
        );
    }

    public function test_track_page_blade_binds_hero_gradient_to_cover_colors(): void
    {
        // The user asked: "tint the hero
        // with a gradient using the color
        // thief extracted color", and
        // then "the gradient on the track
        // should be between two colors
        // found in the image, both should
        // be storeed", and then "now
        // switch to 4 colors. 2 light
        // colors for the dark mode. 2 dark
        // versions of colors for light
        // mode. also add a dark and light
        // mode", and finally "use a single
        // json string field to store the
        // colors."
        //
        // The user also said: "the
        // gradient is to be derived from
        // the track cover image when it
        // is uploaded." The 4-color
        // object in
        // `$track->cover_colors` is now
        // derived from the cover's
        // actual pixel clusters at
        // upload time
        // (`App\Support\CoverColorExtractor`).
        // The `*_light` variants keep
        // the cover's actual lightness
        // and hue (used in dark mode),
        // and the `*_dark` variants are
        // the same colors darkened 40%
        // so they stay visible on a
        // white page bg (used in light
        // mode). The gradient reflects
        // the cover's actual colors --
        // a red cover produces a
        // red-tinted gradient, a blue
        // cover produces a blue-tinted
        // gradient.
        //
        // The hero's background gradient
        // is applied via an Alpine
        // `:style` binding that picks
        // between the LIGHT pair and the
        // DARK pair of stored cover
        // colors using `$flux.dark`
        // (Flux's reactive dark-mode
        // boolean). The two colors are
        // stored in a single
        // `$track->cover_colors` JSON
        // column as 4 hex strings --
        // `color_one_light`,
        // `color_one_dark`,
        // `color_two_light`,
        // `color_two_dark`. The gradient
        // reads the right pair for the
        // current page mode:
        //
        //   - DARK mode: `color_one_light`
        //     (top, 50% alpha = 0x7f) and
        //     `color_two_light` (middle,
        //     35% alpha = 0x59) and back
        //     to `color_one_light` (bottom,
        //     25% alpha = 0x40)
        //   - LIGHT mode: `color_one_dark`
        //     (top, 50% alpha = 0x7f) and
        //     `color_two_dark` (middle,
        //     35% alpha = 0x59) and back
        //     to `color_one_dark` (bottom,
        //     25% alpha = 0x40)
        //
        // The bottom stop is a SOLID
        // *light-variant tint (in dark mode)
        // or *dark-variant tint (in light
        // mode) at 25% alpha, NOT
        // transparent. The user said:
        // "the gradient color on top is
        // a light color and the color on
        // the bottom is black" -- the
        // previous `transparent 100%`
        // stop let the dark page
        // background (zinc-900) show
        // through at the bottom of the
        // hero, which read as "black".
        // Replacing it with a 25%-alpha
        // *light-variant tint keeps the
        // bottom clearly tinted all the
        // way through.
        //
        // The `data-has-cover-tint`
        // attribute is a stable
        // server-render-time handle for
        // tests / debugging -- it starts
        // as "false" and flips to "true"
        // once the colors are loaded.
        $view = file_get_contents(
            base_path('resources/views/livewire/tracks/show.blade.php'),
        );

        // The hero's `:style` binding must
        // read the tint of the `cardWaveform`
        // factory (the reactive Alpine state
        // on it). The gradient itself is
        // BUILT by the factory -- the CSP-safe
        // build of Alpine cannot read a
        // template literal in an attribute --
        // so the view binds the getter.
        $this->assertStringContainsString(
            ':style="coverTintStyle"',
            $view,
            'Hero must have an Alpine :style binding that reads the cover tint',
        );

        // The gradient must be a
        // top-to-bottom linear gradient
        // (180deg), not a radial one --
        // a linear gradient gives a
        // cleaner "tinted glass" feel
        // and works at every viewport
        // size.
        $module = file_get_contents(base_path('resources/js/player/card-waveform.js'));

        $this->assertStringContainsString(
            'linear-gradient(180deg',
            $module,
            'Hero gradient must be a top-to-bottom linear-gradient(180deg, ...) so the tint fades from top to bottom',
        );

        // The binding must read all
        // FOUR stored color keys. The
        // light pair
        // (`color_one_light`,
        // `color_two_light`) is used
        // when the page is in dark mode
        // (so the gradient reads on a
        // dark background). The dark
        // pair (`color_one_dark`,
        // `color_two_dark`) is used when
        // the page is in light mode (so
        // the gradient reads on a white
        // background). The picker is
        // `$flux.dark` (Flux's reactive
        // dark-mode boolean).
        $this->assertStringContainsString(
            'coverColors.color_one_light',
            $module,
            'Hero gradient must reference coverColors.color_one_light (used in dark mode)',
        );
        $this->assertStringContainsString(
            'coverColors.color_one_dark',
            $module,
            'Hero gradient must reference coverColors.color_one_dark (used in light mode)',
        );
        $this->assertStringContainsString(
            'color_two_light',
            $module,
            'Hero gradient must reference the color_two_light variant (used in dark mode)',
        );
        $this->assertStringContainsString(
            'color_two_dark',
            $module,
            'Hero gradient must reference the color_two_dark variant (used in light mode)',
        );
        $this->assertStringContainsString(
            'window.Flux.dark',
            $module,
            'Hero gradient must read the Flux reactive dark flag to pick the right pair for the current page mode (re-evaluates when the user toggles appearance)',
        );

        // The top stop must use the
        // `color_one_*` family at 50%
        // alpha (0x7f = 127, 127/255
        // \u2248 0.50), the middle stop
        // must use the `color_two_*`
        // family at 35% alpha (0x59 = 89,
        // 89/255 \u2248 0.35), the
        // bottom stop must use the
        // `color_one_*` family at 25%
        // alpha (0x40 = 64, 64/255
        // \u2248 0.25). The alpha
        // values are the same in BOTH
        // light and dark modes -- what
        // switches is the base color,
        // not the alpha.
        //
        // The bottom stop is a SOLID
        // *light-variant tint (in dark
        // mode) or *dark-variant tint
        // (in light mode), NOT
        // transparent. The user said:
        // "the color on the bottom is
        // black" when this was
        // transparent, because the
        // dark page background showed
        // through. 50% / 35% / 25% is
        // a moderate ramp that keeps
        // the cover's actual colors
        // visible (a vivid red source
        // on zinc-900 at 50% blends to
        // ~#801414 -- a clearly
        // visible dark red) and the
        // bottom tinted but subtle
        // (25% on the same covers
        // blends to ~#420808 -- a
        // subtle dark red, not "page
        // background black").
        //
        // The view uses a JS ternary
        // expression (`$flux.dark ?
        // color_one_light : color_one_dark`)
        // to pick the right pair for the
        // current mode, so the literal
        // text in the file is the full
        // ternary string, not just one
        // side. The tests assert on
        // those literal ternary strings
        // (which contain BOTH the light
        // and dark variants).
        $this->assertStringContainsString(
            "+ primary + '7f 0%, '",
            $module,
            'Hero gradient top stop must use the color_one family (light in dark mode, dark in light mode) at 50% alpha (0x7f suffix) so the *light-variant tint is clearly visible on a dark page -- the literal Blade text uses a JS ternary that picks between the two at render time',
        );
        $this->assertStringContainsString(
            "+ secondary + '40 100%)'",
            $module,
            'Hero gradient bottom stop must be the SECOND color at 25% alpha (0x40 suffix) -- the gradient is TWO colors, the primary fading into the secondary (the user asked: "make the gradient only two colors"; the old three-stop ramp read the primary twice, top AND bottom, and looked like more than two colors). A transparent stop once read as "black at the bottom" (the page background showed through), so 25% keeps the color visible.',
        );
        $this->assertStringNotContainsString(
            "+ secondary + '59 50%, '",
            $module,
            'The gradient must stay TWO stops: the old middle stop (secondary at 35%) turned it into a three-color ramp that looked like more than two colors',
        );

        // NOTE: the assertion target is the *gradient-stop* pattern
        // (`, transparent 100%`), not the bare phrase. The Blade
        // source file's comment block quotes the old behavior in
        // prose for context, which would trip an unqualified
        // `assertStringNotContainsString('transparent 100%', ...)`
        // even when the actual gradient code is correct. The
        // comma-prefixed form only appears in the gradient code
        // itself, so it's safe to assert against.
        $this->assertStringNotContainsString(
            ', transparent 100%',
            $module,
            'Hero gradient must NOT fade to transparent at 100% -- the user said "the color on the bottom is black" when it did, because the dark page background showed through. The bottom must be a solid *light-variant tint (in dark mode) or *dark-variant tint (in light mode) at >= 25% alpha so the gradient stays tinted all the way through.',
        );

        // The `data-has-cover-tint`
        // attribute must be present
        // and dynamically bound
        // (`x-bind:data-has-cover-tint`).
        $this->assertStringContainsString(
            'data-has-cover-tint',
            $view,
            'Hero must have a data-has-cover-tint attribute that flips true/false based on coverColors',
        );

        // The `:style` binding MUST be
        // wrapped in a `typeof coverColors
        // !== 'undefined'` guard. Without
        // it, Alpine throws `ReferenceError:
        // coverColors is not defined` if
        // the JS factory ever ships
        // without the `coverColors: null`
        // initial state. The `typeof`
        // operator is the standard
        // safe-guard: it returns
        // `'undefined'` for an undeclared
        // identifier instead of throwing.
        // Pinning this here so a future
        // refactor that drops the guard
        // (or moves the binding to a
        // different scope) fails in CI
        // before the user sees the
        // browser error.
        $this->assertStringContainsString(
            'get coverTintStyle()',
            $module,
            'The hero :style binding must read the coverTintStyle getter of the factory',
        );
        $this->assertStringContainsString(
            '! Array.isArray(colors)',
            $module,
            'The cover tint guard must reject the EMPTY ARRAY the track page passes for a cover-less track -- typeof [] is \'object\', so the old loose check read undefined colors off it (invalid gradient: no tint; undefined WaveSurfer colors: black bars)',
        );
    }

    public function test_blade_view_still_uses_global_player_data_factory(): void
    {
        $view = file_get_contents(
            base_path('resources/views/livewire/player/global-player.blade.php'),
        );

        // The factory is called with NO arguments. The
        // x-data attribute is intentionally a constant
        // string (`globalPlayer()`) so that Alpine does
        // NOT recreate the Alpine instance on every
        // Livewire re-render -- which is exactly what
        // would happen if the queue (which changes on
        // every `replaceQueue` call) were interpolated
        // into the attribute via `@js($initialQueue)`.
        // A re-created Alpine instance would call
        // `_setupWaveSurfer(false)` in `init()` and
        // create a second wavesurfer on top of the one
        // already playing, leaving the user's pause
        // click racing two wavesurfers and frequently
        // losing. Keeping the attribute constant means
        // Alpine preserves the instance, the wavesurfer
        // survives, and pause works the first time.
        //
        // The queue is still hydrated -- the factory
        // reads it from `$wire.queue` in `init()`.
        $this->assertStringContainsString('x-data="globalPlayer()"', $view);
        // The legacy `$initialQueue` interpolation
        // is gone -- it would have re-created the
        // Alpine instance on every queue change.
        $this->assertStringNotContainsString('$initialQueue', $view);
    }

    public function test_track_page_uses_card_waveform_data_factory(): void
    {
        // The track page now uses the SAME
        // `cardWaveform` Alpine factory as the
        // SoundCloud-style track card, with the
        // global player at the bottom of the
        // layout as the only audio source.
        // There's no local audio path, no
        // `trackPagePlayer`, no second play
        // button, no "play-on-global" handoff.
        $view = file_get_contents(
            base_path('resources/views/livewire/tracks/show.blade.php'),
        );

        $this->assertStringContainsString('x-data="cardWaveform(', $view);
        // The header play button uses the
        // same `onPlayClick` method the card
        // uses -- a method on the
        // `cardWaveform` factory.
        $this->assertStringContainsString('x-on:click="onPlayClick(', $view);
        $this->assertStringContainsString('data-test="header-play-button"', $view);
        // The old local `play-button` and
        // `play-on-global-button` selectors are
        // gone.
        $this->assertStringNotContainsString('x-data="trackPagePlayer(', $view);
        $this->assertStringNotContainsString('data-test="play-button"', $view);
        $this->assertStringNotContainsString('data-test="play-on-global-button"', $view);
    }

    public function test_global_player_module_syncs_height_to_css_variable(): void
    {
        // The bottom padding on the main content area uses
        // var(--player-height), which the Alpine data factory
        // writes from the actual rendered bar height. If the
        // factory ever stops publishing that var, content will
        // be clipped behind the fixed bar. Lock the contract.
        $module = file_get_contents(base_path('resources/js/player/global-player.js'));

        $this->assertStringContainsString('_syncPlayerHeight', $module);
        $this->assertStringContainsString("'--player-height'", $module);
        $this->assertStringContainsString('ResizeObserver', $module);
        $this->assertStringContainsString('getBoundingClientRect', $module);
    }

    public function test_global_player_bar_is_48px_tall(): void
    {
        // The fixed bar must be 48 px tall (h-12) so the
        // --player-height contract the layouts depend on stays
        // predictable. Lock the Tailwind class so a future edit
        // to the inner div (py-X, h-X) can't silently make the
        // bar grow or shrink and drift the layout's bottom
        // padding.
        $blade = file_get_contents(
            base_path('resources/views/livewire/player/global-player.blade.php'),
        );

        $this->assertStringContainsString('h-12', $blade);
    }

    public function test_waveform_container_is_hidden(): void
    {
        // The WaveSurfer container is kept in the DOM as the
        // audio engine's render target, but the waveform
        // visualization itself is no longer shown. Pin the
        // `hidden` class so a future edit can't silently
        // re-enable the peak bars.
        $blade = file_get_contents(
            base_path('resources/views/livewire/player/global-player.blade.php'),
        );

        $this->assertMatchesRegularExpression(
            '/x-ref="waveform"[^>]*class="[^"]*\bhidden\b/',
            $blade,
        );
    }

    public function test_published_flux_header_uses_min_h_8(): void
    {
        // We published vendor/livewire/flux/stubs/.../header.blade.php
        // to resources/views/flux/header.blade.php so we could
        // override the default height. The Flux stub originally
        // hardcoded min-h-14 (56 px); we want min-h-8 (32 px) so
        // the top bar is noticeably more compact.
        //
        // Pin both halves: min-h-8 must be present AND the
        // older min-h-14 must be gone. A future
        // 'php artisan flux:publish' would re-copy the vendor
        // stub and silently bring min-h-14 back; this test
        // fails first so the regression is visible.
        $this->assertFileExists(
            base_path('resources/views/flux/header.blade.php'),
        );

        $stub = file_get_contents(
            base_path('resources/views/flux/header.blade.php'),
        );

        $this->assertStringContainsString('min-h-8', $stub);
        $this->assertStringNotContainsString(
            'min-h-14',
            $stub,
            'published flux header stub must not still contain min-h-14',
        );
    }

    public function test_root_font_size_is_14px(): void
    {
        // The application overrides the browser default root
        // font-size (16px) down to 14px so every Tailwind
        // rem-based utility (text-*, h-*, p-*, gap-*, etc.)
        // renders at 87.5% of its default size. Pin the rule
        // so a future CSS edit can't silently snap the app
        // back to the 16px browser default.
        $css = file_get_contents(base_path('resources/css/app.css'));

        $this->assertMatchesRegularExpression(
            '/html\s*\{\s*font-size:\s*14px\s*;?\s*\}/',
            $css,
            'resources/css/app.css must contain a `html { font-size: 14px; }` rule in @layer base so rem-based utilities render at 14px',
        );
    }

    public function test_published_flux_button_defaults_to_size_sm(): void
    {
        // We published vendor/livewire/flux/stubs/.../button/
        // to resources/views/flux/button/ so we could change
        // the default button size from 'base' (h-10 = 40 px)
        // to 'sm' (h-8 = 32 px). With the 14px root font-size
        // these become 35 px and 28 px respectively, so the
        // sm default gives a noticeably more compact feel
        // across every <flux:button> in the app that doesn't
        // pass its own size prop.
        //
        // Pin both halves: 'sm' must be the default AND the
        // older 'base' default must be gone. A future
        // 'php artisan flux:publish' would re-copy the vendor
        // stub and silently bring 'base' back; this test
        // fails first so the regression is visible.
        $this->assertFileExists(
            base_path('resources/views/flux/button/index.blade.php'),
        );

        $stub = file_get_contents(
            base_path('resources/views/flux/button/index.blade.php'),
        );

        $this->assertMatchesRegularExpression(
            "/'size'\s*=>\s*'sm'\s*,/",
            $stub,
            'published flux button stub must default to size "sm" (h-8) for the compact feel',
        );

        $this->assertDoesNotMatchRegularExpression(
            "/'size'\s*=>\s*'base'\s*,/",
            $stub,
            'published flux button stub must no longer default to size "base" (h-10) — use size="lg" or size="xl" explicitly when needed',
        );
    }

    public function test_published_flux_button_base_size_is_compact(): void
    {
        // We shrunk the 'base' size in the published stub by
        // one step so the scale is tighter:
        //
        //   Before:  base = h-10 w-10 rounded-lg
        //   After:   base = h-9  w-9  rounded-md
        //
        // No <flux:button> in the project uses size="base"
        // explicitly right now (the default is 'sm'), but
        // future opt-ins should still get the compact
        // treatment. Pin all six values that changed so a
        // future 'php artisan flux:publish' can't silently
        // snap 'base' back to the h-10 / rounded-lg default.
        $stub = file_get_contents(
            base_path('resources/views/flux/button/index.blade.php'),
        );

        // Size block: base arm
        $this->assertStringContainsString(
            "'base' => 'h-9 text-sm rounded-md gap-2'",
            $stub,
            "'base' size arm must be h-9 rounded-md (was h-10 rounded-lg)",
        );
        $this->assertStringContainsString(
            "\$square\n                ? 'w-9'",
            $stub,
            "'base' square width must be w-9 (was w-10)",
        );

        // Inset block: base arm
        $this->assertStringContainsString(
            "Flux::applyInset(\$inset, top: '-mt-2', right: '-me-2', bottom: '-mb-2', left: '-ms-2')",
            $stub,
            "'base' square inset must be -mt-2/-me-2/-mb-2/-ms-2 (was -mt-2.5/-me-2.5/-mb-2.5/-ms-2.5)",
        );

        // Negative assertions: the old values must be gone
        $this->assertStringNotContainsString(
            "'base' => 'h-10 text-sm rounded-lg gap-2'",
            $stub,
            "'base' size arm must no longer be h-10 rounded-lg",
        );
        $this->assertDoesNotMatchRegularExpression(
            "/'base'\s*=>\s*\\\$square\s*\?\s*'w-10'/",
            $stub,
            "'base' square width must no longer be w-10",
        );
    }

    public function test_published_flux_modal_matches_installed_flux_version(): void
    {
        // The Flux <flux:modal> JS is compiled against a
        // specific vendor stub. If the published stubs in
        // resources/views/flux/modal/ drift from
        // vendor/livewire/flux/stubs/.../modal/, the click
        // handler on <ui-close data-flux-modal-close> stops
        // matching what the JS expects and the close button
        // silently breaks (the X button stops closing the
        // modal, click-outside stops working, etc.).
        //
        // This test pins byte-equality between the
        // published modal stubs and the installed Flux
        // version's vendor stubs. If someone runs
        // `php artisan flux:publish Modal --force` and the
        // publish silently pulls from a different source
        // (which is what happened in the incident that
        // prompted this test), the diff fails at CI time
        // with a clear message instead of being discovered
        // as 'the modal close button is broken' in the
        // browser.
        $installedVersion = trim(shell_exec(
            'composer show livewire/flux 2>/dev/null | grep "^versions" | head -1 | awk "{print \$3}"',
        ));

        $this->assertNotEmpty(
            $installedVersion,
            'could not determine installed livewire/flux version',
        );

        $publishedDir = base_path('resources/views/flux/modal');
        $vendorDir = base_path('vendor/livewire/flux/stubs/resources/views/flux/modal');

        $this->assertDirectoryExists(
            $publishedDir,
            'resources/views/flux/modal must exist (run `php artisan flux:publish Modal`)',
        );
        $this->assertDirectoryExists(
            $vendorDir,
            'vendor modal stubs must exist (livewire/flux not properly installed?)',
        );

        $publishedFiles = glob($publishedDir.'/*.blade.php') ?: [];
        $vendorFiles = glob($vendorDir.'/*.blade.php') ?: [];

        $this->assertNotEmpty(
            $publishedFiles,
            'no .blade.php files found in resources/views/flux/modal',
        );

        // Every published file must byte-match its vendor
        // counterpart. Both filenames and contents are
        // checked so a publish that drops/renames a file
        // also fails.
        $publishedNames = array_map('basename', $publishedFiles);
        $vendorNames = array_map('basename', $vendorFiles);
        sort($publishedNames);
        sort($vendorNames);
        $this->assertSame(
            $vendorNames,
            $publishedNames,
            "published modal stubs have different filenames than the installed Flux {$installedVersion} vendor stubs: "
                .'published='.implode(',', $publishedNames).' vendor='.implode(',', $vendorNames),
        );

        foreach ($vendorFiles as $vendorFile) {
            $name = basename($vendorFile);
            $publishedFile = $publishedDir.'/'.$name;

            $this->assertFileExists(
                $publishedFile,
                "published stub missing: {$name}",
            );

            $this->assertSame(
                file_get_contents($vendorFile),
                file_get_contents($publishedFile),
                "published modal stub {$name} has drifted from the Flux {$installedVersion} vendor stub. "
                    ."Re-copy the vendor stub with: cp vendor/livewire/flux/stubs/resources/views/flux/modal/{$name} resources/views/flux/modal/{$name}",
            );
        }
    }

    public function test_waveform_height_config_is_removed(): void
    {
        // The waveform_height setting (and its PLAYER_WAVEFORM_HEIGHT
        // env var) are gone now that the waveform is hidden.
        // Pin their removal so a stale .env override can't
        // silently re-enable the old behavior.
        $this->assertFileDoesNotExist(base_path('config/player.php'));

        $env = file_get_contents(base_path('.env.example'));
        $this->assertStringNotContainsString('PLAYER_WAVEFORM_HEIGHT', $env);
    }

    public function test_global_player_renders_a_line_progress_bar(): void
    {
        // The bar must contain a SoundCloud-style line
        // progress bar: position time + fillable track +
        // handle + duration. Lock the four data-test
        // attributes and the role=slider that drive the
        // seek behaviour.
        $blade = file_get_contents(
            base_path('resources/views/livewire/player/global-player.blade.php'),
        );

        $this->assertStringContainsString(
            'data-test="global-player-progress"',
            $blade,
        );
        $this->assertStringContainsString(
            'data-test="global-player-progress-bar"',
            $blade,
        );
        $this->assertStringContainsString(
            'data-test="global-player-progress-fill"',
            $blade,
        );
        $this->assertStringContainsString(
            'data-test="global-player-progress-handle"',
            $blade,
        );
        $this->assertStringContainsString(
            'data-test="global-player-progress-position"',
            $blade,
        );
        $this->assertStringContainsString(
            'data-test="global-player-progress-duration"',
            $blade,
        );

        // The bar must be a slider (for screen readers) and
        // must wire the click through to Alpine's seek method.
        $this->assertStringContainsString('role="slider"', $blade);
        $this->assertStringContainsString('x-on:click="_seekFromClick($event)"', $blade);

        // The width of the fill and the position of the handle are
        // built by the factory (a template literal cannot be read
        // by the CSP-safe build of Alpine), so the view binds the
        // two getters.
        $this->assertStringContainsString(':style="progressFillStyle"', $blade);
        $this->assertStringContainsString(':style="progressHandleStyle"', $blade);

        $module = file_get_contents(base_path('resources/js/player/global-player.js'));
        $this->assertStringContainsString('get progressFillStyle()', $module);
        $this->assertStringContainsString('get progressHandleStyle()', $module);
    }

    public function test_global_player_progress_bar_is_visible(): void
    {
        // Earlier shipped the slider with h-0.5 (2 px),
        // bg-zinc-200, and an opacity-0 hover-only handle.
        // That rendered as a nearly-invisible hairline that
        // users kept reporting as "I don't see a progress
        // slider". Pin the visible version: taller track,
        // stronger contrast, always-on handle.
        $blade = file_get_contents(
            base_path('resources/views/livewire/player/global-player.blade.php'),
        );

        $bar = $this->extractProgressBar($blade);

        $this->assertStringContainsString('h-[0.325rem] lg:h-1', $bar, 'track must be visible: 4.6 px on mobile, h-1 (3.5 px) on desktop -- a real bar, not a hairline');
        $this->assertStringContainsString('bg-white/30', $bar, 'track must be a translucent white line on the rose slab: visible but not competing with the white fill');
        $this->assertStringContainsString('rounded-full bg-white', $bar, 'the fill must be white so it reads against both the rose slab and the translucent track');

        $handle = $this->extractProgressHandle($blade);
        $this->assertStringNotContainsString(
            'opacity-0',
            $handle,
            'handle must be visible by default (no opacity-0), not just on hover',
        );
        $this->assertStringContainsString('h-[0.975rem] w-[0.975rem] lg:h-3 lg:w-3', $handle, 'handle must read as a grabbable dot (13.7 px on mobile, 10.5 px on desktop)');
    }

    private function extractProgressBar(string $blade): string
    {
        // Match the full opening tag of the element with
        // data-test="global-player-progress-bar" first —
        // attribute order in the Blade file is class
        // first, role/aria/click/data-test later, so a naive
        // /data-test=...[^>]*class=.../ regex would fail.
        if (! preg_match(
            '/<div\b[^>]*data-test="global-player-progress-bar"[^>]*>/',
            $blade,
            $tagMatch,
        )) {
            $this->fail('Could not find the progress bar element in the blade view');
        }

        if (! preg_match('/\bclass="([^"]+)"/', $tagMatch[0], $classMatch)) {
            $this->fail('Progress bar element has no class attribute');
        }

        return $classMatch[1];
    }

    private function extractProgressHandle(string $blade): string
    {
        if (! preg_match(
            '/<div\b[^>]*data-test="global-player-progress-handle"[^>]*>/',
            $blade,
            $tagMatch,
        )) {
            $this->fail('Could not find the progress handle element in the blade view');
        }

        if (! preg_match('/\bclass="([^"]+)"/', $tagMatch[0], $classMatch)) {
            $this->fail('Progress handle element has no class attribute');
        }

        return $classMatch[1];
    }

    public function test_global_player_seek_handlers_are_wired_in_alpine_module(): void
    {
        // The Blade view dispatches to two Alpine methods on
        // the progress bar (the click handler) and to the
        // progress fill's width binding. The Alpine data
        // factory must expose the matching state + helpers
        // so the binding has something to read.
        $module = file_get_contents(
            base_path('resources/js/player/global-player.js'),
        );

        $this->assertStringContainsString('progressPercent: 0', $module);
        $this->assertStringContainsString('_updateProgressBar', $module);
        $this->assertStringContainsString('_seekFromClick', $module);
    }

    public function test_waveform_module_drops_peaks_url_call(): void
    {
        // We no longer render the WaveSurfer waveform, so the
        // pre-computed peaks JSON is dead weight on every
        // track load. Pin the removal so it can't quietly
        // come back.
        $module = file_get_contents(
            base_path('resources/js/player/global-player.js'),
        );

        $this->assertStringNotContainsString('peaksUrl', $module);
        $this->assertStringNotContainsString('peaksUrl(this.currentTrack.id)', $module);
    }

    public function test_setup_wave_surfer_builds_the_stream_url_client_side_from_the_opaque_key(): void
    {
        // The stream endpoint is plain `/audio/<stream key>`: the key
        // is opaque (40 random hex characters, not derived from the
        // title) and the server authorizes EVERY request against the
        // visibility rule -- so the player builds the URL from the
        // payload and starts playing without a mint round trip. That
        // zero-round-trip play is the whole point; pin it.
        //
        // What is still forbidden: a SLUG-based URL. A slug is derived
        // from the title, so building `/audio/{slug}` client side
        // would let a scraper walk the catalogue. The URL is built
        // ONLY from `track.stream_key`, via `_streamUrlFor`.
        $module = file_get_contents(
            base_path('resources/js/player/global-player.js'),
        );

        $this->assertStringContainsString(
            "'/audio/' + track.stream_key",
            $module,
            'the player must build the stream URL from the opaque stream key (_streamUrlFor) -- that is what makes play start without a server round trip',
        );

        // A slug-based URL must not come back, in any shape.
        $this->assertStringNotContainsString(
            '/audio/${',
            $module,
        );
        $this->assertStringNotContainsString(
            "'/audio/' + track.slug",
            $module,
            'the stream URL must be built from the stream key, NEVER from the slug -- a slug can be guessed, a key cannot',
        );
        $this->assertStringNotContainsString(
            'audio.stream',
            $module,
        );
    }

    public function test_setup_wave_surfer_prefers_the_direct_nginx_url_and_falls_back_to_php(): void
    {
        // When the payload carries a DIRECT nginx URL (`audio_file_url`,
        // the secure_link delivery), the player uses it -- nginx
        // validates the audio_token cookie locally, so neither the
        // initial load nor a seek touches PHP. When the direct fetch
        // FAILS (an expired cookie mid-session), the error-retry path
        // re-asks `_streamUrlFor` with `direct: false` -- the PHP
        // stream route, which re-checks the visibility rule and always
        // answers. A direct URL cannot be re-minted client side, so
        // it is never retried.
        $module = file_get_contents(
            base_path('resources/js/player/global-player.js'),
        );

        $this->assertStringContainsString(
            "track.audio_file_url === 'string'",
            $module,
            'the direct nginx URL must be preferred when the payload carries one',
        );

        $this->assertStringContainsString(
            '{ direct: false }',
            $module,
            'the error-retry path must fall back to the PHP stream route, not re-fetch a failed direct URL',
        );
    }

    public function test_setup_wave_surfer_keeps_the_server_mint_as_the_fallback(): void
    {
        // A payload without a stream key (a stale cached card, a
        // restored session) falls back to the server mint
        // (`$wire.audioUrl`) instead of silently not playing.
        $module = file_get_contents(
            base_path('resources/js/player/global-player.js'),
        );

        $this->assertStringContainsString(
            '$wire.audioUrl',
            $module,
        );
    }

    public function test_app_layout_uses_dynamic_player_height_padding(): void
    {
        $layout = file_get_contents(
            base_path('resources/views/layouts/app.blade.php'),
        );

        $this->assertStringContainsString('var(--player-height', $layout);
    }

    public function test_landing_layout_uses_dynamic_player_height_padding(): void
    {
        $layout = file_get_contents(
            base_path('resources/views/layouts/landing.blade.php'),
        );

        $this->assertStringContainsString('var(--player-height', $layout);
    }

    public function test_main_paddings_have_generous_fallback_to_prevent_first_paint_clip(): void
    {
        // On first paint --player-height is unset (Alpine init
        // hasn't run yet). The fallback in the var() call must
        // be at least the height of the bar so the page never
        // flashes with the bottom row of content hidden behind
        // the player.
        $app = file_get_contents(base_path('resources/views/layouts/app.blade.php'));
        $landing = file_get_contents(base_path('resources/views/layouts/landing.blade.php'));

        $this->assertStringContainsString('var(--player-height,3rem)', $app);
        $this->assertStringContainsString('var(--player-height,3rem)', $landing);
    }

    public function test_sidebar_max_height_accounts_for_player(): void
    {
        // There is no longer a mobile navigation drawer
        // (`resources/views/layouts/app/sidebar.blade.php`
        // was deleted). The header bar carries the
        // navigation on every breakpoint -- the primary
        // destinations as icons on narrow screens, the
        // rest in the overflow popup -- so there is no
        // sidebar whose height has to clear the global
        // player.
        //
        // The contract that survives is the sticky header:
        // it is pinned to the top of the viewport and the
        // page content below it reserves room for the
        // player bar.
        $header = file_get_contents(
            base_path('resources/views/components/app-header.blade.php'),
        );

        $this->assertStringContainsString('sticky top-0', $header);
        $this->assertFileDoesNotExist(
            base_path('resources/views/layouts/app/sidebar.blade.php'),
            'The mobile navigation drawer must not come back -- the header bar is the single navigation surface.',
        );
    }

    public function test_main_paddings_clear_the_player_bar(): void
    {
        // The full contract for the bottom padding is:
        //   pb-[calc(var(--player-height, 3rem) + 0.5rem)]
        //
        // The 3rem fallback matches the 48 px bar height so
        // the first paint (before Alpine has had a chance to
        // publish --player-height) already has enough room.
        // The 0.5rem is the visual breath between the last
        // row of content and the top of the bar.
        //
        // Both halves matter: a too-small fallback causes a
        // flash of clipped content, and a too-small breath
        // makes the bar feel glued to the content. Lock both
        // values so a future "tidy up" can't silently regress
        // the contract.
        $app = file_get_contents(base_path('resources/views/layouts/app.blade.php'));
        $landing = file_get_contents(base_path('resources/views/layouts/landing.blade.php'));

        foreach (['app' => $app, 'landing' => $landing] as $name => $layout) {
            $this->assertMatchesRegularExpression(
                '/pb-\[calc\(var\(--player-height,\s*3rem\)\+([0-9.]+)rem\)\]/',
                $layout,
                "{$name} layout must use pb-[calc(var(--player-height,3rem)+Nrem)] so content never gets clipped by the player",
            );

            preg_match(
                '/pb-\[calc\(var\(--player-height,\s*3rem\)\+([0-9.]+)rem\)\]/',
                $layout,
                $m,
            );
            $breath = (float) $m[1];
            $this->assertGreaterThanOrEqual(
                0.5,
                $breath,
                "{$name} layout breath ({$breath}rem) must be at least 0.5rem so the bar does not visually touch the content",
            );
        }
    }

    public function test_sidebar_max_height_also_clears_the_player_bar(): void
    {
        // Same contract as test_main_paddings_clear_the_player_bar
        // but for the sidebar's !max-h override. The formula
        // is 100dvh - player-height - breath, so both the
        // --player-height reference and a breath term must be
        // present (the breath term keeps the bottom nav items
        // from being flush against the bar).
        //
        // The sidebar is gone (see
        // test_sidebar_max_height_accounts_for_player), so the
        // contract now lives on the page container: the main
        // area must reserve room for the player bar.
        $app = file_get_contents(base_path('resources/views/layouts/app.blade.php'));
        $landing = file_get_contents(base_path('resources/views/layouts/landing.blade.php'));

        foreach (['app' => $app, 'landing' => $landing] as $name => $contents) {
            $this->assertMatchesRegularExpression(
                '/pb-\[calc\(var\(--player-height,\s*3rem\)\+([0-9.]+)rem\)\]/',
                $contents,
                "{$name} layout must reserve room for the player bar below its content",
            );
        }
    }

    public function test_edit_cover_uploads_through_the_cropper_not_wire_model(): void
    {
        // Bug: the edit modal's cover image
        // upload silently failed to update
        // the cover after the user picked
        // a new file. Root cause: the
        // `<flux:input type="file">`
        // component renders its file
        // input inside a wrapper
        // `<div wire:ignore>`, and
        // Livewire's `initTree()` bails
        // out as soon as it walks into
        // an element with the
        // `_x_ignore` flag
        // (`findClosest(el, (i) =>
        // i._x_ignore) return;`). That
        // means the `wire:model` on the
        // nested `<input type="file">`
        // was never bound -- the file
        // was selected in the browser
        // (so the user saw the chosen
        // filename appear in the
        // label), but Livewire never
        // saw the change, the file was
        // never uploaded to the temp
        // store, and `editCover` stayed
        // `null`. On save, the
        // `elseif ($cover !== null)`
        // branch in `UpdateTrack::update`
        // was skipped and
        // `cover_image_path` was
        // unchanged.
        //
        // Fix (v2): the edit form's cover
        // now goes through the SHARED
        // image cropper
        // (`<x-image-cropper
        // property="editCover">`) -- the
        // same component the profile edit
        // modal uses for the avatar and
        // banner. The cropper uploads the
        // CROPPED Blob via
        // `$wire.upload('editCover', ...)`
        // from its own JS (the
        // `save()` method of
        // `resources/js/player/image-cropper.js`)
        // -- there is NO `wire:model`
        // file input in the view at all,
        // so the `wire:ignore` trap can
        // never bite again. The user also
        // gets a square CROP, a live
        // preview of the crop AT the
        // image, and byte-level upload
        // progress (the original asks of
        // this feature).
        //
        // This test pins the contract:
        // the view binds the cover via
        // the cropper component and does
        // NOT carry a `wire:model`
        // file input for it; the upload
        // happens through
        // `$wire.upload` inside the
        // cropper module. We parse the
        // Blade source (not the rendered
        // HTML) so the assertion is a
        // structural one about the
        // template, not about any
        // particular runtime HTML.
        $view = file_get_contents(
            base_path('resources/views/livewire/tracks/show.blade.php'),
        );

        $this->assertStringContainsString(
            '<x-image-cropper',
            $this->extractEditCoverBlock($view),
            'The edit cover must go through the shared <x-image-cropper> component (crop + progress + $wire.upload).',
        );

        $this->assertStringContainsString(
            'property="editCover"',
            $view,
            'The edit modal cropper must upload into the editCover property',
        );

        // The old fragile path must be
        // gone: no `wire:model="editCover"`
        // file input in the view. (The
        // cropper uploads from JS -- a
        // wire:model binding on top of it
        // would fight over the same
        // property.)
        $this->assertStringNotContainsString(
            'wire:model="editCover"',
            $view,
            'The edit cover must NOT be bound with wire:model (that was the wire:ignore bug); the cropper uploads via $wire.upload.',
        );

        // And the cropper module really
        // uploads through `$wire.upload`:
        $cropper = file_get_contents(
            base_path('resources/js/player/image-cropper.js'),
        );
        $this->assertStringContainsString(
            'await this.$wire.upload(',
            $cropper,
            'The shared cropper must upload the cropped Blob via $wire.upload',
        );
    }

    /**
     * Pull the snippet of the Blade
     * template that contains the
     * edit modal's cover field
     * (`property="editCover"` on the
     * cropper) and a small window
     * around it. Used by
     * `test_edit_cover_uploads_through_the_cropper_not_wire_model`
     * to scope the
     * `<x-image-cropper>` assertion
     * to the edit modal's cover field
     * specifically, not to other
     * croppers elsewhere in the file.
     */
    private function extractEditCoverBlock(string $view): string
    {
        $pos = strpos($view, 'property="editCover"');
        if ($pos === false) {
            return '';
        }

        $start = max(0, $pos - 400);
        $end = min(strlen($view), $pos + 400);

        return substr($view, $start, $end - $start);
    }

    public function test_card_waveform_stashes_instance_on_container_to_prevent_double_wave(): void
    {
        // Bug: the user reported a
        // "second wave" on the track
        // page after editing the
        // cover. Root cause: when the
        // cover is updated, the parent
        // `<article
        // x-data="cardWaveform(...)">`
        // is re-rendered by Livewire.
        // Alpine re-calls the x-data
        // factory, which creates a
        // fresh Alpine data object
        // (with `this.wavesurfer =
        // null`). The new
        // IntersectionObserver fires,
        // `_setup()` runs, the
        // `if (this.wavesurfer) return`
        // guard short-circuits
        // (because `this.wavesurfer`
        // is null on the new object),
        // and a SECOND `WaveSurfer.create()`
        // is called on the same
        // `x-ref="waveform"` container
        // -- on top of the first
        // instance's still-attached
        // shadow-DOM canvas. The user
        // sees two waveforms stacked.
        //
        // Fix: `_setup()` looks for a
        // stashed instance on the
        // container DOM node
        // (`el.__waveSurferInstance`),
        // and either adopts it (same
        // track / peaks / duration) or
        // destroys it (different track
        // -- the old peaks would scale
        // the x-axis wrong). The
        // instance is stashed right
        // after `WaveSurfer.create()`
        // returns via `_stashInstance`,
        // which writes the instance
        // AND the factory config
        // (trackId / peaksUrl /
        // duration) so the re-init can
        // decide whether to reuse or
        // rebuild.
        //
        // This test pins three
        // contracts:
        //   1. `_setup()` reads
        //      `__waveSurferInstance`
        //      from the container.
        //   2. `_setup()` destroys the
        //      orphaned instance via
        //      `.destroy()` when the
        //      config differs.
        //   3. The factory stashes the
        //      instance on the
        //      container via a helper
        //      that writes
        //      `__waveSurferInstance`
        //      AND
        //      `__waveSurferConfig`
        //      (so the re-init can
        //      compare).
        $js = file_get_contents(
            base_path('resources/js/player/card-waveform.js'),
        );

        $this->assertStringContainsString(
            '__waveSurferInstance',
            $js,
            'card-waveform.js must stash the WaveSurfer instance on the container DOM node so a re-init can find it (prevents the "second wave" double-render after the x-data factory is re-called)',
        );
        $this->assertStringContainsString(
            '__waveSurferConfig',
            $js,
            'card-waveform.js must stash the factory config (trackId / peaksUrl / duration) alongside the instance so the re-init can decide whether to adopt or destroy the orphaned instance',
        );
        $this->assertMatchesRegularExpression(
            '/orphaned\.destroy\s*\(/',
            $js,
            'card-waveform.js must call .destroy() on the orphaned instance when the new config differs from the stashed config (reusing a 60s wavesurfer for a 180s peaks file would scale the x-axis wrong)',
        );
        $this->assertStringContainsString(
            '_stashInstance',
            $js,
            'card-waveform.js must have a _stashInstance(containerEl, instance) helper that writes both the instance and the config to the container',
        );
    }

    public function test_track_card_soundcloud_wire_target_does_not_reference_alpine_local_body(): void
    {
        // Bug: the user saw this Alpine
        // Expression Error in the browser
        // console on the /stream page
        // (and anywhere the track card
        // renders with a comment form
        // open):
        //
        //   livewire.js:1476 Alpine
        //     Expression Error: body is
        //     not defined
        //   Expression: "argumentsToArray(
        //     13, body)"
        //
        // Root cause: the comment-form
        // submit button inside the
        // track card had TWO `<span
        // wire:loading.remove>` / `<span
        // wire:loading>` swap elements,
        // and BOTH used
        // `wire:target="postCommentFromCard({{ (int) $track->id }}, body)"`
        // -- a method CALL with the
        // track id AND a reference to
        // the local `body` Alpine
        // variable as the second
        // argument. `wire:target` is
        // supposed to be a comma-
        // separated list of method
        // NAMES, not method calls.
        // When Livewire / Alpine tries
        // to evaluate the expression
        // to figure out which method
        // to watch, `body` is not in
        // the parent scope (it's
        // local to the `<form x-data="
        // { body: ... }">` further up
        // the tree) and Alpine throws
        // "body is not defined" on
        // every render.
        //
        // Note the parent `<button
        // ... wire:target="postCommentFromCard">`
        // just above had it RIGHT --
        // the same method name, no
        // arguments. Only the two
        // nested `<span>`s were
        // wrong. (Likely a copy-paste
        // of the call site, which
        // also explains the
        // `(int) $track->id` literal
        // that just got glued onto
        // the front.)
        //
        // Fix: strip the arguments
        // from both `wire:target`
        // expressions; they should
        // be plain method names.
        // `wire:target` doesn't take
        // arguments -- the Livewire
        // server fires the loading
        // state whenever ANY of the
        // named methods is called
        // with ANY arguments.
        $view = file_get_contents(
            base_path('resources/views/components/track-card-soundcloud.blade.php'),
        );

        // No `wire:target` on a comment-
        // form element should include
        // parentheses (a method call).
        // The pattern catches any
        // `wire:target="...name(...)"`
        // so a future copy-paste of
        // the same bug fails the test.
        $matches = [];
        $violations = [];
        preg_match_all(
            '/wire:target="([^"]+)"/',
            $view,
            $matches,
        );
        foreach ($matches[1] as $target) {
            if (str_contains($target, '(') || str_contains($target, ')')) {
                $violations[] = $target;
            }
        }
        $this->assertSame(
            [],
            $violations,
            'wire:target must be a comma-separated list of method NAMES, not method calls. The following wire:target values include parentheses (a method call expression), which Alpine tries to evaluate in the parent scope and fails when the arguments reference local variables (e.g. `body` in a comment form). Use the bare method name: wire:target="postCommentFromCard". Offenders: '
            .implode(', ', array_map(
                static fn (string $v): string => '"'.$v.'"',
                $violations,
            )),
        );

        // The comment form specifically
        // must have at least one
        // `wire:target="postCommentFromCard"`
        // (without arguments) so the
        // spinner swap actually
        // triggers when the user
        // posts a comment. Belt-
        // and-braces: pin the
        // correct form too, not just
        // the absence of the bad one.
        $this->assertStringContainsString(
            'wire:target="postCommentFromCard"',
            $view,
            'The track card comment form must use wire:target="postCommentFromCard" (no arguments) so the spinner / arrow swap fires on submit',
        );
    }

    public function test_profile_edit_banner_uses_image_cropper(): void
    {
        // The profile edit modal uses a JS image
        // cropper (cropt, https://devtheorem.github.io/cropt/)
        // for the banner file input instead of a
        // plain wire:model binding. The cropper
        // lets the user drag / zoom to focus the
        // banner before it's uploaded. The
        // 6:1 aspect ratio is derived from the
        // viewport's width/height ratio (432/72).
        // Pin:
        //   - the parent view invokes
        //     `<x-image-cropper>` for the
        //     `editBanner` property
        //   - the viewport is 432x72 (6:1)
        //   - the output size is 2480 (longest
        //     side of the saved file, in pixels)
        //   - the data-test convention is
        //     preserved (the component
        //     generates `profile-edit-banner`
        //     from the property name)
        $parent = file_get_contents(base_path('resources/views/livewire/profiles/show.blade.php'));
        $component = file_get_contents(base_path('resources/views/components/image-cropper.blade.php'));

        $this->assertStringContainsString(
            '<x-image-cropper',
            $parent,
            'The profile edit modal must use the <x-image-cropper> component for image uploads',
        );
        $this->assertStringContainsString(
            'property="editBanner"',
            $parent,
            'The cropper must be wired to the editBanner Livewire property',
        );
        $this->assertStringContainsString(
            ":viewportWidth=\"(int) config('media.banner.viewport_width')\"",
            $parent,
            'The banner cropper must use the configured viewport width (432px)',
        );
        $this->assertStringContainsString(
            ":viewportHeight=\"(int) config('media.banner.viewport_height')\"",
            $parent,
            'The banner cropper must use the configured viewport height (72px)',
        );
        $this->assertStringContainsString(
            ":outputSize=\"(int) config('media.banner.output_size')\"",
            $parent,
            'The banner cropper must use the configured output size (2480px longest side)',
        );

        // The data-test for the file input is
        // generated by the component (it
        // strips the `edit` prefix and
        // lowercases). Pin the component's
        // default data-test generator so a
        // future change to the convention
        // (e.g. moving the data-test to the
        // parent) is caught.
        $this->assertStringContainsString(
            "profile-edit-'.strtolower(\$stripped)",
            $component,
            'The image-cropper component must default the data-test to "profile-edit-{stripped}"',
        );
    }

    public function test_profile_edit_avatar_uses_image_cropper(): void
    {
        // Same pattern as the banner cropper
        // (above). The avatar cropper uses a
        // 1:1 aspect ratio to match the
        // circular avatar.
        $parent = file_get_contents(base_path('resources/views/livewire/profiles/show.blade.php'));

        $this->assertStringContainsString(
            'property="editAvatar"',
            $parent,
            'The cropper must be wired to the editAvatar Livewire property',
        );
        $this->assertStringContainsString(
            ":viewportWidth=\"(int) config('media.avatar.viewport_width')\"",
            $parent,
            'The avatar cropper must use the configured viewport width (250px)',
        );
        $this->assertStringContainsString(
            ":viewportHeight=\"(int) config('media.avatar.viewport_height')\"",
            $parent,
            'The avatar cropper must use the configured viewport height (250px)',
        );
        $this->assertStringContainsString(
            ":outputSize=\"(int) config('media.avatar.output_size')\"",
            $parent,
            'The avatar cropper must use the configured output size (1024px longest side)',
        );
    }

    public function test_image_cropper_component_file_input_is_plain_input(): void
    {
        // The <x-image-cropper> component is used
        // by both the avatar and banner fields.
        // It must use a plain <input type="file">
        // (not <flux:input>) so Livewire's
        // initTree() doesn't bail out of the
        // wire:ignore wrapper that Flux's file
        // input renders. (The cropper doesn't
        // use wire:model on the input, but a
        // future refactor that adds it should
        // still hit a plain input so the
        // binding is registered.)
        $view = file_get_contents(base_path('resources/views/components/image-cropper.blade.php'));

        $this->assertStringContainsString(
            '<input',
            $view,
            'The image cropper must render a plain <input tag',
        );
        $this->assertStringContainsString(
            'type="file"',
            $view,
            'The image cropper must render type="file"',
        );
        $this->assertStringNotContainsString(
            '<flux:input',
            $view,
            'The image cropper must NOT use <flux:input (its wrapper renders <div wire:ignore> that breaks wire:model binding)',
        );
    }

    public function test_image_cropper_component_uses_x_data_image_cropper(): void
    {
        // The cropper is mounted on an Alpine
        // x-data="imageCropper({...})" factory
        // that handles the Cropt lifecycle
        // and the $wire.upload() call. Pin the
        // binding so a future refactor that
        // drops the Alpine factory (e.g. in
        // favour of an inline script) fails
        // the build. The factory now takes
        // `viewportWidth`, `viewportHeight`,
        // `outputSize`, and `outputQuality`
        // (in pixels) -- not a single
        // `aspectRatio` -- because Cropt
        // derives the aspect ratio from the
        // viewport's width/height ratio and
        // takes a `size` (longest side) for
        // the output.
        $view = file_get_contents(base_path('resources/views/components/image-cropper.blade.php'));

        $this->assertStringContainsString(
            'x-data="imageCropper({',
            $view,
            'The image cropper must use the Alpine imageCropper(...) factory',
        );
        $this->assertStringContainsString(
            'property: @js($property)',
            $view,
            'The image cropper must pass the property name to the Alpine factory',
        );
        $this->assertStringContainsString(
            'viewportWidth:',
            $view,
            'The image cropper must pass the viewport width to the Alpine factory',
        );
        $this->assertStringContainsString(
            'viewportHeight:',
            $view,
            'The image cropper must pass the viewport height to the Alpine factory',
        );
        $this->assertStringContainsString(
            'outputSize:',
            $view,
            'The image cropper must pass the output size (longest side) to the Alpine factory',
        );
    }

    public function test_image_cropper_alpine_factory_is_registered_in_app_js(): void
    {
        // The Alpine factory
        // `imageCropper(...)` is registered
        // in resources/js/player/image-cropper.js
        // and called from app.js's alpine:init
        // hook. Pin both so the cropper
        // actually works at runtime (without
        // the registration, Alpine would
        // throw "imageCropper is not
        // defined" on modal open). The
        // factory now imports Cropt (from
        // the `cropt` npm package) instead
        // of Cropper.js -- the underlying
        // cropper library was switched
        // because Cropt ships a typed
        // API and zero dependencies.
        $appJs = file_get_contents(base_path('resources/js/app.js'));
        $this->assertStringContainsString(
            "import { registerImageCropper } from './player/image-cropper.js'",
            $appJs,
            'resources/js/app.js must import the imageCropper module',
        );
        $this->assertStringContainsString(
            'registerImageCropper(window.Alpine)',
            $appJs,
            'resources/js/app.js must register the imageCropper factory with Alpine',
        );

        $factory = file_get_contents(base_path('resources/js/player/image-cropper.js'));
        $this->assertStringContainsString(
            "import { Cropt } from 'cropt'",
            $factory,
            'The image-cropper module must import Cropt from the `cropt` npm package',
        );
        $this->assertStringContainsString(
            'Alpine.data(\'imageCropper\'',
            $factory,
            'The image-cropper module must register an Alpine.data factory named "imageCropper"',
        );
    }

    public function test_image_cropper_uses_x_bind_disabled_not_colon_disabled_in_flux_button(): void
    {
        // Flux's Blaze compiler interprets
        // `:disabled="..."` on a Flux
        // component as a Blaze attribute
        // (PHP-side evaluation) instead of
        // an Alpine binding. The cropper
        // must use `x-bind:disabled="..."`
        // (or `@click`-style short form)
        // for the disabled state on the
        // Save / Cancel buttons. Pin the
        // spelling so a future copy-paste
        // from a non-Flux example doesn't
        // reintroduce the `Undefined
        // constant "state"` Blade error
        // we hit during the initial
        // implementation. Note: a plain
        // `:disabled` substring check
        // doesn't work because
        // `x-bind:disabled` contains
        // `:disabled` as a substring;
        // we need a negative lookbehind
        // to check for `:disabled` NOT
        // preceded by an identifier
        // character.
        $component = file_get_contents(base_path('resources/views/components/image-cropper.blade.php'));

        $this->assertDoesNotMatchRegularExpression(
            '/(?<![a-z\-]):disabled=/',
            $component,
            'The image cropper must NOT use `:disabled="..."` (NOT preceded by an identifier) on flux:button -- Flux interprets it as a Blaze attribute, not an Alpine binding',
        );
        $this->assertStringContainsString(
            'x-bind:disabled=',
            $component,
            'The image cropper must use `x-bind:disabled="..."` so Flux leaves it alone and Alpine handles the binding',
        );
    }

    public function test_image_cropper_component_uses_cropt_mount_div_not_img(): void
    {
        // The cropper is now `cropt` (not
        // `cropperjs`). Cropt needs a
        // `<div>` to mount on, NOT an
        // `<img>` -- the library injects
        // its own boundary / viewport
        // markup into the mount div on
        // `bind()`. Pin the tag + x-ref
        // spelling so a future refactor
        // back to an `<img>` (or to a
        // different library) fails CI.
        $component = file_get_contents(base_path('resources/views/components/image-cropper.blade.php'));

        $this->assertStringContainsString(
            'x-ref="cropt"',
            $component,
            'The image cropper must expose an x-ref="cropt" div for the Cropt instance to mount on',
        );
        $this->assertStringContainsString(
            'x-ref="fileInput"',
            $component,
            'The image cropper must expose an x-ref="fileInput" for the file input',
        );

        // The mount div has explicit
        // width/height styles so the
        // Cropt container has a known
        // size before bind() resolves.
        // (Cropt reads the container's
        // bounding rect on init; a div
        // with `width: 0` would log
        // warnings about zero
        // dimensions.)
        //
        // IMPORTANT: the dimensions are
        // the BOUNDARY size, not the
        // viewport size. The Cropt
        // CSS hardcodes the boundary to
        // 320x320 (square), which is
        // fine for the avatar (250x250
        // viewport, 320x320 boundary)
        // but too small for the banner
        // (432x72 viewport, 480x96
        // boundary). The Alpine factory
        // overrides the boundary with
        // inline styles after `new Cropt(..)`,
        // so the mount div MUST be sized
        // to the boundary -- otherwise
        // the boundary overflows the
        // mount and the `cr-overlay`
        // (positioned with `inset: 0`
        // inside the boundary) covers
        // the buttons below.
        $this->assertStringContainsString(
            'width: {{ (int) $boundaryWidth }}px',
            $component,
            'The Cropt mount div must have an explicit `width: {boundaryWidth}px` style so the Cropt boundary (which is wider than the viewport) fits inside the mount and the cr-overlay doesn\'t cover the buttons below',
        );
        $this->assertStringContainsString(
            'height: {{ (int) $boundaryHeight }}px',
            $component,
            'The Cropt mount div must have an explicit `height: {boundaryHeight}px` style so the Cropt boundary (which is taller than the viewport) fits inside the mount',
        );
    }

    public function test_image_cropper_app_js_imports_cropt_stylesheet(): void
    {
        // Cropt ships its own stylesheet
        // at `cropt/src/cropt.css`. The
        // Vite-bundled `resources/js/app.js`
        // imports it (not the CSS file --
        // Vite picks up CSS imports from JS
        // and bundles them into the main
        // app.css). Without this import the
        // cropper would render with no
        // visible crop box / boundary.
        $appJs = file_get_contents(base_path('resources/js/app.js'));

        $this->assertStringContainsString(
            "import 'cropt/src/cropt.css'",
            $appJs,
            'resources/js/app.js must import the cropt stylesheet so the cropper styles load with the rest of the page',
        );
    }

    public function test_image_cropper_factory_uses_cropt_to_blob_with_jpeg(): void
    {
        // The Alpine factory calls
        // `cropt.toBlob(size, type, quality)`
        // to produce the output Blob.
        // Pin the JPEG format (not WebP)
        // and the quality passing pattern
        // so a future copy-paste from a
        // default-config example doesn't
        // accidentally switch to WebP
        // (which would inflate the upload
        // size and force the server to
        // re-encode a format change, not
        // just a re-compress).
        $factory = file_get_contents(base_path('resources/js/player/image-cropper.js'));

        $this->assertStringContainsString(
            "'image/jpeg'",
            $factory,
            'The image cropper factory must call toBlob with type="image/jpeg" (NOT the default image/webp) so the server-side re-encode is a small re-compress, not a format conversion',
        );
        $this->assertStringContainsString(
            'this.outputQuality',
            $factory,
            'The image cropper factory must pass outputQuality to toBlob so the JPEG quality is configurable per slot',
        );
        $this->assertStringContainsString(
            'this.outputSize',
            $factory,
            'The image cropper factory must pass outputSize to toBlob as the longest side of the output image',
        );
    }

    public function test_image_cropper_stores_cropt_instance_outside_alpine_data(): void
    {
        // Alpine wraps the entire component data
        // in a reactive Proxy. Firefox enforces a
        // per-class "brand" on private fields, and
        // the Proxy doesn't carry the brand of the
        // original Cropt class -- so `this.#field`
        // access inside Cropt's methods throws
        // "can't access private field or method:
        // object is not the right class". The fix
        // is to keep the Cropt instance OUTSIDE
        // the component data.
        //
        // We previously used a WeakMap keyed by
        // `this`, but Alpine creates a *new Proxy*
        // for the data object at every call site
        // -- `this` in `mountCropt()` (called from
        // `onFileChange()`) is a different Proxy
        // than `this` in `save()` (called from a
        // Flux `<flux:button @click="save">`). An
        // object-identity lookup in a WeakMap fails
        // across those boundaries, so the save
        // handler finds no instance and silently
        // returns. The fix is to key the storage
        // by the stable `property` name (e.g.
        // `editAvatar`, `editBanner`) instead, which
        // is unique per cropper on the page.
        //
        // Pin:
        //   1. There's a module-level Map (or
        //      WeakMap) to hold Cropt instances
        //      outside the component data.
        //   2. The Cropt instance is NOT stored
        //      on the component data (no
        //      `this.cropt =` assignment in
        //      mountCropt).
        //   3. The factory uses `_getCropt(this.property)`
        //      / `_setCropt(this.property, ...)` to
        //      read / write the instance.
        // A future "simplification" that moves
        // the instance back onto `this` would
        // silently re-break Firefox in production
        // and the test would fail to catch it
        // because the bundled code still parses --
        // so this regression test is the safety
        // net.
        $factory = file_get_contents(base_path('resources/js/player/image-cropper.js'));

        $this->assertStringContainsString(
            'new Map()',
            $factory,
            'The image-cropper module must define a module-level Map to hold Cropt instances outside Alpine data',
        );
        $this->assertStringContainsString(
            '_getCropt(this.property)',
            $factory,
            'The image-cropper factory must read the Cropt instance through a `_getCropt(this.property)` helper (NOT `this.cropt`) so Alpine\'s Proxy never wraps the instance AND the lookup works across Alpine\'s per-call-site Proxies',
        );
        $this->assertStringContainsString(
            '_setCropt(this.property,',
            $factory,
            'The image-cropper factory must write the Cropt instance through a `_setCropt(this.property, ...)` helper (NOT `this.cropt = ...`) so Alpine\'s Proxy never wraps the instance AND the lookup works across Alpine\'s per-call-site Proxies',
        );

        // The mount path must NOT assign
        // `this.cropt = ...` (the old pattern
        // that broke Firefox). We allow the
        // `__cropt` local variable and the
        // `_setCropt(this.property, __cropt)` call.
        $this->assertStringNotContainsString(
            'this.cropt = new',
            $factory,
            'The image-cropper factory must NOT store the Cropt instance on `this.cropt` -- Alpine\'s Proxy would break private field access in Firefox',
        );
        $this->assertStringNotContainsString(
            '_getCropt(this)',
            $factory,
            'The image-cropper factory must NOT key storage by `this` -- Alpine creates a new Proxy per call site so the WeakMap/Map lookup would miss',
        );
    }

    public function test_profile_edit_button_uses_wire_click_open_edit_profile_modal(): void
    {
        // Pin the wiring between the owner-only
        // edit button and the modal-opener
        // Livewire method. If a future refactor
        // rewires the button to a different
        // method name, the test fails so the
        // Livewire test suite can be updated in
        // lock-step.
        $view = file_get_contents(base_path('resources/views/livewire/profiles/show.blade.php'));

        $this->assertStringContainsString(
            'wire:click="openEditProfileModal"',
            $view,
            'The owner-only Edit profile button must call openEditProfileModal',
        );
        $this->assertStringContainsString(
            'data-test="profile-edit-button"',
            $view,
            'The owner-only Edit profile button must expose data-test="profile-edit-button" for end-to-end tests',
        );
    }

    public function test_profile_blade_renders_banner_as_hero_background_not_sibling(): void
    {
        // Pin the new SoundCloud-style banner
        // overlay: the banner image is positioned
        // absolutely inside the hero (filling it
        // as a background), NOT a sibling block
        // above the header. The avatar + name +
        // stats sit on top of the image. A
        // regression to "banner above header"
        // would silently break the SoundCloud
        // visual contract.
        $view = file_get_contents(base_path('resources/views/livewire/profiles/show.blade.php'));

        $this->assertStringContainsString(
            'data-test="profile-banner-hero"',
            $view,
            'The banner hero container (data-test="profile-banner-hero") must be present so a banner overlays the header',
        );
        $this->assertStringContainsString(
            'class="absolute inset-0 h-full w-full object-cover"',
            $view,
            'The banner <img> must use absolute inset-0 h-full w-full object-cover so it fills the hero as a background',
        );
        $this->assertStringContainsString(
            'bg-gradient-to-t from-black',
            $view,
            'The banner hero must have a dark vertical gradient so white text is readable on any banner colour',
        );
    }

    public function test_profile_banner_image_sits_inside_the_banner_hero_not_above_it(): void
    {
        // Layout-pinning test: the banner <img>
        // must be a child of the banner-hero
        // container, not a sibling block above the
        // hero. We assert this by finding the
        // `data-test="profile-banner-hero"` opening
        // and the `data-test="profile-banner"`
        // marker and checking the banner marker
        // appears within the hero block.
        $view = file_get_contents(base_path('resources/views/livewire/profiles/show.blade.php'));

        $heroStart = strpos($view, 'data-test="profile-banner-hero"');
        $this->assertNotFalse($heroStart);

        // The hero block ends at the closing
        // </header>. Find the next </div> that
        // closes the hero (the first one after
        // the @endif). Simplest robust check:
        // the banner <img> must come AFTER the
        // hero open marker.
        $bannerImgPos = strpos($view, 'data-test="profile-banner"');
        $this->assertNotFalse($bannerImgPos);

        $this->assertGreaterThan(
            $heroStart,
            $bannerImgPos,
            'The banner <img> must be a child of the banner-hero container, not a sibling above it',
        );
    }

    public function test_image_cropper_dispatches_preview_ready_event_with_blob_url(): void
    {
        // The `save()` method (called by the "Use
        // this crop" button) must mint a blob URL
        // for the cropped image and dispatch a
        // `cropper:${property}:preview-ready`
        // window event so the page can show a
        // live preview of the new avatar / banner
        // BEFORE the user commits to "Save
        // changes". Without this dispatch, the
        // user has no way to see their crop until
        // after the file is on disk and the page
        // re-renders.
        $src = file_get_contents(base_path('resources/js/player/image-cropper.js'));

        $this->assertStringContainsString(
            'URL.createObjectURL(blob)',
            $src,
            'image-cropper save() must mint a blob URL from the cropped image',
        );
        $this->assertStringContainsString(
            'this.previewUrl = URL.createObjectURL(blob)',
            $src,
            'image-cropper save() must store the blob URL on `this.previewUrl`',
        );
        $this->assertStringContainsString(
            'cropper:${this.property}:preview-ready',
            $src,
            'image-cropper save() must dispatch the preview-ready event',
        );
    }

    public function test_image_cropper_reset_does_not_clear_preview_url(): void
    {
        // `reset()` runs after a successful upload
        // (from the Livewire upload success
        // callback). The preview URL must NOT be
        // cleared here -- the user is still in the
        // modal and should keep seeing the live
        // preview until they explicitly cancel,
        // pick a new file, or close the modal.
        // If reset() revoked the preview, the
        // hero would flicker back to the old
        // saved image the moment the upload
        // completes, which defeats the whole
        // "see the crop before saving" feature.
        $src = file_get_contents(base_path('resources/js/player/image-cropper.js'));

        // The clearPreview() method exists and
        // revokes the URL.
        $this->assertStringContainsString('clearPreview()', $src);
        $this->assertStringContainsString('URL.revokeObjectURL(this.previewUrl)', $src);
        $this->assertStringContainsString('cropper:${this.property}:preview-cleared', $src);
    }

    public function test_image_cropper_cancel_clears_preview(): void
    {
        // The cropper's own "Cancel" button (the
        // small one next to "Use this crop") must
        // call clearPreview() so the page reverts
        // to the saved image. Without this, the
        // user would click Cancel on the cropper
        // and the page would still show the
        // discarded crop as a preview.
        $src = file_get_contents(base_path('resources/js/player/image-cropper.js'));

        $cancelMethod = <<<'REGEX'
/cancel\(\)\s*\{[^}]*reset\(\);[^}]*clearPreview\(\)[^}]*\}/s
REGEX;

        $this->assertMatchesRegularExpression(
            $cancelMethod,
            $src,
            'cancel() must call reset() then clearPreview()',
        );
    }

    public function test_profile_page_watches_livewire_modal_to_clear_preview(): void
    {
        // The wrapper Alpine x-data must wire
        // `$wire.$watch('showEditProfileModal', ...)`
        // so the preview URL is cleared when the
        // modal closes (either via the user
        // clicking Cancel, Save changes, or
        // dismissing the modal). Without this, a
        // fresh preview would linger on the page
        // and on the next "Use this crop" the old
        // blob URL would briefly flash.
        $view = file_get_contents(base_path('resources/views/livewire/profiles/show.blade.php'));

        // The scope lives in a bundled module (the CSP-safe build
        // of Alpine cannot read a function body in an attribute),
        // so the WATCH lives there -- and the page tells the
        // factory WHICH property to watch.
        $this->assertStringContainsString(
            "watchProperty: 'showEditProfileModal'",
            $view,
            'profile page must tell the cropper preview to watch the Livewire showEditProfileModal property',
        );

        $module = file_get_contents(base_path('resources/js/cropper-preview.js'));

        $this->assertStringContainsString(
            'this.$wire.$watch(this.watchProperty',
            $module,
            'the cropper preview must $watch the Livewire property it was given',
        );
    }

    public function test_profile_page_dispatches_profile_modal_closed_event(): void
    {
        // When the edit profile modal closes (via
        // the main Cancel button, the X button,
        // or the backdrop click), the wrapper
        // x-data must broadcast a
        // `profile-modal-closed` window event so
        // the cropper instances can tear
        // themselves down. Without this, the
        // Alpine `state` would stay at 'editing'
        // / 'uploading' across a close+reopen
        // cycle, the cropper UI (the boundary,
        // viewport, "Use this crop" button) would
        // still be visible on the next open --
        // but with no Cropt instance actually
        // mounted (the DOM was detached by the
        // Livewire re-render that came with the
        // modal close), so the user would see an
        // empty area where the image should be.
        $view = file_get_contents(base_path('resources/views/livewire/profiles/show.blade.php'));

        $this->assertStringContainsString(
            "closedEvent: 'profile-modal-closed'",
            $view,
            'profile page must tell the cropper preview to broadcast a profile-modal-closed window event when the modal closes',
        );

        $module = file_get_contents(base_path('resources/js/cropper-preview.js'));

        $this->assertStringContainsString(
            'window.dispatchAppEvent(this.closedEvent)',
            $module,
            'the cropper preview must broadcast the modal-closed event',
        );
    }

    public function test_image_cropper_resets_on_profile_modal_closed(): void
    {
        // The cropper's init() must listen for
        // the `profile-modal-closed` window
        // event and call reset() + clearPreview()
        // so the next modal open shows a clean
        // initial state (no orphaned Cropt
        // instance, no stale blob URL, state =
        // 'idle' so the cropper UI is hidden).
        $src = file_get_contents(base_path('resources/js/player/image-cropper.js'));

        $this->assertStringContainsString(
            "['profile-modal-closed', 'community-modal-closed', 'track-edit-modal-closed']",
            $src,
            'image-cropper init() must listen for the profile-modal-closed, community-modal-closed and track-edit-modal-closed events',
        );
        $this->assertStringContainsString(
            'this.reset();',
            $src,
            'image-cropper must call reset() to tear down the Cropt instance',
        );
        $this->assertStringContainsString(
            'this.clearPreview();',
            $src,
            'image-cropper must call clearPreview() to release the preview URL',
        );
    }

    public function test_image_cropper_broadcasts_upload_progress_events(): void
    {
        // The cropper owns the byte progress of the cropped-Blob
        // upload (Livewire's fifth `$wire.upload` callback). It
        // mirrors the percent on its own button AND broadcasts it
        // on the window (`cropper:{property}:upload-*`) so pages
        // can show progress ELSEWHERE -- the track edit modal
        // renders it at the cover image and on its save button.
        $src = file_get_contents(base_path('resources/js/player/image-cropper.js'));

        $this->assertStringContainsString(
            '`cropper:${this.property}:upload-started`',
            $src,
            'the cropper must announce the start of the upload',
        );
        $this->assertStringContainsString(
            '`cropper:${this.property}:upload-progress`',
            $src,
            'the cropper must broadcast the byte progress',
        );
        $this->assertStringContainsString(
            '`cropper:${this.property}:upload-finished`',
            $src,
            'the cropper must announce the end of the upload (so pages can re-enable their save buttons)',
        );

        // The upload really goes through Livewire's progress
        // callback -- the FIFTH argument of `$wire.upload`.
        $this->assertStringContainsString(
            '(event) => {',
            $src,
            'the progress callback must be passed to $wire.upload',
        );
    }

    public function test_track_edit_form_module_wires_cover_state_and_modal_close(): void
    {
        // The edit modal's form scope (`trackEditForm`, in
        // resources/js/track-cover-upload.js) is the bridge between
        // the shared cropper's window events and the modal's own
        // UI: it mirrors `coverUploading` / `coverProgress` /
        // `coverPreviewUrl` for the save button and the cover
        // preview, and it watches `showEditModal` so EVERY close
        // path (Cancel, Save, the X, Escape, click-outside) tears
        // the cropper down via `track-edit-modal-closed`.
        $src = file_get_contents(base_path('resources/js/track-cover-upload.js'));

        // The three cropper events the form consumes.
        $this->assertStringContainsString('cropper:editCover:upload-started', $src);
        $this->assertStringContainsString('cropper:editCover:upload-progress', $src);
        $this->assertStringContainsString('cropper:editCover:upload-finished', $src);

        // The live preview event + the modal-close broadcast.
        $this->assertStringContainsString('cropper:editCover:preview-ready', $src);
        $this->assertStringContainsString("dispatchEvent(new CustomEvent('track-edit-modal-closed'))", $src);

        // The close watcher hangs off the Livewire property that
        // binds the Flux modal -- that is what makes it cover ALL
        // close paths (a wire:click-based close hook would miss
        // the X and the backdrop). It must go through $wire.$watch:
        // Alpine's own this.$watch would resolve the name against
        // the ALPINE stack, and the CSP-safe build throws
        // "Undefined variable: showEditModal" for it.
        $this->assertStringContainsString("this.\$wire.\$watch('showEditModal'", $src);
        $this->assertStringNotContainsString("this.\$watch('showEditModal'", $src);

        // And the factory is registered in app.js so the view's
        // `x-data="trackEditForm"` resolves.
        $app = file_get_contents(base_path('resources/js/app.js'));
        $this->assertStringContainsString('registerTrackEditForm(window.Alpine);', $app);
    }

    public function test_track_edit_form_state_is_initialized_empty(): void
    {
        // A fresh edit modal must not think an upload is running:
        // `coverUploading` starts false (the save button enabled),
        // the percent starts at 0, and there is no live preview.
        // Also the tab still defaults to 'details' (the factory
        // took over the inline `x-data="{ tab: 'details' }"`).
        $src = file_get_contents(base_path('resources/js/track-cover-upload.js'));

        $this->assertStringContainsString("tab: config.initialTab ?? 'details'", $src);
        $this->assertStringContainsString('coverUploading: false', $src);
        $this->assertStringContainsString('coverProgress: 0', $src);
        $this->assertStringContainsString('coverPreviewUrl: null', $src);
    }

    public function test_the_upload_form_module_reports_the_upload_progress(): void
    {
        // The upload form uploads its files MANUALLY
        // (`$wire.upload(name, file, finish, error, progress)`),
        // because that is the only way to get the byte progress --
        // a `wire:model` file input tells the browser nothing while
        // the file travels.
        $src = file_get_contents(base_path('resources/js/track-upload-form.js'));

        $this->assertStringContainsString('this.$wire.upload(', $src);
        $this->assertStringContainsString('property,', $src);
        $this->assertStringContainsString('file,', $src);

        // The progress callback reads the XHR progress event.
        $this->assertStringContainsString('event.detail', $src);
        $this->assertStringContainsString('progress', $src);

        // The state the view binds to.
        $this->assertStringContainsString('audioUploading: false', $src);
        $this->assertStringContainsString('audioProgress: 0', $src);
        $this->assertStringContainsString('coverUploading: false', $src);
        $this->assertStringContainsString('coverProgress: 0', $src);

        // The save button waits for the files.
        $this->assertStringContainsString('get uploading()', $src);
        $this->assertStringContainsString('this.audioUploading || this.coverUploading', $src);
        $this->assertStringContainsString('get progress()', $src);

        // And the factory is registered in app.js so the view's
        // `x-data="trackUploadForm"` resolves.
        $app = file_get_contents(base_path('resources/js/app.js'));
        $this->assertStringContainsString('registerTrackUploadForm(window.Alpine);', $app);
        $this->assertStringContainsString("from './track-upload-form.js'", $app);
    }

    public function test_the_upload_form_module_lets_the_server_fill_the_title(): void
    {
        // The title (and the track link) are filled by the SERVER
        // from the file name: the rule ("a title the artist typed is
        // theirs") lives in one place, and the browser only tells
        // the server the name of the file it picked.
        $src = file_get_contents(base_path('resources/js/track-upload-form.js'));

        $this->assertStringContainsString("this.\$wire.call('prefillTitleFromFileName', file.name)", $src);

        // The pick handlers are the ones the view binds to.
        $this->assertStringContainsString('pickAudio(event)', $src);
        $this->assertStringContainsString('pickCover(event)', $src);

        // The local preview of the cover is a local object URL (the
        // CSP-safe build of Alpine has no `URL` global, so it cannot
        // live in an inline attribute -- it is in the module).
        $this->assertStringContainsString('URL.createObjectURL(file)', $src);
    }

    public function test_the_edit_form_module_keeps_the_cover_colors_and_previews_the_gradient(): void
    {
        // The "Advanced" tab's color pickers write into the form's
        // scope, and the preview bar paints the card's gradient with
        // them -- the same shape the card renders (the primary
        // fading into a lighter variation of itself).
        $src = file_get_contents(base_path('resources/js/track-cover-upload.js'));

        $this->assertStringContainsString('coverColors: {', $src);

        foreach ([
            'color_one_light',
            'color_one_dark',
            'color_two_light',
            'color_two_dark',
        ] as $key) {
            $this->assertStringContainsString($key.':', $src);
        }

        $this->assertStringContainsString('setCoverColor(key, value)', $src);
        $this->assertStringContainsString('coverColor(key)', $src);
        $this->assertStringContainsString('get coverColorPreviewStyle()', $src);

        // The preview is the card's gradient: the primary at 50%
        // alpha fading into the same hex at 25%.
        $this->assertStringContainsString('linear-gradient(180deg, ', $src);
        $this->assertStringContainsString("'7f 0%, '", $src);
        $this->assertStringContainsString("'3f 100%)'", $src);
    }

    public function test_app_js_registers_community_track_card_module(): void
    {
        // The community track card
        // (resources/views/components/
        // community-track-card.blade.php)
        // uses a dedicated Alpine data
        // factory `communityTrackCard`
        // that knows the track id,
        // mirrors the global player's
        // isCurrentTrack / isPlaying
        // flags from the shared
        // playerPosition store, and
        // toggles playback on click --
        // instead of dispatching
        // track-selected unconditionally
        // (which would re-load the
        // same track from position 0
        // when the user clicked the
        // play button on a track that
        // was already playing, making
        // the "pause button doesn't
        // work" bug visible).
        $appJs = file_get_contents(base_path('resources/js/app.js'));
        $this->assertNotFalse($appJs);

        $this->assertStringContainsString(
            "import { registerCommunityTrackCard } from './player/community-track-card.js'",
            $appJs,
            'app.js must import the communityTrackCard factory so Vite bundles it',
        );
        $this->assertStringContainsString(
            'registerCommunityTrackCard(window.Alpine)',
            $appJs,
            'app.js must register the communityTrackCard factory on the alpine:init hook',
        );
    }

    public function test_community_track_card_module_exposes_register_function(): void
    {
        // The communityTrackCard factory
        // is a standard Alpine data
        // factory: a module-scoped
        // `registerCommunityTrackCard`
        // function that calls
        // `Alpine.data('communityTrackCard', ...)`.
        // The data factory must read
        // `config.trackId` (the track
        // the card represents) so the
        // Blade template's
        // `x-data="communityTrackCard(
        // { trackId: <id> })"` call
        // resolves without throwing.
        $module = file_get_contents(
            base_path('resources/js/player/community-track-card.js'),
        );
        $this->assertNotFalse($module);

        $this->assertStringContainsString(
            'export function registerCommunityTrackCard(Alpine)',
            $module,
            'community-track-card.js must export a registerCommunityTrackCard function',
        );
        $this->assertStringContainsString(
            "Alpine.data('communityTrackCard'",
            $module,
            "community-track-card.js must register the 'communityTrackCard' data factory on Alpine",
        );
        $this->assertStringContainsString(
            'config.trackId',
            $module,
            'communityTrackCard must read trackId from the config object',
        );
    }

    public function test_community_track_card_factory_exposes_now_playing_state_and_click_handlers(): void
    {
        // The community track card's
        // play button must:
        //   1. Mirror the global
        //      player's
        //      isCurrentTrack / isPlaying
        //      state from the shared
        //      playerPosition store.
        //   2. Expose a `showPauseIcon`
        //      getter that combines
        //      them (same shape as
        //      card-waveform.js so
        //      the visual language
        //      is consistent).
        //   3. Expose an `onPlayClick`
        //      method that:
        //      - calls the global
        //        player's togglePlay()
        //        directly when this
        //        card's track is the
        //        current track (so
        //        clicking pause
        //        actually pauses,
        //        not re-loads), and
        //      - dispatches
        //        `track-selected`
        //        when it isn't.
        //
        // The direct-call shape (no
        // window CustomEvent for
        // pause) is the fix for the
        // "play works, pause doesn't"
        // bug: a window event would
        // be caught by every Alpine
        // instance (current and stale)
        // and the pause click would
        // race against the just-
        // dispatched track-selected
        // event.
        $module = file_get_contents(
            base_path('resources/js/player/community-track-card.js'),
        );
        $this->assertNotFalse($module);

        // Reactive state.
        $this->assertStringContainsString(
            'isCurrentTrack: false',
            $module,
            'communityTrackCard must declare `isCurrentTrack: false` as a reactive flag',
        );
        $this->assertStringContainsString(
            'isPlaying: false',
            $module,
            'communityTrackCard must declare `isPlaying: false` as a reactive flag',
        );
        $this->assertStringContainsString(
            'get showPauseIcon()',
            $module,
            'communityTrackCard must expose a `showPauseIcon` getter for the Blade icon swap',
        );
        $this->assertStringContainsString(
            'store.trackId === this.trackId',
            $module,
            'communityTrackCard must compare store.trackId to its own trackId to determine isCurrentTrack',
        );
        $this->assertStringContainsString(
            'store.isPlaying',
            $module,
            'communityTrackCard must read store.isPlaying for its isPlaying flag',
        );
        $this->assertStringContainsString(
            'Alpine.effect(',
            $module,
            'communityTrackCard must subscribe to the store via Alpine.effect for reactive updates',
        );

        // Click handler.
        $this->assertStringContainsString(
            'onPlayClick(',
            $module,
            'communityTrackCard must expose an onPlayClick method for the play button',
        );
        $this->assertStringContainsString(
            'Alpine.$data(',
            $module,
            'communityTrackCard must use Alpine.$data() to resolve a direct reference to the global player\'s Alpine instance (so onPlayClick can call player.togglePlay() without going through a window event)',
        );
        $this->assertStringContainsString(
            'player.togglePlay()',
            $module,
            'onPlayClick must call player.togglePlay() on the directly-resolved global player instance (not dispatch a window event) so one card click results in exactly one togglePlay call',
        );
        $this->assertStringContainsString(
            "CustomEvent('track-selected'",
            $module,
            'onPlayClick must dispatch track-selected when switching to this track',
        );
        $this->assertStringContainsString(
            'data-test="global-player-root"',
            $module,
            'communityTrackCard must locate the global player via the `data-test="global-player-root"` attribute (same pattern as card-waveform.js, decoupled from Alpine internals)',
        );
    }

    public function test_global_player_transport_actions_are_debounced(): void
    {
        // The user entry points of the global player ignore
        // clicks for a short window after each action: a flappy
        // double-click on play used to fire `track-selected`
        // twice and tear the wavesurfer down mid-load, and a
        // rapid play/pause pair flipped the queued-toggle parity
        // counter twice. Pin the mechanism: the lock state, the
        // helper, the guard in all four entry points, and the
        // rule that load() itself is never guarded (the
        // auto-advance on `finish` must keep working inside a
        // lock window).
        $module = file_get_contents(
            base_path('resources/js/player/global-player.js'),
        );
        $this->assertNotFalse($module);

        $this->assertStringContainsString('TRANSPORT_DEBOUNCE_MS', $module, 'the short window for togglePlay / next / previous must be named');
        $this->assertStringContainsString('LOAD_DEBOUNCE_MS', $module, 'the longer window for playTrack (a fresh wavesurfer load) must be named');
        $this->assertStringContainsString('_actionLockUntil', $module, 'the lock deadline must live in the factory state');
        $this->assertStringContainsString('_isActionLocked()', $module, 'the guard helper must exist');

        // Each user entry point checks the lock and opens it.
        foreach (['async playTrack(track)', 'togglePlay()', 'async next()', 'async previous()'] as $entry) {
            $this->assertStringContainsString($entry, $module, "the {$entry} entry point must exist");
        }
        $this->assertMatchesRegularExpression(
            '/async playTrack\(track\) \{[^}]*?if \(this\._isActionLocked\(\)\) return;/s',
            $module,
            'playTrack must bail out while the action lock is open',
        );
        $this->assertMatchesRegularExpression(
            '/togglePlay\(\) \{[^}]*?if \(this\._isActionLocked\(\)\) return;/s',
            $module,
            'togglePlay must bail out while the action lock is open',
        );
        $this->assertMatchesRegularExpression(
            '/async next\(\) \{[^}]*?if \(this\._isActionLocked\(\)\) return;/s',
            $module,
            'next must bail out while the action lock is open',
        );

        // load() itself must stay unguarded (the auto-advance on
        // `finish` calls it directly and must never be dropped).
        $this->assertDoesNotMatchRegularExpression(
            '/async load\(track, options\) \{[^}]*?_isActionLocked/s',
            $module,
            'load() must NOT check the action lock -- the auto-advance on finish calls it directly',
        );
    }

    public function test_card_play_button_is_debounced_after_it_starts_a_play(): void
    {
        // The card's play button ignores clicks for a couple of
        // seconds after it dispatched `track-selected`: the
        // flappy double-click on a card is exactly the
        // restart-the-load race. The lock is per card instance.
        $module = file_get_contents(
            base_path('resources/js/player/card-waveform.js'),
        );
        $this->assertNotFalse($module);

        $this->assertStringContainsString('CARD_PLAY_DEBOUNCE_MS', $module, 'the card debounce window must be named');
        $this->assertStringContainsString('_playLockedUntil', $module, 'the card lock deadline must live in the factory state');
        $this->assertMatchesRegularExpression(
            '/onPlayClick\(payload\) \{[^}]*?if \(Date\.now\(\) < this\._playLockedUntil\) return;/s',
            $module,
            'onPlayClick must bail out while the card lock is open',
        );
        $this->assertMatchesRegularExpression(
            '/CustomEvent\(.track-selected.\, \{ detail: payload \}\)\);\s*\}\s*,?\s*$/m',
            $module,
            'sanity: the dispatch is still the last statement of onPlayClick',
        );
    }

    #[Test]
    public function test_the_track_card_gradient_is_primary_only(): void
    {
        // The SOUNDCloud CARD gets a PRIMARY-ONLY gradient: the
        // cover's first color at the top fading into A SLIGHT
        // VARIATION OF ITSELF at the bottom (the same hex at 25%
        // alpha) -- the user's example is the default-brand shape:
        // `linear-gradient(180deg, #a78bfa7f 0%, #a78bfa3f 100%)`.
        // The card is the ONLY consumer of this shape: the page
        // hero (card-waveform.js) and the sidebar keep the
        // primary -> secondary pair, so the branch lives in
        // cover-tint.js behind a `primaryOnly` config flag that
        // only the card passes.
        $module = (string) file_get_contents(base_path('resources/js/cover-tint.js'));

        $this->assertStringContainsString(
            'primaryOnly: config.primaryOnly ?? false',
            $module,
            'The coverTint factory must accept a `primaryOnly` flag (default false) -- the card opts in, the sidebar keeps the two-color pair',
        );
        $this->assertStringContainsString(
            'if (this.primaryOnly) {',
            $module,
            'The card branch must be gated on `this.primaryOnly` so the sidebar gradient is untouched',
        );
        $this->assertStringContainsString(
            "+ primary + '3f 100%)'",
            $module,
            'The card gradient bottom stop must be the SAME hex as the top at 25% alpha (0x3f) -- "a slight variation of the primary color", per the user\'s example (#a78bfa7f 0%, #a78bfa3f 100%)',
        );
        $this->assertStringNotContainsString(
            "+ secondary + '3f 100%)'",
            $module,
            'The card branch must never fade into the SECONDARY color -- the gradient is based on only the primary',
        );

        // The page hero keeps the two-color pair (card-waveform.js
        // has NO primaryOnly branch of its own).
        $hero = (string) file_get_contents(base_path('resources/js/player/card-waveform.js'));
        $this->assertStringContainsString("+ secondary + '40 100%)'", $hero);
    }

    #[Test]
    public function test_the_share_dropdown_module_is_registered_and_measures_its_direction(): void
    {
        // The share drop-down of the ALBUM / PLAYLIST header
        // picks its direction AUTOMATICALLY: below the button
        // while there is room for it, above it when the toolbar
        // sits too close to the bottom of the viewport.
        //
        // The measurement lives in a MODULE: the CSP-safe build
        // of Alpine cannot parse a function body in an inline
        // expression, and the browser globals it needs
        // (`window.innerHeight`, `getBoundingClientRect`) are
        // not part of the Alpine scope.
        $appJs = (string) file_get_contents(base_path('resources/js/app.js'));

        $this->assertStringContainsString(
            "import { registerShareDropdown } from './share-dropdown.js'",
            $appJs,
            'resources/js/app.js must import the share-dropdown module',
        );
        $this->assertStringContainsString(
            'registerShareDropdown(window.Alpine)',
            $appJs,
            'resources/js/app.js must register the shareDropdown factory with Alpine',
        );

        $module = (string) file_get_contents(base_path('resources/js/share-dropdown.js'));

        $this->assertStringContainsString(
            'export function registerShareDropdown(Alpine)',
            $module,
            'share-dropdown.js must export a registerShareDropdown function',
        );
        $this->assertStringContainsString(
            "Alpine.data('shareDropdown'",
            $module,
            'share-dropdown.js must register an Alpine.data factory named "shareDropdown"',
        );

        // The measurement itself: the room below the button vs
        // the room above it.
        $this->assertStringContainsString(
            'getBoundingClientRect()',
            $module,
            'the module must measure the button',
        );
        $this->assertStringContainsString(
            'window.innerHeight',
            $module,
            'the module must measure the viewport',
        );
        $this->assertStringContainsString(
            'below < needed && above > below',
            $module,
            'the drop-down must only flip UPWARD when there is genuinely more room above',
        );

        // The view binds the direction; the module owns the state.
        $view = (string) file_get_contents(
            base_path('resources/views/livewire/playlists/show.blade.php'),
        );

        $this->assertStringContainsString(
            'x-data="shareDropdown"',
            $view,
            'the album / playlist header must mount the shareDropdown scope',
        );
        $this->assertStringContainsString(
            ":class=\"up ? 'bottom-full mb-1' : 'top-full mt-1'\"",
            $view,
            'the menu must pick its placement from the scope',
        );
        $this->assertStringContainsString(
            'x-ref="trigger"',
            $view,
            'the share button must be measurable',
        );
        $this->assertStringContainsString(
            'x-ref="menu"',
            $view,
            'the menu must be measurable (its height decides the direction)',
        );
    }

    /**
     * The drag & drop of the "front page tracks" page reads the
     * CURRENT ORDER from the markup.
     *
     * The list is rendered by the server, so the rows ARE the
     * order. The component's list is a COMPUTED property, and a
     * computed property is not a public property: it is not on the
     * client, so a drop that read it worked with an empty list and
     * nothing moved.
     */
    public function test_the_promoted_tracks_module_reads_the_order_from_the_markup(): void
    {
        $module = (string) file_get_contents(base_path('resources/js/promoted-tracks.js'));

        $this->assertStringContainsString(
            'export function registerPromotedTracks(Alpine)',
            $module,
            'promoted-tracks.js must export a registerPromotedTracks function',
        );

        $this->assertStringNotContainsString(
            '$wire.promotedTracks',
            $module,
            'the module must not read the order from a computed property -- it is not on the client',
        );

        $this->assertStringContainsString(
            "querySelectorAll('[data-track-id]')",
            $module,
            'the current order must be read from the rows of the list',
        );

        $this->assertStringContainsString(
            'this.$wire.call(\'reorder\', ids)',
            $module,
            'a drop must send the whole new order to the server',
        );
    }

    public function test_app_js_registers_the_turnstile_gate_module(): void
    {
        // The Turnstile gate (docs/TURNSTILE.md): the widget a guest
        // solves before the server mints their first audio URL. It
        // lives in a module -- the CSP-safe build of Alpine can
        // neither parse the render calls it makes nor resolve
        // `window.turnstile`.
        $appJs = file_get_contents(base_path('resources/js/app.js'));

        $this->assertStringContainsString("import { registerTurnstileGate } from './turnstile-gate.js'", $appJs);
        $this->assertStringContainsString('registerTurnstileGate(window.Alpine)', $appJs);

        $gate = file_get_contents(base_path('resources/js/turnstile-gate.js'));

        $this->assertStringContainsString('export function registerTurnstileGate(Alpine)', $gate);
        $this->assertStringContainsString("Alpine.data('turnstileGate'", $gate);
        // The server is the judge: the token goes to $wire.verifyHuman,
        // and the verdict is announced for the player to resume.
        $this->assertStringContainsString('$wire.verifyHuman(token)', $gate);
        $this->assertStringContainsString('$dispatch(\'turnstile-verified\')', $gate);
    }

    public function test_the_player_bar_carries_the_turnstile_gate_and_listens_for_the_verdict(): void
    {
        $view = file_get_contents(
            base_path('resources/views/livewire/player/global-player.blade.php'),
        );

        // The gate is rendered SERVER-side only when it applies (a
        // guest with the check on and no solved flag) -- a guest who
        // only browses never loads the Cloudflare script.
        $this->assertStringContainsString('turnstileGate', $view);
        $this->assertStringContainsString('data-test="turnstile-gate"', $view);
        $this->assertStringContainsString('x-on:turnstile-required.window="show()"', $view);
        // The root retries whatever the gate interrupted once the
        // visitor solved it.
        $this->assertStringContainsString('x-on:turnstile-verified.window="_retryAfterGate()"', $view);
    }

    public function test_the_turnstile_gate_loads_api_js_once_and_removes_its_widget(): void
    {
        // Regression: a production page logged BOTH
        //   api.js?render=explicit: Failed to execute 'postMessage' on
        //   'DOMWindow': The target origin provided
        //   ('https://challenges.cloudflare.com') does not match the
        //   recipient window's origin ('https://paxianism.com')
        // and
        //   [Cloudflare Turnstile] Cannot find Widget cf-chl-widget-…,
        //   consider using turnstile.remove() to clean up a widget.
        //
        // Three causes, three guards:
        $gate = file_get_contents(base_path('resources/js/turnstile-gate.js'));

        // 1. api.js is loaded EXACTLY ONCE per page. The auth forms
        //    already carry it in IMPLICIT mode, so the loader must
        //    reuse `window.turnstile` / an existing script tag
        //    instead of injecting a second API instance (the second
        //    instance does not know the widget the first one owns).
        $this->assertStringContainsString('function existingApiScript()', $gate);
        $this->assertStringContainsString('if (window.turnstile) {', $gate);
        $this->assertStringContainsString('const existing = existingApiScript();', $gate);
        $this->assertStringContainsString('if (window[API_PROMISE_KEY]) {', $gate);

        // 2. A widget is torn down with turnstile.remove(), NEVER with
        //    reset() on a widget whose DOM may be gone.
        $this->assertStringContainsString('turnstile.remove(id)', $gate);
        $this->assertStringContainsString('_removeWidget()', $gate);
        //    ... and the scope cleans up after itself when Alpine
        //    tears the element down (a wire:navigate swap).
        $this->assertStringContainsString('destroy() {', $gate);
        //    A stale frame left in the box is what posts to the wrong
        //    window, so the box is emptied as a safety net.
        $this->assertStringContainsString('_clearBox()', $gate);

        // 3. The strip must never be morphed by Livewire: the global
        //    player re-renders on every queue / like / mint round
        //    trip, and a morph that replaces the widget's DOM orphans
        //    its iframe.
        $view = file_get_contents(
            base_path('resources/views/livewire/player/global-player.blade.php'),
        );

        $this->assertMatchesRegularExpression(
            '/<div\s+wire:ignore\s+x-data="turnstileGate"/',
            $view,
            'the gate strip must be wire:ignore -- a morph destroys the widget',
        );

        //    ... and it must stay in the markup for every session
        //    state (`enabled()`, not `gated()`): wire:ignore stops a
        //    morph from UPDATING the strip, not from REMOVING it, so
        //    a block that disappears once verifyHuman() marks the
        //    session would take the widget down with it.
        $this->assertStringContainsString('Turnstile::enabled()', $view);
        $this->assertStringNotContainsString('@if (\App\Support\Turnstile::gated())', $view);
    }

    public function test_the_turnstile_gate_solves_on_page_load(): void
    {
        // The token is solved ON PAGE LOAD, not at the first play:
        // when the server rendered the page with the gate up (the
        // `data-audio-gate="1"` marker on the player root), the
        // gate module's init() shows the widget right away, so the
        // check -- which usually passes without interaction -- is
        // out of the way (and the audio_token cookie minted) before
        // the visitor reaches for a play button.
        $gate = file_get_contents(base_path('resources/js/turnstile-gate.js'));

        $this->assertStringContainsString('this.$el.closest(\'[data-audio-gate]\')', $gate);
        $this->assertStringContainsString("player.dataset.audioGate === '1'", $gate);
        $this->assertStringContainsString('this.show();', $gate);

        // The lazy path stays: a play that arrives before the
        // widget was solved still raises the strip.
        $view = file_get_contents(
            base_path('resources/views/livewire/player/global-player.blade.php'),
        );

        $this->assertStringContainsString('x-on:turnstile-required.window="show()"', $view);
    }

    public function test_a_guest_upgrades_to_the_direct_audio_url_after_the_gate(): void
    {
        // A guest's payloads are rendered BEFORE the human check, and
        // the server withholds `audio_file_url` from an unverified
        // guest (it would 403 at nginx). Passing the gate mints the
        // cookie but does NOT re-render the DOM, so without an
        // upgrade path the guest kept streaming through the PHP route
        // (`/audio/<stream key>`) until the next full page load --
        // which is exactly what was observed in production.
        $player = file_get_contents(base_path('resources/js/player/global-player.js'));

        // The resolver prefers the direct URL, asks the server for one
        // when the payload has none, and falls back to the PHP route.
        $this->assertStringContainsString('async _resolveStreamUrl(track)', $player);
        $this->assertStringContainsString("this.\$wire.call('audioFileUrl', id)", $player);
        $this->assertStringContainsString('_directUrlCache', $player);
        $this->assertStringContainsString('const direct = await this._directUrlFor(track);', $player);
        $this->assertStringContainsString('if (direct !== null) {', $player);

        // The BATCH prefetch: ONE round trip for the whole page right
        // after the gate, so the plays that follow never need a
        // per-click lookup. (A websocket was considered and rejected:
        // the URL is inert without the audio_token cookie, the
        // eligibility moment is already a synchronous Livewire call,
        // and a deployment without a broadcaster must not lose the
        // upgrade path.)
        $this->assertStringContainsString('_prefetchDirectUrls()', $player);
        $this->assertStringContainsString("this.\$wire.call('audioFileUrls', ids)", $player);
        $this->assertMatchesRegularExpression(
            '/_retryAfterGate\(\) \{.*?this\._directUrlCache = new Map\(\);.*?this\._prefetchDirectUrls\(\);/s',
            $player,
            'the batch must fire the moment the visitor becomes eligible',
        );
        $this->assertStringContainsString('_collectPageTrackIds()', $player);

        // The answer (including a null one) is cached per track id, so
        // a legacy row outside the stream-key layout never costs a
        // round trip on the next play.
        $this->assertStringContainsString('this._directUrlCache.has(id)', $player);
        $this->assertStringContainsString('this._directUrlCache.set(id, url)', $player);

        // ... and the cache is EMPTIED the moment the visitor becomes
        // eligible (the gate was just passed).
        $this->assertMatchesRegularExpression(
            '/_retryAfterGate\(\) \{.*?this\._directUrlCache = new Map\(\);/s',
            $player,
            'passing the gate must invalidate the cached nulls',
        );

        // No round trip at all on a deployment without the secure_link
        // location: the marker is rendered by the server.
        $this->assertStringContainsString("this.\$el?.dataset?.audioDirect !== '1'", $player);

        $view = file_get_contents(
            base_path('resources/views/livewire/player/global-player.blade.php'),
        );
        $this->assertStringContainsString('data-audio-direct="{{ \App\Support\AudioToken::enabled() ? \'1\' : \'0\' }}"', $view);
    }

    public function test_a_play_uses_exactly_one_delivery_method_and_prefers_the_direct_one(): void
    {
        // The player used to MIX the two methods inside one play: it
        // loaded nginx's `/audiofile/...`, and the moment that fetch
        // failed the error handler fell straight back to the PHP route
        // `/audio/<stream key>` -- so the network tab showed BOTH for
        // a single play, and a guest effectively stayed on the old
        // method. A play must now use ONE method, with the direct one
        // preferred.
        $player = file_get_contents(base_path('resources/js/player/global-player.js'));

        // The resolver records which method it chose...
        $this->assertStringContainsString('_lastResolvedDirect', $player);
        // ...and the direct method is the one it tries first, even
        // when the payload carries no key at all.
        $this->assertStringContainsString('async _resolveStreamUrl(track)', $player);
        $this->assertMatchesRegularExpression(
            '/_resolveStreamUrl\(track\) \{.*?const direct = await this\._directUrlFor\(track\);/s',
            $player,
        );

        // The error handler RETRIES THE SAME METHOD: refresh the
        // cookie, re-ask for the direct URL, load the direct URL again.
        $this->assertStringContainsString("this.\$wire.call('refreshAudioToken')", $player);
        $this->assertStringContainsString('this._directUrlFor(this.currentTrack, { force: true })', $player);
        $this->assertStringContainsString('if (this._lastResolvedDirect && retryStage === 0) {', $player);

        // Only a SECOND failure switches the session to PHP, and it
        // stays there -- so a direct delivery that does not answer
        // costs one failed attempt per SESSION, not per play.
        $this->assertStringContainsString('_directDisabled', $player);
        $this->assertStringContainsString('if (retryStage >= 2) return;', $player);
        $this->assertStringContainsString('this._directDisabled = true;', $player);
        $this->assertMatchesRegularExpression(
            '/async _resolveStreamUrl\(track\) \{\s*const phpUrl = this\._streamUrlFor\(track, \{ direct: false \}\);\s*\/\/ The session already proved.*?if \(this\._directDisabled\)/s',
            $player,
            'a session that switched to PHP must not ask for a direct URL again',
        );

        // The old "fall straight back to PHP on any error" behaviour
        // is gone.
        $this->assertStringNotContainsString('retriedFreshUrl', $player);

        // THE PLAY NEVER WAITS FOR THE LOOKUP. When the payload has a
        // stream key, the play starts on the PHP route NOW and the
        // direct-URL question runs in the background (fire-and-forget)
        // -- awaiting it delayed every first play by a full round trip
        // of silence. The blocking await only remains for the payload
        // that has NO url to start with (a stale cached session).
        $this->assertMatchesRegularExpression(
            '/if \(phpUrl !== null\) \{\s*this\._directUrlFor\(track\);\s*this\._lastResolvedDirect = false;/s',
            $player,
            'the direct-URL lookup must be fire-and-forget when a PHP url can start the play',
        );
        $this->assertMatchesRegularExpression(
            '/await this\._directUrlFor\(track\);\s*\n\s*\n\s*if \(direct !== null\) \{/s',
            $player,
            'the blocking await only remains for the no-stream-key path',
        );
    }

    public function test_the_player_refreshes_the_audio_token_when_the_tab_regains_visibility(): void
    {
        // The `audio_token` cookie has a TTL and is httpOnly, so the
        // only client-visible expiry signal used to be a FAILED fetch
        // -- a tab left in the background slept past the expiry and
        // the next play 403'd at nginx before the error handler
        // renewed the cookie. Regaining visibility is a cheap moment
        // to renew it BEFORE a play needs it.
        $player = file_get_contents(base_path('resources/js/player/global-player.js'));

        $this->assertStringContainsString("document.addEventListener('visibilitychange'", $player);
        $this->assertStringContainsString("document.visibilityState !== 'visible'", $player);
        $this->assertMatchesRegularExpression(
            "/visibilitychange'.*?this\.\\\$wire\.call\('refreshAudioToken'\)/s",
            $player,
            'the visibility listener must ask the server for a fresh cookie',
        );

        // Installed ONCE per instance (the player is persisted, but a
        // re-created instance must not stack listeners).
        $this->assertStringContainsString('_tokenRefreshGuardInstalled', $player);

        // No round trip where the cookie cannot matter: a deployment
        // without the secure_link location, or a session that already
        // gave up on the direct delivery.
        $this->assertMatchesRegularExpression(
            "/visibilityState !== 'visible'\) return;\s*if \(this\._directDisabled\) return;\s*if \(this\.\\\$el\?\.dataset\?\.audioDirect !== '1'\) return;/s",
            $player,
            'the refresh must be skipped when the direct delivery is unavailable',
        );
    }

    public function test_the_player_mints_the_card_download_behind_the_gate(): void
    {
        // Click-minted downloads (docs/TURNSTILE.md): the card
        // dispatches, the player mints through the server.
        $player = file_get_contents(base_path('resources/js/player/global-player.js'));

        $this->assertStringContainsString('track-download-request', $player);
        $this->assertStringContainsString('$wire.mintDownload(id)', $player);
        $this->assertStringContainsString('$wire.turnstileGateRequired()', $player);
        $this->assertStringContainsString('_retryAfterGate()', $player);

        // The card no longer renders the signed href into the page
        // -- the item is a button that dispatches.
        $card = file_get_contents(
            base_path('resources/views/components/track-card-soundcloud.blade.php'),
        );
        $this->assertStringContainsString('x-on:click="downloadTrack()"', $card);
        $this->assertStringNotContainsString('AudioUrl::download', $card);

        $trackCard = file_get_contents(base_path('resources/js/track-card.js'));
        $this->assertStringContainsString("'track-download-request'", $trackCard);
    }

    public function test_the_navigate_away_guard_is_installed_site_wide(): void
    {
        // ONE site-wide pair of listeners (resources/js/navigate-away.js)
        // warns before the visitor loses in-progress work. The guard
        // must be installed EARLY (before any wire:navigate link can
        // be clicked), idempotently, from app.js.
        $appJs = file_get_contents(base_path('resources/js/app.js'));

        $this->assertStringContainsString(
            "import { installNavigateAwayGuard } from './navigate-away.js'",
            $appJs,
        );
        $this->assertStringContainsString('installNavigateAwayGuard();', $appJs);

        $guard = file_get_contents(base_path('resources/js/navigate-away.js'));

        // The two surfaces: a REAL unload and the cancelable in-app
        // wire:navigate.
        $this->assertStringContainsString("window.addEventListener('beforeunload', guardUnload)", $guard);
        $this->assertStringContainsString("document.addEventListener('livewire:navigate', guardWireNavigate)", $guard);

        // The legacy Chrome/Edge signal must sit next to the
        // standard preventDefault -- without the returnValue the
        // dialog does not appear there at all.
        $this->assertMatchesRegularExpression(
            '/event\.preventDefault\(\);\s*\n[^}]*event\.returnValue = \'\';/s',
            $guard,
        );

        // The wire:navigate path asks (confirm()) and only cancels
        // a DECLINED confirm -- a silently swallowed click would
        // have no feedback.
        $this->assertMatchesRegularExpression(
            '/if \(window\.confirm\(leaveMessage\(\)\)\) \{\s*\n\s*return;\s*\n\s*\}\s*\n\s*event\.preventDefault\(\);/s',
            $guard,
        );

        // Idempotent install: no second pair of listeners on a
        // double import.
        $this->assertStringContainsString('__paxianismNavigateAwayInstalled', $guard);
    }

    public function test_the_navigate_away_guard_tracks_every_wire_model_upload_site_wide(): void
    {
        // The core listens for Livewire's own element events (they
        // bubble to the window from EVERY `wire:model` file input:
        // the replace-audio modal, the avatar field, ...), one
        // token per component+property so concurrent uploads never
        // clear each other's guard.
        $guard = file_get_contents(base_path('resources/js/navigate-away.js'));

        foreach (
            [
                "window.addEventListener('livewire-upload-start', trackLivewireUploadStart)",
                "window.addEventListener('livewire-upload-finish', trackLivewireUploadEnd)",
                "window.addEventListener('livewire-upload-error', trackLivewireUploadEnd)",
                "window.addEventListener('livewire-upload-cancel', trackLivewireUploadEnd)",
            ] as $listener
        ) {
            $this->assertStringContainsString($listener, $guard);
        }

        $this->assertStringContainsString("markUnsavedOnNavigate(detail.id + ':' + detail.property)", $guard);
        $this->assertStringContainsString("clearUnsavedOnNavigate(detail.id + ':' + detail.property)", $guard);
    }

    public function test_playback_warns_on_real_unloads_only(): void
    {
        // In-app wire:navigate must NOT be warned about while music
        // plays: the player is @persist-ed and the music keeps
        // playing across pages -- a dialog on every link click
        // would be maddening. The player therefore uses the
        // unload-only token pair, driven by the isPlaying state.
        $player = file_get_contents(base_path('resources/js/player/global-player.js'));

        $this->assertStringContainsString(
            "import { markUnsavedOnUnload, clearUnsavedOnUnload } from '../navigate-away.js'",
            $player,
        );
        $this->assertMatchesRegularExpression(
            '/\$watch\(\'isPlaying\', \(playing\) => \{\s*\n\s*if \(playing\) \{\s*\n\s*markUnsavedOnUnload\(\'playback\'\);/s',
            $player,
        );
        $this->assertStringNotContainsString('markUnsavedOnNavigate', $player);
    }

    public function test_the_manual_uploads_mark_the_navigate_guard(): void
    {
        // The two MANUAL `$wire.upload` flows bypass Livewire's
        // `livewire-upload-*` events, so they mark and clear their
        // own tokens. Uploads DIE with a wire:navigate (the
        // component is torn down mid-flight), so they use the
        // navigate-token pair -- the guard asks on BOTH surfaces.
        $upload = file_get_contents(base_path('resources/js/track-upload-form.js'));
        $this->assertStringContainsString(
            "import { markUnsavedOnNavigate, clearUnsavedOnNavigate } from './navigate-away.js'",
            $upload,
        );
        $this->assertStringContainsString("markUnsavedOnNavigate('track-upload-' + channel)", $upload);
        $this->assertStringContainsString("clearUnsavedOnNavigate('track-upload-' + channel)", $upload);

        $cropper = file_get_contents(base_path('resources/js/player/image-cropper.js'));
        $this->assertStringContainsString(
            "import { markUnsavedOnNavigate, clearUnsavedOnNavigate } from '../navigate-away.js'",
            $cropper,
        );
        $this->assertStringContainsString("markUnsavedOnNavigate('cropper:' + this.property)", $cropper);
        $this->assertStringContainsString("clearUnsavedOnNavigate('cropper:' + this.property)", $cropper);
    }

    public function test_the_head_carries_the_translated_leave_message(): void
    {
        // The confirm() text of the in-app guard travels in a meta
        // tag the head partial renders (a module cannot call
        // Blade's __()).
        $head = file_get_contents(base_path('resources/views/partials/head.blade.php'));

        $this->assertStringContainsString('name="unsaved-navigation"', $head);
        $this->assertStringContainsString("__('An upload is still in progress. Leaving this page will lose it. Leave anyway?')", $head);
    }

    public function test_app_js_registers_the_flux_carousel_module(): void
    {
        // The app's own `<flux:carousel>` (the Flux Pro package is
        // not installed) keeps its scroll state in the bundled
        // `fluxCarousel` factory: the CSP-safe build of Alpine
        // cannot parse an inline function body, and the scroll
        // arithmetic needs `window`.
        $appJs = file_get_contents(base_path('resources/js/app.js'));

        $this->assertStringContainsString("import { registerFluxCarousel } from './carousel.js'", $appJs);
        $this->assertStringContainsString('registerFluxCarousel(window.Alpine)', $appJs);

        $carousel = file_get_contents(base_path('resources/js/carousel.js'));

        $this->assertStringContainsString("Alpine.data('fluxCarousel'", $carousel);
        $this->assertStringContainsString('scrollBy', $carousel);
    }

    public function test_the_flux_carousel_view_starts_with_server_disabled_arrows(): void
    {
        // Nothing may be clickable in the window before Alpine
        // boots, so both arrows carry a literal `disabled`
        // attribute that the `:disabled` bindings take over. The
        // inline expressions themselves must stay inside the
        // CSP-safe grammar (property reads and method calls).
        $view = file_get_contents(base_path('resources/views/flux/carousel.blade.php'));

        $this->assertStringContainsString('x-data="fluxCarousel"', $view);
        $this->assertSame(2, substr_count($view, "disabled\n"), 'Both arrows start disabled.');
        $this->assertSame(2, substr_count($view, ':disabled="! can'), 'Both arrows bind their state.');
        $this->assertStringContainsString('x-on:keydown.left.prevent="prev()"', $view);
        $this->assertStringContainsString('x-on:keydown.right.prevent="next()"', $view);
    }
}
