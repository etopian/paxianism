<?php

declare(strict_types=1);

namespace Tests\Feature\Music;

use App\Livewire\Actions\AddToQueue;
use App\Livewire\Actions\RemoveFromQueue;
use App\Livewire\Actions\ReorderQueue;
use App\Livewire\Player\GlobalPlayer;
use App\Models\PlayQueueItem;
use App\Models\Track;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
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
        $trackA = Track::factory()->for($user)->create();
        $trackB = Track::factory()->for($user)->create();
        $trackC = Track::factory()->for($user)->create();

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
        $track = Track::factory()->for($user)->create();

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
        $trackA = Track::factory()->for($user)->create();
        $trackB = Track::factory()->for($user)->create();

        (new AddToQueue)->execute($user->id, $trackA);
        (new AddToQueue)->execute($user->id, $trackB);
        (new AddToQueue)->execute($user->id, $trackA); // re-add

        $items = $user->queueItems()->get();
        $this->assertSame([$trackA->id, $trackB->id], $items->pluck('track_id')->all());
    }

    public function test_remove_from_queue_compacts_trailing_positions(): void
    {
        $user = User::factory()->create();
        $trackA = Track::factory()->for($user)->create();
        $trackB = Track::factory()->for($user)->create();
        $trackC = Track::factory()->for($user)->create();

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
        $track = Track::factory()->for($user)->create();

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
        $trackA = Track::factory()->for($user)->create();
        $trackB = Track::factory()->for($user)->create();
        $trackC = Track::factory()->for($user)->create();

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
        $trackA = Track::factory()->for($user)->create();
        $trackB = Track::factory()->for($user)->create();
        $trackC = Track::factory()->for($user)->create();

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

    public function test_reorder_at_top_is_no_op(): void
    {
        $user = User::factory()->create();
        $trackA = Track::factory()->for($user)->create();
        $trackB = Track::factory()->for($user)->create();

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
        $trackA = Track::factory()->for($user)->create();
        $trackB = Track::factory()->for($user)->create();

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
        $track = Track::factory()->for($user)->create();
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
        $trackA = Track::factory()->for($user)->create();
        $trackB = Track::factory()->for($user)->create();
        $trackC = Track::factory()->for($user)->create();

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
        $track = Track::factory()->for($user)->create();

        Livewire::actingAs($user)
            ->test(GlobalPlayer::class)
            ->call('replaceQueue', [$track->id, 99_999, 88_888]);

        $this->assertSame(1, $user->queueItems()->count());
    }

    public function test_replace_queue_deduplicates_preserving_first_occurrence(): void
    {
        $user = User::factory()->create();
        $trackA = Track::factory()->for($user)->create();
        $trackB = Track::factory()->for($user)->create();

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
        $trackA = Track::factory()->for($user)->create(['title' => 'Aaa']);
        $trackB = Track::factory()->for($user)->create(['title' => 'Bbb']);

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
        $track = Track::factory()->for($user)->create();

        Livewire::actingAs($user)
            ->test(GlobalPlayer::class)
            ->call('addToQueue', $track->id);

        $this->assertSame(1, $user->queueItems()->count());
    }

    public function test_remove_from_queue_livewire_action_syncs_state(): void
    {
        $user = User::factory()->create();
        $track = Track::factory()->for($user)->create();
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
        $trackA = Track::factory()->for($user)->create();
        $trackB = Track::factory()->for($user)->create();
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
        $trackA = Track::factory()->for($user)->create();
        $trackB = Track::factory()->for($user)->create();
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

    public function test_queued_track_deleted_by_owner_is_removed_via_cascade(): void
    {
        // The `play_queue_items` table cascades on track delete.
        // If the uploader deletes a track, it must not leave
        // a dangling queue entry that points at a missing row.
        $user = User::factory()->create();
        $other = User::factory()->create();
        $track = Track::factory()->for($other)->create();
        (new AddToQueue)->execute($user->id, $track);
        $this->assertSame(1, $user->queueItems()->count());

        $track->delete();

        $this->assertSame(0, $user->queueItems()->count());
    }

    public function test_user_deletion_cascades_to_their_queue(): void
    {
        $user = User::factory()->create();
        $track = Track::factory()->for($user)->create();
        (new AddToQueue)->execute($user->id, $track);

        $user->delete();

        $this->assertSame(0, PlayQueueItem::query()->where('user_id', $user->id)->count());
    }
}
