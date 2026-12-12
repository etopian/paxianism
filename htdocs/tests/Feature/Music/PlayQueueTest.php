<?php

declare(strict_types=1);

namespace Tests\Feature\Music;

use App\Livewire\Actions\AddToQueue;
use App\Livewire\Actions\RemoveFromQueue;
use App\Livewire\Actions\ReorderQueue;
use App\Livewire\Player\GlobalPlayer;
use App\Models\Playlist;
use App\Models\PlayQueueItem;
use App\Models\Track;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\PersonaTest;
use Tests\TestCase;

/**
 * Tests for the persistent "now playing" / "up next" queue
 * that backs the global player.
 *
 * The queue is one row per (user, track) pair, ordered by
 * `position`. Mutations:
 *   - AddToQueue (append; idempotent on duplicate)
 *   - RemoveFromQueue (re-numbers trailing positions)
 *   - ReorderQueue (single-step up/down swap; bounded at ends)
 *   - GlobalPlayer::replaceQueue (atomic wipe + re-insert in caller order)
 *
 * The global player Alpine layer mirrors `$wire.queue` for
 * auto-advance; that's tested by the GlobalPlayerTest pattern
 * (state sync). The Livewire component methods are tested here
 * because they're the data layer.
 */
class PlayQueueTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // File storage fakery — invariant: never let a Music
        // test touch the real `storage/app/public/` tree. See
        // UploadAuditTest::test_no_test_uses_real_public_disk
        // for the regression guard.
        Storage::fake('public');
    }

    public function test_add_to_queue_appends_in_order(): void
    {
        $user = User::factory()->create();
        $trackA = Track::factory()->for(PersonaTest::personaOf($user))->create();
        $trackB = Track::factory()->for(PersonaTest::personaOf($user))->create();
        $trackC = Track::factory()->for(PersonaTest::personaOf($user))->create();

        (new AddToQueue)->execute($user->id, $trackA);
        (new AddToQueue)->execute($user->id, $trackB);
        (new AddToQueue)->execute($user->id, $trackC);

        $items = $user->queueItems()->get();

        $this->assertCount(3, $items);
        $this->assertSame($trackA->id, $items[0]->track_id);
        $this->assertSame($trackB->id, $items[1]->track_id);
        $this->assertSame($trackC->id, $items[2]->track_id);
        $this->assertSame(1, $items[0]->position);
        $this->assertSame(2, $items[1]->position);
        $this->assertSame(3, $items[2]->position);
    }

    public function test_add_to_queue_is_idempotent(): void
    {
        $user = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create();

        (new AddToQueue)->execute($user->id, $track);
        (new AddToQueue)->execute($user->id, $track);
        (new AddToQueue)->execute($user->id, $track);

        $this->assertSame(1, PlayQueueItem::query()
            ->where('user_id', $user->id)
            ->count());
    }

    public function test_add_to_queue_preserves_existing_order_for_re_adds(): void
    {
        // Re-adding a track that's already in the queue
        // doesn't bump it to the end — the user's existing
        // "now playing" order is preserved.
        $user = User::factory()->create();
        $trackA = Track::factory()->for(PersonaTest::personaOf($user))->create();
        $trackB = Track::factory()->for(PersonaTest::personaOf($user))->create();

        (new AddToQueue)->execute($user->id, $trackA);
        (new AddToQueue)->execute($user->id, $trackB);
        (new AddToQueue)->execute($user->id, $trackA); // re-add

        $items = $user->queueItems()->get();
        $this->assertSame([$trackA->id, $trackB->id], $items->pluck('track_id')->all());
    }

    public function test_remove_from_queue_compacts_trailing_positions(): void
    {
        $user = User::factory()->create();
        $trackA = Track::factory()->for(PersonaTest::personaOf($user))->create();
        $trackB = Track::factory()->for(PersonaTest::personaOf($user))->create();
        $trackC = Track::factory()->for(PersonaTest::personaOf($user))->create();

        (new AddToQueue)->execute($user->id, $trackA);
        (new AddToQueue)->execute($user->id, $trackB);
        (new AddToQueue)->execute($user->id, $trackC);

        $itemB = PlayQueueItem::query()
            ->where('user_id', $user->id)
            ->where('track_id', $trackB->id)
            ->first();

        (new RemoveFromQueue)->execute($user->id, (int) $itemB->id);

        $items = $user->queueItems()->get();
        $this->assertCount(2, $items);
        $this->assertSame($trackA->id, $items[0]->track_id);
        $this->assertSame(1, $items[0]->position);
        $this->assertSame($trackC->id, $items[1]->track_id);
        $this->assertSame(2, $items[1]->position, 'position of items after the removed one should compact down by 1');
    }

    public function test_remove_from_queue_silently_no_ops_for_foreign_items(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create();

        (new AddToQueue)->execute($otherUser->id, $track);
        $item = PlayQueueItem::query()
            ->where('user_id', $otherUser->id)
            ->first();

        // User $user tries to remove $otherUser's queue item.
        (new RemoveFromQueue)->execute($user->id, (int) $item->id);

        $this->assertSame(1, PlayQueueItem::query()
            ->where('user_id', $otherUser->id)
            ->count());
    }

    public function test_reorder_up_swaps_with_predecessor(): void
    {
        $user = User::factory()->create();
        $trackA = Track::factory()->for(PersonaTest::personaOf($user))->create();
        $trackB = Track::factory()->for(PersonaTest::personaOf($user))->create();
        $trackC = Track::factory()->for(PersonaTest::personaOf($user))->create();

        (new AddToQueue)->execute($user->id, $trackA);
        (new AddToQueue)->execute($user->id, $trackB);
        (new AddToQueue)->execute($user->id, $trackC);

        $itemB = PlayQueueItem::query()
            ->where('user_id', $user->id)
            ->where('track_id', $trackB->id)
            ->first();

        (new ReorderQueue)->execute($user->id, (int) $itemB->id, ReorderQueue::DIRECTION_UP);

        $items = $user->queueItems()->get();
        $this->assertSame(
            [$trackB->id, $trackA->id, $trackC->id],
            $items->pluck('track_id')->all(),
        );
    }

    public function test_reorder_down_swaps_with_successor(): void
    {
        $user = User::factory()->create();
        $trackA = Track::factory()->for(PersonaTest::personaOf($user))->create();
        $trackB = Track::factory()->for(PersonaTest::personaOf($user))->create();
        $trackC = Track::factory()->for(PersonaTest::personaOf($user))->create();

        (new AddToQueue)->execute($user->id, $trackA);
        (new AddToQueue)->execute($user->id, $trackB);
        (new AddToQueue)->execute($user->id, $trackC);

        $itemB = PlayQueueItem::query()
            ->where('user_id', $user->id)
            ->where('track_id', $trackB->id)
            ->first();

        (new ReorderQueue)->execute($user->id, (int) $itemB->id, ReorderQueue::DIRECTION_DOWN);

        $items = $user->queueItems()->get();
        $this->assertSame(
            [$trackA->id, $trackC->id, $trackB->id],
            $items->pluck('track_id')->all(),
        );
    }

    public function test_reorder_persists_a_whole_new_order(): void
    {
        $user = User::factory()->create();
        $trackA = Track::factory()->for(PersonaTest::personaOf($user))->create();
        $trackB = Track::factory()->for(PersonaTest::personaOf($user))->create();
        $trackC = Track::factory()->for(PersonaTest::personaOf($user))->create();

        (new AddToQueue)->execute($user->id, $trackA);
        (new AddToQueue)->execute($user->id, $trackB);
        (new AddToQueue)->execute($user->id, $trackC);

        $items = $user->queueItems()->get();

        // The drag-and-drop sends the whole list of queue item ids
        // in their new order.
        (new ReorderQueue)->reorder($user->id, [
            (int) $items[2]->id,
            (int) $items[0]->id,
            (int) $items[1]->id,
        ]);

        $this->assertSame(
            [$trackC->id, $trackA->id, $trackB->id],
            $user->queueItems()->get()->pluck('track_id')->all(),
        );

        // The positions stay dense (1..N) so the player's
        // currentIndex math keeps working.
        $this->assertSame(
            [1, 2, 3],
            $user->queueItems()->get()->pluck('position')->all(),
        );
    }

    public function test_reorder_ignores_the_items_of_other_users(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();

        $trackA = Track::factory()->for(PersonaTest::personaOf($user))->create();
        $trackB = Track::factory()->for(PersonaTest::personaOf($user))->create();
        $trackC = Track::factory()->for(PersonaTest::personaOf($other))->create();

        (new AddToQueue)->execute($user->id, $trackA);
        (new AddToQueue)->execute($user->id, $trackB);
        (new AddToQueue)->execute($other->id, $trackC);

        $items = $user->queueItems()->get();
        $foreign = $other->queueItems()->first();

        // The foreign queue item id is in the list, but it belongs
        // to somebody else: it must not be moved, and it must not
        // end up in the caller's queue.
        (new ReorderQueue)->reorder($user->id, [
            (int) $foreign->id,
            (int) $items[1]->id,
            (int) $items[0]->id,
        ]);

        $this->assertSame(
            [$trackB->id, $trackA->id],
            $user->queueItems()->get()->pluck('track_id')->all(),
        );

        $this->assertSame(
            [$trackC->id],
            $other->queueItems()->get()->pluck('track_id')->all(),
        );
    }

    public function test_the_reorder_queue_livewire_action_persists_the_new_order(): void
    {
        $user = User::factory()->create();
        $trackA = Track::factory()->for(PersonaTest::personaOf($user))->create();
        $trackB = Track::factory()->for(PersonaTest::personaOf($user))->create();
        $trackC = Track::factory()->for(PersonaTest::personaOf($user))->create();

        (new AddToQueue)->execute($user->id, $trackA);
        (new AddToQueue)->execute($user->id, $trackB);
        (new AddToQueue)->execute($user->id, $trackC);

        $items = $user->queueItems()->get();

        Livewire::actingAs($user)
            ->test(GlobalPlayer::class)
            ->call('reorderQueue', [
                (int) $items[1]->id,
                (int) $items[2]->id,
                (int) $items[0]->id,
            ])
            ->assertSet('queue', fn (array $queue): bool => array_column($queue, 'id') === [
                $trackB->id,
                $trackC->id,
                $trackA->id,
            ]);

        $this->assertSame(
            [$trackB->id, $trackC->id, $trackA->id],
            $user->queueItems()->get()->pluck('track_id')->all(),
        );
    }

    public function test_the_reorder_queue_livewire_action_ignores_garbage(): void
    {
        $user = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create();

        (new AddToQueue)->execute($user->id, $track);

        Livewire::actingAs($user)
            ->test(GlobalPlayer::class)
            ->call('reorderQueue', ['not-an-id', null, []])
            ->assertSet('queue', fn (array $queue): bool => count($queue) === 1);

        $this->assertSame(
            [$track->id],
            $user->queueItems()->get()->pluck('track_id')->all(),
        );
    }

    public function test_reorder_at_top_is_no_op(): void
    {
        $user = User::factory()->create();
        $trackA = Track::factory()->for(PersonaTest::personaOf($user))->create();
        $trackB = Track::factory()->for(PersonaTest::personaOf($user))->create();

        (new AddToQueue)->execute($user->id, $trackA);
        (new AddToQueue)->execute($user->id, $trackB);

        $itemA = PlayQueueItem::query()
            ->where('user_id', $user->id)
            ->where('track_id', $trackA->id)
            ->first();

        (new ReorderQueue)->execute($user->id, (int) $itemA->id, ReorderQueue::DIRECTION_UP);

        $items = $user->queueItems()->get();
        $this->assertSame([$trackA->id, $trackB->id], $items->pluck('track_id')->all());
    }

    public function test_reorder_at_bottom_is_no_op(): void
    {
        $user = User::factory()->create();
        $trackA = Track::factory()->for(PersonaTest::personaOf($user))->create();
        $trackB = Track::factory()->for(PersonaTest::personaOf($user))->create();

        (new AddToQueue)->execute($user->id, $trackA);
        (new AddToQueue)->execute($user->id, $trackB);

        $itemB = PlayQueueItem::query()
            ->where('user_id', $user->id)
            ->where('track_id', $trackB->id)
            ->first();

        (new ReorderQueue)->execute($user->id, (int) $itemB->id, ReorderQueue::DIRECTION_DOWN);

        $items = $user->queueItems()->get();
        $this->assertSame([$trackA->id, $trackB->id], $items->pluck('track_id')->all());
    }

    public function test_reorder_with_unknown_direction_is_no_op(): void
    {
        $user = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create();
        (new AddToQueue)->execute($user->id, $track);

        $item = PlayQueueItem::query()
            ->where('user_id', $user->id)
            ->first();

        (new ReorderQueue)->execute($user->id, (int) $item->id, 'sideways');

        $this->assertSame(1, $item->fresh()->position);
    }

    public function test_replace_queue_wipes_and_re_inserts_in_caller_order(): void
    {
        $user = User::factory()->create();
        $trackA = Track::factory()->for(PersonaTest::personaOf($user))->create();
        $trackB = Track::factory()->for(PersonaTest::personaOf($user))->create();
        $trackC = Track::factory()->for(PersonaTest::personaOf($user))->create();

        // Pre-existing queue we'll wipe.
        (new AddToQueue)->execute($user->id, $trackA);
        (new AddToQueue)->execute($user->id, $trackB);

        Livewire::actingAs($user)
            ->test(GlobalPlayer::class)
            ->call('replaceQueue', [$trackC->id, $trackA->id]);

        $items = $user->queueItems()->get();
        $this->assertCount(2, $items);
        $this->assertSame([$trackC->id, $trackA->id], $items->pluck('track_id')->all());
        $this->assertSame([1, 2], $items->pluck('position')->all());
    }

    public function test_replace_queue_drops_unknown_track_ids(): void
    {
        $user = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create();

        Livewire::actingAs($user)
            ->test(GlobalPlayer::class)
            ->call('replaceQueue', [$track->id, 99_999, 88_888]);

        $this->assertSame(1, $user->queueItems()->count());
    }

    public function test_replace_queue_deduplicates_preserving_first_occurrence(): void
    {
        $user = User::factory()->create();
        $trackA = Track::factory()->for(PersonaTest::personaOf($user))->create();
        $trackB = Track::factory()->for(PersonaTest::personaOf($user))->create();

        Livewire::actingAs($user)
            ->test(GlobalPlayer::class)
            ->call('replaceQueue', [$trackA->id, $trackB->id, $trackA->id]);

        $items = $user->queueItems()->get();
        $this->assertCount(2, $items);
        $this->assertSame([$trackA->id, $trackB->id], $items->pluck('track_id')->all());
    }

    public function test_global_player_queue_property_is_loaded_from_db_on_mount(): void
    {
        $user = User::factory()->create();
        $trackA = Track::factory()->for(PersonaTest::personaOf($user))->create(['title' => 'Aaa']);
        $trackB = Track::factory()->for(PersonaTest::personaOf($user))->create(['title' => 'Bbb']);

        (new AddToQueue)->execute($user->id, $trackA);
        (new AddToQueue)->execute($user->id, $trackB);

        $component = Livewire::actingAs($user)
            ->test(GlobalPlayer::class);

        $this->assertCount(2, $component->get('queue'));
        $this->assertSame('Aaa', $component->get('queue')[0]['title']);
        $this->assertSame('Bbb', $component->get('queue')[1]['title']);
    }

    public function test_global_player_queue_is_empty_for_guests(): void
    {
        $component = Livewire::test(GlobalPlayer::class);
        $this->assertSame([], $component->get('queue'));
    }

    public function test_add_to_queue_livewire_action_syncs_state(): void
    {
        $user = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create();

        Livewire::actingAs($user)
            ->test(GlobalPlayer::class)
            ->call('addToQueue', $track->id);

        $this->assertSame(1, $user->queueItems()->count());
    }

    public function test_remove_from_queue_livewire_action_syncs_state(): void
    {
        $user = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create();
        (new AddToQueue)->execute($user->id, $track);
        $item = PlayQueueItem::query()->where('user_id', $user->id)->first();

        Livewire::actingAs($user)
            ->test(GlobalPlayer::class)
            ->call('removeFromQueue', $item->id);

        $this->assertSame(0, $user->queueItems()->count());
    }

    public function test_move_queue_item_up_livewire_action(): void
    {
        $user = User::factory()->create();
        $trackA = Track::factory()->for(PersonaTest::personaOf($user))->create();
        $trackB = Track::factory()->for(PersonaTest::personaOf($user))->create();
        (new AddToQueue)->execute($user->id, $trackA);
        (new AddToQueue)->execute($user->id, $trackB);
        $itemB = PlayQueueItem::query()->where('track_id', $trackB->id)->first();

        Livewire::actingAs($user)
            ->test(GlobalPlayer::class)
            ->call('moveQueueItemUp', $itemB->id);

        $items = $user->queueItems()->get();
        $this->assertSame($trackB->id, $items[0]->track_id);
        $this->assertSame($trackA->id, $items[1]->track_id);
    }

    public function test_clear_queue_livewire_action(): void
    {
        $user = User::factory()->create();
        $trackA = Track::factory()->for(PersonaTest::personaOf($user))->create();
        $trackB = Track::factory()->for(PersonaTest::personaOf($user))->create();
        (new AddToQueue)->execute($user->id, $trackA);
        (new AddToQueue)->execute($user->id, $trackB);

        Livewire::actingAs($user)
            ->test(GlobalPlayer::class)
            ->call('clearQueue');

        $this->assertSame(0, $user->queueItems()->count());
    }

    public function test_open_and_close_queue_modal(): void
    {
        $user = User::factory()->create();

        $component = Livewire::actingAs($user)
            ->test(GlobalPlayer::class)
            ->assertSet('showQueue', false)
            ->call('openQueue')
            ->assertSet('showQueue', true);

        // Closing is handled by the modal itself (clicking the
        // backdrop or close button fires wire:model=false on
        // the parent); we don't have a close method but the
        // Livewire binding handles it.
        $component->set('showQueue', false);
    }

    public function test_the_queue_panel_marks_the_currently_playing_track(): void
    {
        // "Which track is playing" is client-side state (the
        // player is an Alpine instance), so the panel marks the
        // current row with Alpine bindings instead of a
        // server-rendered attribute. These bindings are what
        // make the row highlighted, labelled and animated.
        $user = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create(['title' => 'Midnight Drive']);

        $html = Livewire::actingAs($user)
            ->test(GlobalPlayer::class)
            ->call('addToQueue', $track->id)
            ->html();

        $this->assertStringContainsString(
            'data-test="queue-panel-item-now-playing"',
            $html,
            'The queue rows must carry the "Now playing" label.',
        );

        $this->assertStringContainsString(
            'isCurrent('.$track->id.')',
            $html,
            'The queue rows must bind their highlight to the currently playing track.',
        );

        $this->assertStringContainsString(
            'x-bind:aria-current="isCurrent('.$track->id.') ? \'true\' : null"',
            $html,
            'The current row must be marked with aria-current for screen readers.',
        );

        $this->assertStringContainsString(
            'equalizer-bar',
            $html,
            'The current row must get the equalizer animation.',
        );
    }

    public function test_the_queue_panel_has_a_separate_strip_for_a_track_that_is_not_queued(): void
    {
        // When the track that is playing is NOT in the queue
        // (the queue was cleared while the track kept playing),
        // no row could be highlighted -- so the panel says what
        // is playing in a strip of its own.
        $user = User::factory()->create();

        $html = Livewire::actingAs($user)
            ->test(GlobalPlayer::class)
            ->html();

        $this->assertStringContainsString('data-test="queue-panel-now-playing"', $html);
        $this->assertStringContainsString(
            'x-show="currentTrack && ! isQueued(currentTrack.id) && queue.length > 0"',
            $html,
            'The strip must only show when the playing track is not part of the queue AND the queue is not empty (an emptied queue is what the "Clear" button means -- the panel then shows nothing but its empty state).',
        );
    }

    public function test_the_queue_panel_shows_the_duration_of_the_queue(): void
    {
        $user = User::factory()->create();
        $first = Track::factory()->for(PersonaTest::personaOf($user))->create(['duration_ms' => 225_000]);
        $second = Track::factory()->for(PersonaTest::personaOf($user))->create(['duration_ms' => 195_000]);

        $component = Livewire::actingAs($user)->test(GlobalPlayer::class);
        $component->call('addToQueue', $first->id);
        $component->call('addToQueue', $second->id);

        $html = $component->html();

        $this->assertStringContainsString('data-test="queue-panel-duration"', $html);
        $this->assertStringContainsString('7 minutes', $html, '225 s + 195 s is 7 minutes.');
    }

    public function test_the_queue_panel_puts_the_play_button_on_the_cover(): void
    {
        $user = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create();

        (new AddToQueue)->execute($user->id, $track);

        $html = Livewire::actingAs($user)
            ->test(GlobalPlayer::class)
            ->html();

        // The play button is a sibling of the title (it sits ON the
        // cover), so pressing the row's text does not play anything.
        $this->assertStringContainsString('data-test="queue-panel-item-play"', $html);
        $this->assertStringContainsString('x-on:click="onQueueItemPlay(', $html);

        // The title is plain text -- it is NOT inside a button.
        $this->assertStringNotContainsString(
            'wire:click="playFromQueue(',
            $html,
            'The queue row must not play the track when the row itself is pressed',
        );
    }

    public function test_the_queue_panel_shows_the_duration_of_every_row(): void
    {
        $user = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create(['duration_ms' => 225_000]);

        $html = Livewire::actingAs($user)
            ->test(GlobalPlayer::class)
            ->call('addToQueue', $track->id)
            ->html();

        $this->assertStringContainsString('data-test="queue-panel-item-duration"', $html);
        $this->assertStringContainsString('3:45', $html, '225 000 ms is 3 minutes 45 seconds.');
    }

    public function test_the_queue_panel_offers_a_clear_button_only_when_there_is_something_to_clear(): void
    {
        $user = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create();

        $empty = Livewire::actingAs($user)->test(GlobalPlayer::class)->html();
        $this->assertStringNotContainsString('data-test="queue-panel-clear"', $empty);

        $filled = Livewire::actingAs($user)
            ->test(GlobalPlayer::class)
            ->call('addToQueue', $track->id)
            ->html();
        $this->assertStringContainsString('data-test="queue-panel-clear"', $filled);
    }

    public function test_duration_labels_are_formatted_for_humans(): void
    {
        $component = new GlobalPlayer;

        $this->assertSame('--:--', $component->durationLabel(0));
        $this->assertSame('3:45', $component->durationLabel(225_000));
        $this->assertSame('1:01:01', $component->durationLabel(3_661_000));
        $this->assertSame('--:--', $component->durationLabel(null));
    }

    public function test_playing_a_track_keeps_the_other_queued_tracks(): void
    {
        // Playing a track must not empty the queue. The played
        // track becomes the FIRST item ("now playing") and the
        // tracks that were queued stay in the queue, in order,
        // behind it.
        $user = User::factory()->create();
        $first = Track::factory()->for(PersonaTest::personaOf($user))->create(['title' => 'First']);
        $second = Track::factory()->for(PersonaTest::personaOf($user))->create(['title' => 'Second']);
        $other = Track::factory()->for(PersonaTest::personaOf($user))->create(['title' => 'Other']);

        $component = Livewire::actingAs($user)->test(GlobalPlayer::class);
        $component->call('addToQueue', $first->id);
        $component->call('addToQueue', $second->id);

        $component->call('playTrackInQueue', $other->id);

        $this->assertSame(
            [$other->id, $first->id, $second->id],
            $user->queueItems()->pluck('track_id')->map(fn ($id): int => (int) $id)->all(),
            'The played track goes first; the queued tracks stay, in order, behind it.',
        );

        // Playing a track that is ALREADY queued must not
        // duplicate it.
        $component->call('playTrackInQueue', $first->id);

        $this->assertSame(
            [$first->id, $other->id, $second->id],
            $user->queueItems()->pluck('track_id')->map(fn ($id): int => (int) $id)->all(),
        );
    }

    public function test_playing_a_track_from_the_queue_keeps_the_queue(): void
    {
        // Picking a track out of the queue panel means "play
        // this one" -- it must NOT throw the rest of the queue
        // away. The Livewire side signals that with the
        // `keepQueue` flag on the `track-selected` event (the
        // Alpine player then skips `replaceQueue`).
        $user = User::factory()->create();
        $first = Track::factory()->for(PersonaTest::personaOf($user))->create(['title' => 'First']);
        $second = Track::factory()->for(PersonaTest::personaOf($user))->create(['title' => 'Second']);

        $component = Livewire::actingAs($user)->test(GlobalPlayer::class);
        $component->call('addToQueue', $first->id);
        $component->call('addToQueue', $second->id);

        $component->call('playFromQueue', $second->id)
            ->assertDispatched('track-selected', id: $second->id, keepQueue: true);

        // The full track payload travels with the event, so the
        // player bar shows the title / artist / artwork of the
        // track that was picked (dispatching only the id left
        // the bar blank).
        $component->assertDispatched('track-selected', slug: $second->slug, title: 'Second');

        // And the queue itself is untouched.
        $this->assertSame(2, $user->queueItems()->count());
    }

    public function test_playing_a_track_from_the_queue_keeps_the_panel_open(): void
    {
        // Picking a track out of the queue must not close the
        // panel: the user usually wants to keep rearranging the
        // queue or pick another track. The panel closes when the
        // user closes it (the X, the backdrop or Escape).
        $user = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create();

        Livewire::actingAs($user)
            ->test(GlobalPlayer::class)
            ->call('addToQueue', $track->id)
            ->call('openQueue')
            ->assertSet('showQueue', true)
            ->call('playFromQueue', $track->id)
            ->assertSet('showQueue', true);
    }

    public function test_adding_a_playlist_to_the_queue_keeps_the_existing_queue(): void
    {
        // The playlist page's "Add to play queue" button appends every
        // track of the playlist to the END of the queue, in the
        // playlist's order. What the user is listening to (and
        // what is already queued) is never thrown away.
        $user = User::factory()->create();
        $playing = Track::factory()->for(PersonaTest::personaOf($user))->create(['title' => 'Playing']);
        $first = Track::factory()->for(PersonaTest::personaOf($user))->create(['title' => 'First']);
        $second = Track::factory()->for(PersonaTest::personaOf($user))->create(['title' => 'Second']);

        $component = Livewire::actingAs($user)->test(GlobalPlayer::class);
        $component->call('addToQueue', $playing->id);

        $component->call('addTracksToQueue', [$first->id, $second->id]);

        $this->assertSame(
            [$playing->id, $first->id, $second->id],
            $user->queueItems()->pluck('track_id')->map(fn ($id): int => (int) $id)->all(),
            'The playlist tracks are appended in order; the existing queue is kept.',
        );

        // Clicking the button twice must not duplicate anything.
        $component->call('addTracksToQueue', [$first->id, $second->id]);

        $this->assertSame(
            [$playing->id, $first->id, $second->id],
            $user->queueItems()->pluck('track_id')->map(fn ($id): int => (int) $id)->all(),
        );
    }

    public function test_the_queue_can_be_replaced_with_a_playlists_tracks_and_starts_playing(): void
    {
        // The "replace" answer of the "Add to play queue" dialog:
        // the playlist's tracks BECOME the queue (in the
        // playlist's order) and the FIRST track starts playing.
        $user = User::factory()->create();
        $playing = Track::factory()->for(PersonaTest::personaOf($user))->create(['title' => 'Playing']);
        $first = Track::factory()->for(PersonaTest::personaOf($user))->create(['title' => 'First']);
        $second = Track::factory()->for(PersonaTest::personaOf($user))->create(['title' => 'Second']);

        $component = Livewire::actingAs($user)->test(GlobalPlayer::class);
        $component->call('addToQueue', $playing->id);

        $component->call('playTracksAsQueue', [$first->id, $second->id])
            ->assertDispatched('track-selected', id: $first->id)
            ->assertDispatched('track-selected', keepQueue: true);

        // The old queue is GONE: the playlist's tracks are the
        // whole queue, in the playlist's order.
        $this->assertSame(
            [$first->id, $second->id],
            $user->queueItems()->pluck('track_id')->map(fn ($id): int => (int) $id)->all(),
            'The playlist must REPLACE the queue, in the playlist\'s order.',
        );

        // The event carries the full payload, so the bar shows
        // the track that started playing.
        $component->assertDispatched('track-selected', slug: $first->slug, title: 'First');
    }

    public function test_replacing_the_queue_drops_tracks_the_viewer_cannot_see(): void
    {
        // A stranger's PRIVATE track must never slip into the
        // queue through the replace call -- the same rule as
        // every other queue path.
        $user = User::factory()->create();
        $stranger = User::factory()->create();
        $private = Track::factory()->for(PersonaTest::personaOf($stranger))->private()->create();
        $public = Track::factory()->for(PersonaTest::personaOf($user))->create();

        Livewire::actingAs($user)
            ->test(GlobalPlayer::class)
            ->call('playTracksAsQueue', [$private->id, $public->id]);

        $this->assertSame(
            [$public->id],
            $user->queueItems()->pluck('track_id')->map(fn ($id): int => (int) $id)->all(),
            'The private track must be dropped, the public one kept.',
        );
    }

    public function test_replacing_the_queue_with_only_invisible_tracks_is_a_no_op(): void
    {
        // A playlist the user cannot hear must not THROWN AWAY
        // the queue they are listening to.
        $user = User::factory()->create();
        $stranger = User::factory()->create();
        $private = Track::factory()->for(PersonaTest::personaOf($stranger))->private()->create();
        $kept = Track::factory()->for(PersonaTest::personaOf($user))->create();

        $component = Livewire::actingAs($user)->test(GlobalPlayer::class);
        $component->call('addToQueue', $kept->id);

        $component->call('playTracksAsQueue', [$private->id])
            ->assertNotDispatched('track-selected');

        $this->assertSame(
            [$kept->id],
            $user->queueItems()->pluck('track_id')->map(fn ($id): int => (int) $id)->all(),
            'The queue must survive a replace that has nothing to put in its place.',
        );
    }

    public function test_the_in_app_layout_mounts_exactly_one_global_player(): void
    {
        // The in-app layout used to mount the player TWICE
        // (once in `layouts/app.blade.php` inside the
        // <flux:main> slot and once in `layouts/app/header.blade.php`),
        // which rendered two player bars and TWO "Up next"
        // panels stacked on top of each other on every in-app
        // page.
        $user = User::factory()->create();

        $html = $this->actingAs($user)
            ->get(route('profile.edit'))
            ->assertOk()
            ->getContent();

        $this->assertSame(
            1,
            substr_count($html, 'data-test="global-player-root"'),
            'Exactly one global player must be mounted per page.',
        );

        $this->assertSame(
            1,
            substr_count($html, 'data-test="queue-panel"'),
            'Exactly one queue panel must exist per page.',
        );
    }

    public function test_queued_track_deleted_by_owner_is_removed_via_cascade(): void
    {
        // The `play_queue_items` table cascades on track delete.
        // If the uploader deletes a track, it must not leave
        // a dangling queue entry that points at a missing row.
        $user = User::factory()->create();
        $other = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($other))->create();
        (new AddToQueue)->execute($user->id, $track);
        $this->assertSame(1, $user->queueItems()->count());

        $track->delete();

        $this->assertSame(0, $user->queueItems()->count());
    }

    public function test_user_deletion_cascades_to_their_queue(): void
    {
        $user = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create();
        (new AddToQueue)->execute($user->id, $track);

        $user->delete();

        $this->assertSame(0, PlayQueueItem::query()->where('user_id', $user->id)->count());
    }

    public function test_the_queue_can_be_saved_as_a_playlist(): void
    {
        $user = User::factory()->create();
        $first = Track::factory()->for(PersonaTest::personaOf($user))->create(['title' => 'First']);
        $second = Track::factory()->for(PersonaTest::personaOf($user))->create(['title' => 'Second']);

        (new AddToQueue)->execute($user->id, $first);
        (new AddToQueue)->execute($user->id, $second);

        Livewire::actingAs($user)
            ->test(GlobalPlayer::class)
            ->call('openSavePlaylistForm')
            ->assertSet('showSavePlaylistForm', true)
            ->set('playlistTitle', 'My queue')
            ->call('saveQueueAsPlaylist')
            ->assertSet('showSavePlaylistForm', false);

        $playlist = Playlist::query()->where('title', 'My queue')->firstOrFail();

        $this->assertSame(PersonaTest::personaOf($user)->id, $playlist->persona_id);
        $this->assertSame(2, $playlist->tracks_count);

        // The tracks are in the queue's order.
        $this->assertSame(
            ['First', 'Second'],
            $playlist->tracks()->pluck('tracks.title')->all(),
        );
    }

    public function test_saving_the_queue_does_not_empty_the_queue(): void
    {
        $user = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create();

        (new AddToQueue)->execute($user->id, $track);

        Livewire::actingAs($user)
            ->test(GlobalPlayer::class)
            ->call('saveQueueAsPlaylist');

        $this->assertSame(1, $user->queueItems()->count());
    }

    public function test_a_playlist_saved_from_the_queue_is_private_by_default(): void
    {
        $user = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create();

        (new AddToQueue)->execute($user->id, $track);

        Livewire::actingAs($user)
            ->test(GlobalPlayer::class)
            ->call('saveQueueAsPlaylist');

        $this->assertFalse(Playlist::query()->firstOrFail()->is_public);
    }

    public function test_a_playlist_saved_from_the_queue_can_be_public(): void
    {
        $user = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create(['is_public' => true]);

        (new AddToQueue)->execute($user->id, $track);

        Livewire::actingAs($user)
            ->test(GlobalPlayer::class)
            ->call('openSavePlaylistForm')
            ->set('playlistIsPublic', true)
            ->call('saveQueueAsPlaylist');

        $this->assertTrue(Playlist::query()->firstOrFail()->is_public);
    }

    public function test_a_queue_with_a_private_track_cannot_be_saved_as_a_public_playlist(): void
    {
        $user = User::factory()->create();
        $private = Track::factory()->for(PersonaTest::personaOf($user))->create(['is_public' => false]);
        $public = Track::factory()->for(PersonaTest::personaOf($user))->create(['is_public' => true]);

        (new AddToQueue)->execute($user->id, $private);
        (new AddToQueue)->execute($user->id, $public);

        Livewire::actingAs($user)
            ->test(GlobalPlayer::class)
            ->call('openSavePlaylistForm')
            ->assertSet('playlistIsPublic', false)
            ->set('playlistIsPublic', true)
            ->call('saveQueueAsPlaylist');

        // The playlist stays private -- the playlist page renders
        // the track cards of every track it holds, so a public
        // playlist would leak the private track.
        $playlist = Playlist::query()->firstOrFail();

        $this->assertFalse($playlist->is_public);
        $this->assertSame(2, $playlist->tracks_count);
    }

    public function test_guests_cannot_save_the_queue_as_a_playlist(): void
    {
        Livewire::test(GlobalPlayer::class)
            ->call('openSavePlaylistForm')
            ->assertSet('showSavePlaylistForm', false)
            ->call('saveQueueAsPlaylist');

        $this->assertSame(0, Playlist::query()->count());
    }

    public function test_saving_an_empty_queue_does_nothing(): void
    {
        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(GlobalPlayer::class)
            ->call('openSavePlaylistForm')
            ->assertSet('showSavePlaylistForm', false)
            ->call('saveQueueAsPlaylist');

        $this->assertSame(0, Playlist::query()->count());
    }

    public function test_the_queue_panel_has_a_save_as_playlist_button(): void
    {
        $user = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create();

        (new AddToQueue)->execute($user->id, $track);

        $html = Livewire::actingAs($user)
            ->test(GlobalPlayer::class)
            ->call('openQueue')
            ->html();

        $this->assertStringContainsString('data-test="queue-panel-save-as-playlist"', $html);
    }

    public function test_the_save_as_playlist_form_is_hidden_for_an_empty_queue(): void
    {
        $user = User::factory()->create();

        $html = Livewire::actingAs($user)
            ->test(GlobalPlayer::class)
            ->call('openQueue')
            ->html();

        $this->assertStringNotContainsString('data-test="queue-panel-save-as-playlist"', $html);
    }

    /**
     * The queue row's actions are ALWAYS visible.
     *
     * They used to fade in on hover, so they were invisible until
     * the pointer happened to be on the row -- and never visible
     * at all on a touch screen. The same reasoning as the progress
     * bar's handle: a control the user cannot see is a control
     * they do not know about.
     */
    public function test_the_queue_row_actions_are_always_visible(): void
    {
        $user = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create();

        (new AddToQueue)->execute($user->id, $track);

        $html = Livewire::actingAs($user)
            ->test(GlobalPlayer::class)
            ->call('openQueue')
            ->html();

        // The first control inside the actions container is the
        // "open the track" link (it sits left of the move-up
        // chevron), so the container is anchored on it.
        $this->assertSame(
            1,
            preg_match(
                '/<div class="([^"]*)">\s*<a[^>]*data-test="queue-panel-item-link"/',
                $html,
                $matches,
            ),
            'the row actions must be found',
        );

        $this->assertStringNotContainsString(
            'opacity-0',
            $matches[1],
            'the actions must not be hidden until the row is hovered',
        );
        $this->assertStringNotContainsString(
            'group-hover:opacity-100',
            $matches[1],
            'the actions must not fade in on hover',
        );
    }

    /**
     * Each of the three row actions is a CIRCLE.
     */
    public function test_the_queue_row_actions_are_circles(): void
    {
        $user = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create();

        (new AddToQueue)->execute($user->id, $track);

        $html = Livewire::actingAs($user)
            ->test(GlobalPlayer::class)
            ->call('openQueue')
            ->html();

        foreach (['up', 'down', 'remove'] as $action) {
            $this->assertSame(
                1,
                preg_match(
                    '/<button[^>]*class="([^"]*)"[^>]*data-test="queue-panel-item-'.$action.'"/',
                    $html,
                    $matches,
                ),
                'the '.$action.' button must be found',
            );

            $this->assertStringContainsString(
                'rounded-full',
                $matches[1],
                'the '.$action.' button must be a circle',
            );
        }

        // The link that opens the track's page is a circle too.
        $this->assertSame(
            1,
            preg_match(
                '/<a[^>]*class="([^"]*)"[^>]*data-test="queue-panel-item-link"/',
                $html,
                $matches,
            ),
            'the link must be found',
        );

        $this->assertStringContainsString(
            'rounded-full',
            $matches[1],
            'the link must be a circle',
        );
    }

    /**
     * The row carries a LINK that opens the track's own page.
     *
     * It sits LEFT of the move-up chevron, it is an icon-only
     * control (so it carries a tooltip) and its href is built by
     * the SERVER from the LIVE track -- a renamed track or persona
     * must never hand out a stale address. `wire:navigate` keeps
     * the music playing: the global player is persisted.
     */
    public function test_the_queue_row_links_to_the_track_page(): void
    {
        $user = User::factory()->create();
        $persona = PersonaTest::personaOf($user);
        $track = Track::factory()->for($persona)->create();

        (new AddToQueue)->execute($user->id, $track);

        $html = Livewire::actingAs($user)
            ->test(GlobalPlayer::class)
            ->call('openQueue')
            ->html();

        $expected = route('tracks.show', ['persona' => $persona->slug, 'track' => $track->slug]);

        $this->assertSame(
            1,
            preg_match(
                '/<a[^>]*href="([^"]*)"[^>]*data-test="queue-panel-item-link"/',
                $html,
                $matches,
            ),
            'the row link must be found',
        );

        $this->assertSame($expected, html_entity_decode($matches[1]));

        // An icon-only control carries a tooltip.
        $this->assertStringContainsString('title="Open track"', $html);

        // It sits LEFT of the move-up chevron.
        $this->assertLessThan(
            strpos($html, 'data-test="queue-panel-item-up"'),
            strpos($html, 'data-test="queue-panel-item-link"'),
            'the link must come before the move-up button',
        );

        // The click goes through the player's own handler (NOT a
        // plain wire:navigate): the open modal has to be closed
        // before the swap, or the persisted `<dialog>` would stop
        // being modal and the panel could never be opened again.
        $this->assertSame(
            1,
            preg_match(
                '/<a([^>]*)data-test="queue-panel-item-link"/',
                $html,
                $anchor,
            ),
            'the row link must be found',
        );

        $this->assertStringContainsString('x-on:click="openTrackFromQueue($event)"', $anchor[1]);
        $this->assertStringNotContainsString('wire:navigate', $anchor[1]);
    }
}
