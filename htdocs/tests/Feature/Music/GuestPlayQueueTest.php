<?php

declare(strict_types=1);

namespace Tests\Feature\Music;

use App\Livewire\Player\GlobalPlayer;
use App\Models\PlayQueueItem;
use App\Models\Track;
use App\Models\User;
use App\Player\PlayQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\PersonaTest;
use Tests\TestCase;

/**
 * The queue of a VISITOR who is not signed in.
 *
 * A guest has no account, so their queue cannot live in the
 * `play_queue_items` table (every row is keyed by a user id). It
 * lives in the SESSION instead -- an ordered list of track ids --
 * so it survives the navigation and a refresh while they browse.
 *
 * The storage backend is picked by `App\Player\PlayQueue`: the
 * database for a signed-in user, the session for a guest.
 */
class GuestPlayQueueTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
    }

    public function test_a_guest_can_add_a_track_to_the_queue(): void
    {
        $track = Track::factory()->create();

        Livewire::test(GlobalPlayer::class)
            ->call('addToQueue', $track->id)
            ->assertSet('queue', fn (array $queue): bool => count($queue) === 1
                && $queue[0]['id'] === $track->id
                && $queue[0]['title'] === $track->title);
    }

    public function test_a_guests_queue_is_not_stored_in_the_database(): void
    {
        $track = Track::factory()->create();

        Livewire::test(GlobalPlayer::class)
            ->call('addToQueue', $track->id);

        $this->assertSame(0, PlayQueueItem::query()->count());
    }

    public function test_a_guests_queue_lives_in_the_session(): void
    {
        $track = Track::factory()->create();

        Livewire::test(GlobalPlayer::class)
            ->call('addToQueue', $track->id);

        $this->assertSame([$track->id], session(PlayQueue::SESSION_KEY));
    }

    public function test_adding_the_same_track_twice_does_not_duplicate_it(): void
    {
        $track = Track::factory()->create();

        Livewire::test(GlobalPlayer::class)
            ->call('addToQueue', $track->id)
            ->call('addToQueue', $track->id)
            ->assertCount('queue', 1);
    }

    public function test_a_guests_queue_keeps_the_order_the_tracks_were_added_in(): void
    {
        $first = Track::factory()->create();
        $second = Track::factory()->create();

        Livewire::test(GlobalPlayer::class)
            ->call('addToQueue', $first->id)
            ->call('addToQueue', $second->id)
            ->assertSet('queue', fn (array $queue): bool => $queue[0]['id'] === $first->id
                && $queue[1]['id'] === $second->id);
    }

    public function test_a_guests_queue_survives_a_page_navigation(): void
    {
        $track = Track::factory()->create();

        Livewire::test(GlobalPlayer::class)
            ->call('addToQueue', $track->id);

        // A fresh request (a navigation) still sees the queue: it
        // lives in the session.
        $component = Livewire::test(GlobalPlayer::class);

        $component->assertSet('queue', fn (array $queue): bool => count($queue) === 1
            && $queue[0]['id'] === $track->id);
    }

    public function test_a_guest_can_remove_a_track_from_the_queue(): void
    {
        $first = Track::factory()->create();
        $second = Track::factory()->create();

        Livewire::test(GlobalPlayer::class)
            ->call('addToQueue', $first->id)
            ->call('addToQueue', $second->id)
            ->call('removeFromQueue', $first->id)
            ->assertCount('queue', 1)
            ->assertSet('queue', fn (array $queue): bool => $queue[0]['id'] === $second->id);
    }

    public function test_a_guest_can_move_a_track_up_in_the_queue(): void
    {
        $first = Track::factory()->create();
        $second = Track::factory()->create();

        Livewire::test(GlobalPlayer::class)
            ->call('addToQueue', $first->id)
            ->call('addToQueue', $second->id)
            ->call('moveQueueItemUp', $second->id)
            ->assertSet('queue', fn (array $queue): bool => $queue[0]['id'] === $second->id
                && $queue[1]['id'] === $first->id);
    }

    public function test_a_guest_can_move_a_track_down_in_the_queue(): void
    {
        $first = Track::factory()->create();
        $second = Track::factory()->create();

        Livewire::test(GlobalPlayer::class)
            ->call('addToQueue', $first->id)
            ->call('addToQueue', $second->id)
            ->call('moveQueueItemDown', $first->id)
            ->assertSet('queue', fn (array $queue): bool => $queue[0]['id'] === $second->id
                && $queue[1]['id'] === $first->id);
    }

    public function test_a_guest_can_reorder_the_queue(): void
    {
        $trackA = Track::factory()->create();
        $trackB = Track::factory()->create();
        $trackC = Track::factory()->create();

        // The guest queue lives in the session: the queue item id
        // IS the track id.
        Livewire::test(GlobalPlayer::class)
            ->call('addToQueue', $trackA->id)
            ->call('addToQueue', $trackB->id)
            ->call('addToQueue', $trackC->id);

        Livewire::test(GlobalPlayer::class)
            ->call('reorderQueue', [$trackC->id, $trackA->id, $trackB->id])
            ->assertSet('queue', fn (array $queue): bool => array_column($queue, 'id') === [
                $trackC->id,
                $trackA->id,
                $trackB->id,
            ]);
    }

    public function test_moving_the_first_track_up_is_a_no_op(): void
    {
        $first = Track::factory()->create();
        $second = Track::factory()->create();

        Livewire::test(GlobalPlayer::class)
            ->call('addToQueue', $first->id)
            ->call('addToQueue', $second->id)
            ->call('moveQueueItemUp', $first->id)
            ->assertSet('queue', fn (array $queue): bool => $queue[0]['id'] === $first->id);
    }

    public function test_a_guest_can_clear_the_queue(): void
    {
        $track = Track::factory()->create();

        Livewire::test(GlobalPlayer::class)
            ->call('addToQueue', $track->id)
            ->call('clearQueue')
            ->assertCount('queue', 0);
    }

    public function test_a_guest_can_add_a_whole_playlist_to_the_queue(): void
    {
        $first = Track::factory()->create();
        $second = Track::factory()->create();

        Livewire::test(GlobalPlayer::class)
            ->call('addTracksToQueue', [$first->id, $second->id])
            ->assertSet('queue', fn (array $queue): bool => count($queue) === 2
                && $queue[0]['id'] === $first->id
                && $queue[1]['id'] === $second->id);
    }

    public function test_a_guest_cannot_queue_somebody_elses_private_track(): void
    {
        $owner = User::factory()->create();
        $private = Track::factory()->for(PersonaTest::personaOf($owner))->private()->create();

        Livewire::test(GlobalPlayer::class)
            ->call('addToQueue', $private->id)
            ->assertCount('queue', 0);

        $this->assertSame([], session(PlayQueue::SESSION_KEY, []));
    }

    public function test_a_guest_cannot_queue_a_private_track_through_the_playlist_route(): void
    {
        $owner = User::factory()->create();
        $private = Track::factory()->for(PersonaTest::personaOf($owner))->private()->create();

        Livewire::test(GlobalPlayer::class)
            ->call('addTracksToQueue', [$private->id])
            ->assertCount('queue', 0);
    }

    public function test_a_guest_can_replace_the_queue_with_a_playlists_tracks(): void
    {
        // The guest's queue lives in the SESSION -- the replace
        // answer of the playlist dialog works for them too.
        $owner = User::factory()->create();
        $first = Track::factory()->for(PersonaTest::personaOf($owner))->create();
        $second = Track::factory()->for(PersonaTest::personaOf($owner))->create();
        $third = Track::factory()->for(PersonaTest::personaOf($owner))->create();

        $component = Livewire::test(GlobalPlayer::class);

        // Something is already queued.
        $component->call('addToQueue', $third->id);

        $component->call('playTracksAsQueue', [$first->id, $second->id])
            ->assertDispatched('track-selected', id: $first->id);

        $this->assertSame(
            [$first->id, $second->id],
            session(PlayQueue::SESSION_KEY),
            'The playlist must replace the guest\'s session queue, in order.',
        );
    }

    public function test_a_guest_cannot_save_the_queue_as_a_playlist(): void
    {
        $track = Track::factory()->create();

        Livewire::test(GlobalPlayer::class)
            ->call('addToQueue', $track->id)
            ->call('openSavePlaylistForm')
            ->assertSet('showSavePlaylistForm', false);
    }

    public function test_the_owner_can_queue_their_own_private_track(): void
    {
        $owner = User::factory()->create();
        $private = Track::factory()->for(PersonaTest::personaOf($owner))->private()->create();

        Livewire::actingAs($owner)
            ->test(GlobalPlayer::class)
            ->call('addToQueue', $private->id)
            ->assertCount('queue', 1);
    }

    public function test_a_signed_in_user_cannot_queue_somebody_elses_private_track(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $private = Track::factory()->for(PersonaTest::personaOf($owner))->private()->create();

        Livewire::actingAs($other)
            ->test(GlobalPlayer::class)
            ->call('addToQueue', $private->id)
            ->assertCount('queue', 0);

        $this->assertSame(0, PlayQueueItem::query()->count());
    }

    public function test_the_queue_button_is_rendered_for_a_guest(): void
    {
        // The button is on the track card, which is rendered by the
        // stream page. A guest must be able to SEE it -- otherwise
        // the queue looks broken rather than unavailable.
        //
        // The track is promoted because the logged-out front page
        // only shows the promoted tracks.
        Track::factory()->promoted()->create();

        $html = $this->get(route('stream.index'))->getContent();

        $this->assertStringContainsString('data-test="track-card-soundcloud-add-to-queue"', $html);
        $this->assertStringContainsString('data-test="track-card-soundcloud"', $html);
    }

    public function test_the_save_as_playlist_button_is_hidden_for_a_guest(): void
    {
        $track = Track::factory()->create();

        $component = Livewire::test(GlobalPlayer::class)
            ->call('addToQueue', $track->id);

        $this->assertStringNotContainsString(
            'data-test="queue-panel-save-as-playlist"',
            $component->html(),
        );
    }

    public function test_the_save_as_playlist_button_is_shown_for_a_signed_in_user(): void
    {
        $user = User::factory()->create();
        $track = Track::factory()->create();

        $component = Livewire::actingAs($user)
            ->test(GlobalPlayer::class)
            ->call('addToQueue', $track->id);

        $this->assertStringContainsString(
            'data-test="queue-panel-save-as-playlist"',
            $component->html(),
        );
    }
}
