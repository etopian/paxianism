<?php

declare(strict_types=1);

namespace Tests\Feature\Music;

use App\Livewire\Actions\ToggleTrackLike;
use App\Models\Like;
use App\Models\Track;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\PersonaTest;
use Tests\TestCase;

class TrackLikeTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_like_a_track(): void
    {
        $user = User::factory()->create();
        $track = Track::factory()->create();
        $action = new ToggleTrackLike;

        $this->actingAs($user);
        $action->toggle($track);

        $this->assertSame(1, $track->fresh()->likes_count);
        $this->assertDatabaseHas('likes', ['persona_id' => PersonaTest::personaOf($user)->id, 'track_id' => $track->id]);
    }

    public function test_user_can_unlike_a_track(): void
    {
        $user = User::factory()->create();
        $track = Track::factory()->create();
        Like::factory()->create(['persona_id' => PersonaTest::personaOf($user)->id, 'track_id' => $track->id]);

        $this->actingAs($user);
        (new ToggleTrackLike)->toggle($track);

        $this->assertSame(0, $track->fresh()->likes_count);
        $this->assertDatabaseMissing('likes', ['persona_id' => PersonaTest::personaOf($user)->id, 'track_id' => $track->id]);
    }

    public function test_double_toggle_is_idempotent(): void
    {
        $user = User::factory()->create();
        $track = Track::factory()->create();
        $action = new ToggleTrackLike;

        $this->actingAs($user);
        $action->toggle($track);
        $action->toggle($track);
        $action->toggle($track);

        $this->assertSame(1, $track->fresh()->likes_count);
    }

    public function test_multiple_users_can_like_the_same_track(): void
    {
        $users = User::factory()->count(3)->create();
        $track = Track::factory()->create();

        foreach ($users as $user) {
            $this->actingAs($user);
            (new ToggleTrackLike)->toggle($track);
        }

        $this->assertSame(3, $track->fresh()->likes_count);
    }

    public function test_guest_cannot_like(): void
    {
        $track = Track::factory()->create();
        (new ToggleTrackLike)->toggle($track);

        $this->assertSame(0, $track->fresh()->likes_count);
        $this->assertSame(0, Like::count());
    }
}
