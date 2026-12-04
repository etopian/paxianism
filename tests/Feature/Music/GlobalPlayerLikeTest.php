<?php

declare(strict_types=1);

namespace Tests\Feature\Music;

use App\Livewire\Player\GlobalPlayer;
use App\Models\Like;
use App\Models\Track;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Tests for the heart button on the global player.
 *
 * The button lives in the player bar (right of the mode buttons,
 * left of the Queue button) and likes the track that is playing.
 *
 * The like state is read from the SERVER -- one `likeState()`
 * round trip per track change -- because the `track-selected`
 * event has many producers (the track cards, the playlist rows,
 * the community cards, the queue panel, the restored session) and
 * a producer that forgets to carry the flag would silently show a
 * wrong heart.
 */
class GlobalPlayerLikeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // File storage fakery — invariant: never let a Music test
        // touch the real `storage/app/public/` tree.
        Storage::fake('public');
    }

    public function test_the_like_state_reports_whether_the_user_likes_the_track(): void
    {
        $user = User::factory()->create();
        $track = Track::factory()->for($user)->create();

        $this->actingAs($user);

        $state = Livewire::test(GlobalPlayer::class)->instance()->likeState($track->id);

        $this->assertFalse($state['liked']);
        $this->assertSame(0, $state['count']);

        Like::create([
            'user_id' => $user->id,
            'track_id' => $track->id,
        ]);

        $state = Livewire::test(GlobalPlayer::class)->instance()->likeState($track->id);

        $this->assertTrue($state['liked']);
        $this->assertSame(1, $state['count']);
    }

    public function test_toggle_like_likes_the_track_and_updates_the_count(): void
    {
        $user = User::factory()->create();
        $track = Track::factory()->for($user)->create();

        $this->actingAs($user);

        $component = Livewire::test(GlobalPlayer::class);

        $state = $component->instance()->toggleLike($track->id);

        $this->assertTrue($state['liked']);
        $this->assertSame(1, $state['count']);
        $this->assertDatabaseHas('likes', [
            'user_id' => $user->id,
            'track_id' => $track->id,
        ]);
        $this->assertSame(1, (int) $track->fresh()->likes_count);
    }

    public function test_toggle_like_again_removes_the_like(): void
    {
        $user = User::factory()->create();
        $track = Track::factory()->for($user)->create();

        $this->actingAs($user);

        $component = Livewire::test(GlobalPlayer::class);

        $component->instance()->toggleLike($track->id);
        $state = $component->instance()->toggleLike($track->id);

        $this->assertFalse($state['liked']);
        $this->assertSame(0, $state['count']);
        $this->assertDatabaseMissing('likes', [
            'user_id' => $user->id,
            'track_id' => $track->id,
        ]);
        $this->assertSame(0, (int) $track->fresh()->likes_count);
    }

    public function test_a_guest_cannot_like_a_track(): void
    {
        $user = User::factory()->create();
        $track = Track::factory()->for($user)->create();

        $component = Livewire::test(GlobalPlayer::class);

        $state = $component->instance()->toggleLike($track->id);

        $this->assertFalse($state['liked']);
        $this->assertSame(0, $state['count']);
        $this->assertDatabaseMissing('likes', [
            'track_id' => $track->id,
        ]);
    }

    public function test_somebody_elses_private_track_cannot_be_liked(): void
    {
        $owner = User::factory()->create();
        $stranger = User::factory()->create();
        $track = Track::factory()->for($owner)->create(['is_public' => false]);

        $this->actingAs($stranger);

        $component = Livewire::test(GlobalPlayer::class);

        $state = $component->instance()->likeState($track->id);

        $this->assertFalse($state['liked']);
        $this->assertSame(0, $state['count']);

        $state = $component->instance()->toggleLike($track->id);

        $this->assertFalse($state['liked']);
        $this->assertSame(0, $state['count']);
        $this->assertDatabaseMissing('likes', [
            'user_id' => $stranger->id,
            'track_id' => $track->id,
        ]);
    }

    public function test_the_track_summary_carries_the_like_state(): void
    {
        $user = User::factory()->create();
        $track = Track::factory()->for($user)->create();

        $this->actingAs($user);

        $component = Livewire::test(GlobalPlayer::class);

        $component->instance()->toggleLike($track->id);

        $summary = $component->instance()->trackSummary($track->id);

        $this->assertNotNull($summary);
        $this->assertTrue($summary['liked']);
        $this->assertSame(1, $summary['likes_count']);
    }

    public function test_the_player_bar_renders_the_like_button(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        Livewire::test(GlobalPlayer::class)
            ->assertSee('global-player-like', escape: false)
            ->assertSee('global-player-likes-count', escape: false);
    }

    public function test_the_like_button_is_disabled_for_a_guest(): void
    {
        $guestHtml = Livewire::test(GlobalPlayer::class)->html();

        $this->assertStringContainsString('global-player-like', $guestHtml);
        $this->assertTrue(
            $this->likeButtonIsDisabled($guestHtml),
            'A guest cannot like anything, so the heart must be disabled for them.',
        );

        $user = User::factory()->create();
        $this->actingAs($user);

        $memberHtml = Livewire::test(GlobalPlayer::class)->html();

        $this->assertFalse(
            $this->likeButtonIsDisabled($memberHtml),
            'A signed-in user can like a track, so the heart must be enabled for them.',
        );
    }

    /**
     * Whether the like button carries the `disabled` attribute.
     */
    private function likeButtonIsDisabled(string $html): bool
    {
        $matched = preg_match(
            '/<button\b[^>]*data-test="global-player-like"[^>]*>/s',
            $html,
            $matches,
        );

        $this->assertSame(1, $matched, 'The player bar must render the like button.');

        // The ATTRIBUTE, not the `disabled:opacity-40` utility class.
        return (bool) preg_match('/(^|\s)disabled(\s|=|$)/', $matches[0]);
    }
}
