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
use Tests\TestCase;

/**
 * Tests for the "Follow" button on the global player.
 *
 * The button sits next to the artist name in the player bar and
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
        $track = Track::factory()->for($artist)->create();

        $this->actingAs($listener);

        $state = Livewire::test(GlobalPlayer::class)->instance()->artistState($track->id);

        $this->assertSame($artist->id, $state['artist_id']);
        $this->assertFalse($state['following']);
        $this->assertFalse($state['is_self']);

        Follow::create([
            'follower_id' => $listener->id,
            'followed_id' => $artist->id,
        ]);

        $state = Livewire::test(GlobalPlayer::class)->instance()->artistState($track->id);

        $this->assertTrue($state['following']);
    }

    public function test_toggle_follows_the_artist_of_the_track(): void
    {
        $artist = User::factory()->create();
        $listener = User::factory()->create();
        $track = Track::factory()->for($artist)->create();

        $this->actingAs($listener);

        $component = Livewire::test(GlobalPlayer::class);

        $state = $component->instance()->toggleArtistFollow($track->id);

        $this->assertTrue($state['following']);
        $this->assertDatabaseHas('follows', [
            'follower_id' => $listener->id,
            'followed_id' => $artist->id,
        ]);
        $this->assertSame(1, (int) $artist->fresh()->followers_count);
    }

    public function test_toggle_follow_again_unfollows_the_artist(): void
    {
        $artist = User::factory()->create();
        $listener = User::factory()->create();
        $track = Track::factory()->for($artist)->create();

        $this->actingAs($listener);

        $component = Livewire::test(GlobalPlayer::class);

        $component->instance()->toggleArtistFollow($track->id);
        $state = $component->instance()->toggleArtistFollow($track->id);

        $this->assertFalse($state['following']);
        $this->assertDatabaseMissing('follows', [
            'follower_id' => $listener->id,
            'followed_id' => $artist->id,
        ]);
    }

    public function test_a_guest_cannot_follow_the_artist(): void
    {
        $artist = User::factory()->create();
        $track = Track::factory()->for($artist)->create();

        $component = Livewire::test(GlobalPlayer::class);

        $state = $component->instance()->toggleArtistFollow($track->id);

        $this->assertFalse($state['following']);
        $this->assertDatabaseMissing('follows', [
            'followed_id' => $artist->id,
        ]);
    }

    public function test_the_state_marks_ones_own_track_as_self(): void
    {
        $artist = User::factory()->create();
        $track = Track::factory()->for($artist)->create();

        $this->actingAs($artist);

        $state = Livewire::test(GlobalPlayer::class)->instance()->artistState($track->id);

        $this->assertTrue($state['is_self']);
        $this->assertFalse($state['following']);
    }

    public function test_somebody_elses_private_track_cannot_be_followed(): void
    {
        $owner = User::factory()->create();
        $stranger = User::factory()->create();
        $track = Track::factory()->for($owner)->create(['is_public' => false]);

        $this->actingAs($stranger);

        $state = Livewire::test(GlobalPlayer::class)->instance()->artistState($track->id);

        $this->assertSame(0, $state['artist_id']);

        $state = Livewire::test(GlobalPlayer::class)->instance()->toggleArtistFollow($track->id);

        $this->assertFalse($state['following']);
        $this->assertDatabaseMissing('follows', [
            'follower_id' => $stranger->id,
            'followed_id' => $owner->id,
        ]);
    }

    public function test_the_player_bar_renders_the_follow_button(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        Livewire::test(GlobalPlayer::class)
            ->assertSee('global-player-follow', escape: false);
    }

    public function test_the_follow_button_is_disabled_for_a_guest(): void
    {
        $guestHtml = Livewire::test(GlobalPlayer::class)->html();

        $this->assertStringContainsString('global-player-follow', $guestHtml);
        $this->assertTrue(
            $this->followButtonIsDisabled($guestHtml),
            'A guest cannot follow anybody, so the button must be disabled for them.',
        );

        $user = User::factory()->create();
        $this->actingAs($user);

        $memberHtml = Livewire::test(GlobalPlayer::class)->html();

        $this->assertFalse(
            $this->followButtonIsDisabled($memberHtml),
            'A signed-in user can follow an artist, so the button must be enabled for them.',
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
