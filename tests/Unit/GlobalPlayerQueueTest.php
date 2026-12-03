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
            'const stored = startFromZero ? 0 : this._loadPosition();',
            $module,
            "The wavesurfer's 'ready' handler must skip the saved resume position for a queue advance",
        );

        $this->assertStringContainsString(
            'if (startFromZero) {',
            $module,
            "The wavesurfer's 'ready' handler must handle the queue-advance case",
        );

        $this->assertStringContainsString(
            'this._clearPosition();',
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
}
