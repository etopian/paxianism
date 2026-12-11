<?php

declare(strict_types=1);

namespace Tests\Feature\Music;

use App\Livewire\Player\GlobalPlayer;
use App\Models\Track;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\PersonaTest;
use Tests\TestCase;

/**
 * The title of the track that is playing links to its TRACK PAGE.
 *
 * The URL comes from the SERVER (`GlobalPlayer::trackUrl()`), for
 * the same reason as the heart's state: the `track-selected` event
 * has many producers and not every one of them carries a URL (and
 * a URL that is built by hand goes stale the moment the artist
 * renames their track or their persona).
 */
class GlobalPlayerTrackTitleLinkTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
    }

    public function test_the_url_of_the_track_page_is_built_from_the_live_track(): void
    {
        $artist = User::factory()->create();
        $persona = PersonaTest::personaOf($artist);
        $track = Track::factory()->for($persona)->create(['slug' => 'midnight-drive']);

        $url = Livewire::test(GlobalPlayer::class)->instance()->trackUrl($track->id);

        $this->assertSame(
            route('tracks.show', ['persona' => $persona->slug, 'track' => 'midnight-drive']),
            $url,
        );
    }

    public function test_a_track_the_viewer_may_not_see_has_no_url(): void
    {
        $owner = User::factory()->create();
        $stranger = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($owner))->create(['is_public' => false]);

        $this->actingAs($stranger);

        $this->assertNull(
            Livewire::test(GlobalPlayer::class)->instance()->trackUrl($track->id),
            'a private track of somebody else must not get a link',
        );
    }

    public function test_the_owner_gets_the_url_of_their_private_track(): void
    {
        $owner = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($owner))->create(['is_public' => false]);

        $this->actingAs($owner);

        $this->assertNotNull(
            Livewire::test(GlobalPlayer::class)->instance()->trackUrl($track->id),
        );
    }

    public function test_the_title_is_rendered_as_a_link(): void
    {
        $html = Livewire::test(GlobalPlayer::class)->html();

        $this->assertStringContainsString(
            'data-test="global-player-title-link"',
            $html,
            'the title of the playing track must link to its page',
        );
        $this->assertStringContainsString(
            'x-text="currentTrack.title"',
            $html,
        );
    }
}
