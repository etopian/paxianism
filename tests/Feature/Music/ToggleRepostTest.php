<?php

declare(strict_types=1);

namespace Tests\Feature\Music;

use App\Livewire\Actions\ToggleRepost;
use App\Livewire\Tracks\Show;
use App\Models\Repost;
use App\Models\Track;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\PersonaTest;
use Tests\TestCase;

class ToggleRepostTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_repost_another_users_track(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($owner))->create();

        $this->actingAs($other);
        (new ToggleRepost)->toggle($track);

        $this->assertDatabaseHas('reposts', ['persona_id' => PersonaTest::personaOf($other)->id, 'track_id' => $track->id]);
        $this->assertSame(1, $track->fresh()->reposts_count);
    }

    public function test_double_toggle_is_idempotent(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($owner))->create();

        $this->actingAs($other);
        (new ToggleRepost)->toggle($track);
        (new ToggleRepost)->toggle($track);

        $this->assertSame(0, $track->fresh()->reposts_count);
        $this->assertDatabaseMissing('reposts', ['persona_id' => PersonaTest::personaOf($other)->id, 'track_id' => $track->id]);
    }

    public function test_owner_cannot_repost_their_own_track(): void
    {
        $owner = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($owner))->create();

        $this->actingAs($owner);
        (new ToggleRepost)->toggle($track);

        $this->assertDatabaseMissing('reposts', ['persona_id' => PersonaTest::personaOf($owner)->id, 'track_id' => $track->id]);
        $this->assertSame(0, $track->fresh()->reposts_count);
    }

    public function test_guest_cannot_repost(): void
    {
        $track = Track::factory()->create();

        (new ToggleRepost)->toggle($track);

        $this->assertDatabaseCount('reposts', 0);
    }

    public function test_multiple_users_can_repost_the_same_track(): void
    {
        $owner = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($owner))->create();
        $a = User::factory()->create();
        $b = User::factory()->create();
        $c = User::factory()->create();

        $this->actingAs($a);
        (new ToggleRepost)->toggle($track);

        $this->actingAs($b);
        (new ToggleRepost)->toggle($track);

        $this->actingAs($c);
        (new ToggleRepost)->toggle($track);

        $this->assertSame(3, $track->fresh()->reposts_count);
    }

    public function test_repost_counter_decrements_when_unreposted(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($owner))->create();

        $this->actingAs($other);
        (new ToggleRepost)->toggle($track);
        $this->assertSame(1, $track->fresh()->reposts_count);

        (new ToggleRepost)->toggle($track);
        $this->assertSame(0, $track->fresh()->reposts_count);
    }

    public function test_repost_factory_creates_a_valid_row(): void
    {
        $repost = Repost::factory()->create();

        $this->assertInstanceOf(Repost::class, $repost);
        $this->assertNotNull($repost->created_at);
    }

    public function test_repost_count_is_not_visible_on_track_page(): void
    {
        // The dedicated track record page (/u/{user}/track/{slug})
        // intentionally OMITS the repost button. Repost is
        // available on the track cards in the listing pages
        // (stream, profile, library) but not on the record page
        // itself -- the uploader's own track record has no
        // business showing a "repost" affordance, and we don't
        // want it competing with the primary actions (like,
        // follow, edit, delete) either. Pin the absence of the
        // button and the count text on the page so a future
        // refactor can't silently bring it back.
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($owner))->create();

        $this->actingAs($other);
        (new ToggleRepost)->toggle($track);

        Livewire::test(Show::class, ['persona' => PersonaTest::personaOf($owner), 'track' => $track])
            ->assertDontSee('repost-button', false)
            ->assertDontSee('data-test="repost-count"', false);
    }
}
