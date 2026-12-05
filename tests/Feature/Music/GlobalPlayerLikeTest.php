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
use Tests\Support\PersonaTest;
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
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create();

        $this->actingAs($user);

        $state = Livewire::test(GlobalPlayer::class)->instance()->likeState($track->id);

        $this->assertFalse($state['liked']);
        $this->assertSame(0, $state['count']);

        Like::create([
            'persona_id' => PersonaTest::personaOf($user)->id,
            'track_id' => $track->id,
        ]);

        $state = Livewire::test(GlobalPlayer::class)->instance()->likeState($track->id);

        $this->assertTrue($state['liked']);
        $this->assertSame(1, $state['count']);
    }

    public function test_toggle_like_likes_the_track_and_updates_the_count(): void
    {
        $user = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create();

        $this->actingAs($user);

        $component = Livewire::test(GlobalPlayer::class);

        $state = $component->instance()->toggleLike($track->id);

        $this->assertTrue($state['liked']);
        $this->assertSame(1, $state['count']);
        $this->assertDatabaseHas('likes', [
            'persona_id' => PersonaTest::personaOf($user)->id,
            'track_id' => $track->id,
        ]);
        $this->assertSame(1, (int) $track->fresh()->likes_count);
    }

    public function test_toggle_like_again_removes_the_like(): void
    {
        $user = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create();

        $this->actingAs($user);

        $component = Livewire::test(GlobalPlayer::class);

        $component->instance()->toggleLike($track->id);
        $state = $component->instance()->toggleLike($track->id);

        $this->assertFalse($state['liked']);
        $this->assertSame(0, $state['count']);
        $this->assertDatabaseMissing('likes', [
            'persona_id' => PersonaTest::personaOf($user)->id,
            'track_id' => $track->id,
        ]);
        $this->assertSame(0, (int) $track->fresh()->likes_count);
    }

    public function test_a_guest_cannot_like_a_track(): void
    {
        $user = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create();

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
        $track = Track::factory()->for(PersonaTest::personaOf($owner))->create(['is_public' => false]);

        $this->actingAs($stranger);

        $component = Livewire::test(GlobalPlayer::class);

        $state = $component->instance()->likeState($track->id);

        $this->assertFalse($state['liked']);
        $this->assertSame(0, $state['count']);

        $state = $component->instance()->toggleLike($track->id);

        $this->assertFalse($state['liked']);
        $this->assertSame(0, $state['count']);
        $this->assertDatabaseMissing('likes', [
            'persona_id' => PersonaTest::personaOf($stranger)->id,
            'track_id' => $track->id,
        ]);
    }

    public function test_the_track_summary_carries_the_like_state(): void
    {
        $user = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create();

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

    public function test_the_like_button_asks_a_guest_to_sign_in(): void
    {
        // A guest CANNOT like anything -- but the heart is not a
        // dead button either: it opens the "sign in to continue"
        // modal (the `data-auth-required` marker is what the
        // delegated listener in resources/js/auth-required.js
        // listens for).
        $guestHtml = Livewire::test(GlobalPlayer::class)->html();

        $this->assertStringContainsString('global-player-like', $guestHtml);
        $this->assertFalse(
            $this->likeButtonIsDisabled($guestHtml),
            'The heart must stay clickable for a guest -- it opens the sign-in modal.',
        );
        $this->assertStringContainsString(
            'data-auth-required="like"',
            $guestHtml,
            'The heart must ask for an account instead of doing nothing.',
        );

        $user = User::factory()->create();
        $this->actingAs($user);

        $memberHtml = Livewire::test(GlobalPlayer::class)->html();

        $this->assertFalse(
            $this->likeButtonIsDisabled($memberHtml),
            'A signed-in user can like a track, so the heart must be enabled for them.',
        );
        $this->assertStringNotContainsString(
            'data-auth-required="like"',
            $memberHtml,
            'A signed-in user likes the track for real -- no sign-in prompt.',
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
