<?php

declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Pins the global player's queue behaviour.
 *
 * These tests do not execute JS -- they assert on the source of
 * `resources/js/player/global-player.js` and on the queue panel's
 * Blade template, the same way `JsModulesTest` pins the wiring of
 * the other client-side modules.
 *
 * The three behaviours they pin:
 *
 *  1. a QUEUE ADVANCE (the next / previous buttons, the
 *     auto-advance on 'finish') starts the track from 0 -- NOT
 *     from the resume position that was saved for it;
 *  2. the queue panel shows NO tracks after "Clear" was pressed
 *     (not even the "now playing" strip);
 *  3. the now-playing track is always the FIRST entry of the
 *     queue, so the next / previous buttons keep working after
 *     the queue was cleared and a new track was added.
 */
class GlobalPlayerQueueTest extends TestCase
{
    private function module(): string
    {
        $source = file_get_contents(base_path('resources/js/player/global-player.js'));

        $this->assertIsString($source, 'The global player module must be readable.');

        return $source;
    }

    public function test_a_queue_advance_starts_the_track_from_zero(): void
    {
        $module = $this->module();

        // Every queue advance passes `fromQueue: true` to `load()`.
        $this->assertSame(
            4,
            substr_count($module, '}, { fromQueue: true });'),
            'The next button, the previous button (both branches) and the auto-advance must load the track with `{ fromQueue: true }`',
        );

        $this->assertStringContainsString(
            'async load(track, options) {',
            $module,
            'load() must accept an options argument',
        );

        $this->assertStringContainsString(
            'this._startFromZero = Boolean(options?.fromQueue);',
            $module,
            'load() must record whether the track is being loaded as part of a queue advance',
        );
    }

    public function test_a_queue_advance_skips_and_clears_the_resume_position(): void
    {
        $module = $this->module();

        $this->assertStringContainsString(
            'const stored = startFromZero ? 0 : this._loadPosition(trackId);',
            $module,
            "The wavesurfer's 'ready' handler must skip the saved resume position for a queue advance",
        );

        $this->assertStringContainsString(
            'if (startFromZero) {',
            $module,
            "The wavesurfer's 'ready' handler must handle the queue-advance case",
        );

        $this->assertStringContainsString(
            'this._clearPosition(trackId);',
            $module,
            'A queue advance must clear the saved resume position, so the track does not jump back to the old point later',
        );

        // The flag is captured BEFORE the listener is attached: a
        // second load() could flip it before the wavesurfer is ready.
        $this->assertStringContainsString(
            'const startFromZero = this._startFromZero;',
            $module,
            'The queue-advance flag must be captured before the wavesurfer listener is attached',
        );
    }

    public function test_the_now_playing_track_is_restored_to_the_front_of_the_queue(): void
    {
        $module = $this->module();

        $this->assertStringContainsString(
            '_restoreQueueInvariant() {',
            $module,
            'The player must expose a _restoreQueueInvariant() helper',
        );

        $this->assertStringContainsString(
            'this._restoreQueueInvariant();',
            $module,
            'The queue watcher must restore the queue invariant after every queue change',
        );

        $this->assertStringContainsString(
            '$watch(\'$wire.queue\'',
            $module,
            'The player must watch the Livewire queue property',
        );

        // The helper must leave an EMPTY queue alone -- that is
        // what the "Clear" button means.
        $this->assertStringContainsString(
            'if (this.queue.length === 0) return;',
            $module,
            'An empty queue must be left alone: the "Clear" button empties it on purpose',
        );

        $this->assertStringContainsString(
            'this.$wire.call(\'playTrackInQueue\', this.currentTrack.id);',
            $module,
            'The now-playing track must be put back at the front of the queue (the id is a SCALAR, not an array)',
        );
    }

    public function test_the_previous_button_restarts_the_track_first_and_goes_back_on_the_second_press(): void
    {
        $module = $this->module();

        // The two-step "previous" button: the FIRST press sends the
        // playhead back to the beginning of the track that is
        // playing, the SECOND press goes to the previous track.
        $this->assertStringContainsString(
            '_previousRestarted: false,',
            $module,
            'The player must keep a flag that remembers that the previous button already restarted the track',
        );

        $this->assertStringContainsString(
            'if (! this._previousRestarted) {',
            $module,
            'The first press of the previous button must restart the track that is playing',
        );

        $this->assertStringContainsString(
            'this._seekToStart();',
            $module,
            'The first press of the previous button must move the playhead back to the beginning',
        );

        $this->assertStringContainsString(
            'const item = this.queue[this.currentIndex - 1];',
            $module,
            'The second press of the previous button must go to the previous track in the queue',
        );

        // The flag is reset when a new track is loaded, so every
        // track starts the two-step cycle over.
        $this->assertStringContainsString(
            'this._previousRestarted = false;',
            $module,
            'The flag must be reset when a new track is loaded',
        );

        // The restart must NOT resume a paused track.
        $this->assertStringContainsString(
            '_seekToStart() {',
            $module,
            'The player must expose a _seekToStart() helper',
        );

        // The restart must NOT resume a paused track: the helper
        // only moves the playhead.
        $start = strpos($module, '_seekToStart() {');
        $this->assertNotFalse($start, 'The _seekToStart() helper must exist');
        $end = strpos($module, '},', $start);
        $this->assertNotFalse($end, 'The _seekToStart() helper must end');
        $body = substr($module, $start, $end - $start);

        $this->assertStringContainsString(
            'this.wavesurfer.setTime(0);',
            $body,
            '_seekToStart() must move the playhead to the beginning',
        );

        $this->assertStringNotContainsString(
            '.play()',
            $body,
            '_seekToStart() must not resume a paused track -- it only moves the playhead',
        );
    }

    public function test_the_queue_can_be_reordered_by_dragging_and_dropping(): void
    {
        $module = $this->module();

        foreach ([
            'onQueueDragStart(event, queueItemId)',
            'onQueueDragOver(event, queueItemId)',
            'onQueueDrop(event, queueItemId)',
            'onQueueDragEnd()',
        ] as $method) {
            $this->assertStringContainsString(
                $method,
                $module,
                'The player must expose '.$method.' for the drag & drop re-ordering',
            );
        }

        // The drop is persisted on the SERVER: the list is rendered
        // by the server, so the new order has to be sent to it.
        $this->assertStringContainsString(
            'this.$wire.call(\'reorderQueue\', ids);',
            $module,
            'A drop must send the new order to the server',
        );

        // The dragged row is remembered while the drag is running.
        $this->assertStringContainsString(
            'queueDragId: null,',
            $module,
            'The player must keep the id of the row that is being dragged',
        );

        $this->assertStringContainsString(
            'this.queueDropPosition = offset > rect.height / 2 ? \'after\' : \'before\';',
            $module,
            'The pointer position inside the target row decides whether the item lands before or after it',
        );
    }

    public function test_the_queue_items_play_button_toggles_the_playback(): void
    {
        $module = $this->module();

        $this->assertStringContainsString(
            'onQueueItemPlay(trackId)',
            $module,
            'The queue panel must expose a play button handler',
        );

        $this->assertStringContainsString(
            'if (this.isCurrent(trackId)) {',
            $module,
            'The play button must check whether the row is the track that is playing',
        );

        $this->assertStringContainsString(
            'this.togglePlay();',
            $module,
            'The play button of the track that is playing must pause (and resume) it',
        );

        // A DIFFERENT track is played through the server: the
        // server dispatches the `track-selected` event with the
        // full payload the player needs.
        $this->assertStringContainsString(
            'this.$wire.call(\'playFromQueue\', trackId);',
            $module,
            'The play button of another track must ask the server to play it',
        );
    }

    public function test_the_queue_panel_shows_no_tracks_after_clear(): void
    {
        $view = file_get_contents(resource_path('views/livewire/player/global-player.blade.php'));

        $this->assertIsString($view, 'The global player view must be readable.');

        $this->assertStringContainsString(
            'x-show="currentTrack && ! isQueued(currentTrack.id) && queue.length > 0"',
            $view,
            'The "now playing" strip must be hidden when the queue is empty -- after "Clear" the panel must show nothing but its empty state',
        );
    }

    /**
     * The "open the track" link of a queue row must CLOSE the
     * panel before it navigates.
     *
     * The player is `@persist`ed, so a `wire:navigate` swap MOVES
     * the panel's `<dialog>` into the new page -- and an OPEN
     * native dialog that is moved drops out of the top layer
     * (it stops being modal) while Flux still thinks it is open.
     * The panel can then never be opened again.
     */
    public function test_the_queue_row_link_closes_the_panel_before_navigating(): void
    {
        $module = $this->module();

        $this->assertStringContainsString(
            'openTrackFromQueue(event) {',
            $module,
            'The player must expose the queue row link handler',
        );

        // The modal is found by its Flux name and closed on the
        // client, synchronously.
        $this->assertStringContainsString(
            "document.querySelector('dialog[data-modal=\"queue-modal\"]')",
            $module,
            'The handler must find the queue panel dialog',
        );

        $this->assertStringContainsString(
            'this._closeQueueModal();',
            $module,
            'The modal must be closed on the client before anything is swapped',
        );

        // ...and on the SERVER, before the navigation runs: a
        // persisted `showQueue: true` would leave the panel
        // un-openable on the next page.
        $this->assertStringContainsString(
            'this.$wire.set(\'showQueue\', false)',
            $module,
            'The server state must be set to false before the navigation',
        );

        // The navigation itself is the IN-APP one, so the music
        // keeps playing (the player is persisted).
        $this->assertStringContainsString(
            'window.Livewire.navigate(url);',
            $module,
            'The handler must navigate in-app',
        );

        // A modified click (new tab / new window) stays the
        // browser's business.
        $this->assertStringContainsString(
            '! event.metaKey && ! event.ctrlKey && ! event.shiftKey && ! event.altKey',
            $module,
            'A modified click must be left to the browser',
        );

        // The safety net for any OTHER navigation out of the open
        // panel: a dialog that is open but no longer modal is
        // closed after the swap.
        $this->assertStringContainsString(
            "document.addEventListener('livewire:navigated'",
            $module,
            'The player must watch for a stale, non-modal dialog after a swap',
        );

        $this->assertStringContainsString(
            'dialog.open && ! dialog.matches(\':modal\')',
            $module,
            'A dialog that survived the swap without being modal must be closed',
        );

        // The row link must NOT carry wire:navigate any more.
        $view = file_get_contents(resource_path('views/livewire/player/global-player.blade.php'));

        $this->assertIsString($view, 'The global player view must be readable.');

        $this->assertStringContainsString(
            'x-on:click="openTrackFromQueue($event)"',
            $view,
            'The row link must go through the player handler',
        );
    }
}
