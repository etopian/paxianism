<?php

declare(strict_types=1);

namespace Tests\Feature\Music;

use App\Livewire\Player\GlobalPlayer;
use App\Models\Follow;
use App\Models\Track;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\PersonaTest;
use Tests\TestCase;

/**
 * Tests for the "Follow" button on the global player.
 *
 * The button sits RIGHT of the like heart in the player bar (the
 * actions of the track that is playing belong together) and it
 * follows the UPLOADER of the track that is playing.
 *
 * Like the heart's state, the follow state is read from the
 * SERVER -- one `artistState()` round trip per track change --
 * because the `track-selected` event has many producers and a
 * producer that forgets to carry the flag would show a wrong
 * button.
 */
class GlobalPlayerArtistFollowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
    }

    public function test_the_artist_state_reports_whether_the_user_follows_the_artist(): void
    {
        $artist = User::factory()->create();
        $listener = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($artist))->create();

        $this->actingAs($listener);

        $state = Livewire::test(GlobalPlayer::class)->instance()->artistState($track->id);

        $this->assertSame($artist->id, $state['artist_id']);
        $this->assertFalse($state['following']);
        $this->assertFalse($state['is_self']);

        Follow::create([
            'follower_persona_id' => PersonaTest::personaOf($listener)->id,
            'followed_persona_id' => PersonaTest::personaOf($artist)->id,
        ]);

        $state = Livewire::test(GlobalPlayer::class)->instance()->artistState($track->id);

        $this->assertTrue($state['following']);
    }

    public function test_toggle_follows_the_artist_of_the_track(): void
    {
        $artist = User::factory()->create();
        $listener = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($artist))->create();

        $this->actingAs($listener);

        $component = Livewire::test(GlobalPlayer::class);

        $state = $component->instance()->toggleArtistFollow($track->id);

        $this->assertTrue($state['following']);
        $this->assertDatabaseHas('follows', [
            'follower_persona_id' => PersonaTest::personaOf($listener)->id,
            'followed_persona_id' => PersonaTest::personaOf($artist)->id,
        ]);
        $this->assertSame(1, (int) PersonaTest::personaOf($artist)->fresh()->followers_count);
    }

    public function test_toggle_follow_again_unfollows_the_artist(): void
    {
        $artist = User::factory()->create();
        $listener = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($artist))->create();

        $this->actingAs($listener);

        $component = Livewire::test(GlobalPlayer::class);

        $component->instance()->toggleArtistFollow($track->id);
        $state = $component->instance()->toggleArtistFollow($track->id);

        $this->assertFalse($state['following']);
        $this->assertDatabaseMissing('follows', [
            'follower_persona_id' => PersonaTest::personaOf($listener)->id,
            'followed_persona_id' => PersonaTest::personaOf($artist)->id,
        ]);
    }

    public function test_a_guest_cannot_follow_the_artist(): void
    {
        $artist = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($artist))->create();

        $component = Livewire::test(GlobalPlayer::class);

        $state = $component->instance()->toggleArtistFollow($track->id);

        $this->assertFalse($state['following']);
        $this->assertDatabaseMissing('follows', [
            'followed_persona_id' => PersonaTest::personaOf($artist)->id,
        ]);
    }

    public function test_the_state_marks_ones_own_track_as_self(): void
    {
        $artist = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($artist))->create();

        $this->actingAs($artist);

        $state = Livewire::test(GlobalPlayer::class)->instance()->artistState($track->id);

        $this->assertTrue($state['is_self']);
        $this->assertFalse($state['following']);
    }

    public function test_somebody_elses_private_track_cannot_be_followed(): void
    {
        $owner = User::factory()->create();
        $stranger = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($owner))->create(['is_public' => false]);

        $this->actingAs($stranger);

        $state = Livewire::test(GlobalPlayer::class)->instance()->artistState($track->id);

        $this->assertSame(0, $state['artist_id']);

        $state = Livewire::test(GlobalPlayer::class)->instance()->toggleArtistFollow($track->id);

        $this->assertFalse($state['following']);
        $this->assertDatabaseMissing('follows', [
            'follower_persona_id' => PersonaTest::personaOf($stranger)->id,
            'followed_persona_id' => PersonaTest::personaOf($owner)->id,
        ]);
    }

    public function test_the_player_bar_renders_the_follow_button(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        Livewire::test(GlobalPlayer::class)
            ->assertSee('global-player-follow', escape: false);
    }

    /**
     * The follow button sits RIGHT of the like heart, in the
     * action zone of the bar -- the actions of the track that is
     * playing belong together.
     */
    public function test_the_follow_button_sits_to_the_right_of_the_like_button(): void
    {
        $html = Livewire::test(GlobalPlayer::class)->html();

        $like = strpos($html, 'data-test="global-player-like"');
        $follow = strpos($html, 'data-test="global-player-follow"');
        $queue = strpos($html, 'data-test="global-player-queue-button"');

        $this->assertIsInt($like);
        $this->assertIsInt($follow);
        $this->assertIsInt($queue);

        $this->assertLessThan($follow, $like, 'the heart comes first');
        $this->assertLessThan($queue, $follow, 'the follow button sits between the heart and the queue');
    }

    /**
     * The follow button is a DESKTOP control: on a phone the bar
     * is transport controls only.
     */
    public function test_the_follow_button_is_hidden_below_the_large_breakpoint(): void
    {
        $html = Livewire::test(GlobalPlayer::class)->html();

        $this->assertMatchesRegularExpression(
            '/data-test="global-player-follow"/',
            $html,
        );

        $this->assertStringContainsString(
            'hidden lg:inline-flex',
            $html,
            'the follow button must not show on a phone',
        );
    }

    public function test_the_follow_button_asks_a_guest_to_sign_in(): void
    {
        // A guest CANNOT follow anybody -- but the button is not a
        // dead one either: it opens the "sign in to continue"
        // modal (the `data-auth-required` marker is what the
        // delegated listener in resources/js/auth-required.js
        // listens for).
        $guestHtml = Livewire::test(GlobalPlayer::class)->html();

        $this->assertStringContainsString('global-player-follow', $guestHtml);
        $this->assertFalse(
            $this->followButtonIsDisabled($guestHtml),
            'The follow button must stay clickable for a guest -- it opens the sign-in modal.',
        );
        $this->assertStringContainsString(
            'data-auth-required="follow"',
            $guestHtml,
            'The follow button must ask for an account instead of doing nothing.',
        );

        $user = User::factory()->create();
        $this->actingAs($user);

        $memberHtml = Livewire::test(GlobalPlayer::class)->html();

        $this->assertFalse(
            $this->followButtonIsDisabled($memberHtml),
            'A signed-in user can follow an artist, so the button must be enabled for them.',
        );
        $this->assertStringNotContainsString(
            'data-auth-required="follow"',
            $memberHtml,
            'A signed-in user follows for real -- no sign-in prompt.',
        );
    }

    /**
     * Whether the follow button carries the `disabled` attribute.
     */
    private function followButtonIsDisabled(string $html): bool
    {
        $matched = preg_match(
            '/<button\b[^>]*data-test="global-player-follow"[^>]*>/s',
            $html,
            $matches,
        );

        $this->assertSame(1, $matched, 'The player bar must render the follow button.');

        return (bool) preg_match('/(^|\s)disabled(\s|=|$)/', $matches[0]);
    }
}
