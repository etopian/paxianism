<?php

declare(strict_types=1);

namespace Tests\Feature\Music;

use App\Livewire\Actions\ToggleFollow;
use App\Models\Follow;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\PersonaTest;
use Tests\TestCase;

class FollowTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_persona_can_follow_another_persona(): void
    {
        $follower = User::factory()->create();
        $followed = User::factory()->create();

        $this->actingAs($follower);
        (new ToggleFollow)->toggle(PersonaTest::personaOf($followed));

        $this->assertSame(1, PersonaTest::personaOf($follower)->fresh()->following_count);
        $this->assertSame(1, PersonaTest::personaOf($followed)->fresh()->followers_count);
        $this->assertDatabaseHas('follows', [
            'follower_persona_id' => PersonaTest::personaOf($follower)->id,
            'followed_persona_id' => PersonaTest::personaOf($followed)->id,
        ]);
    }

    public function test_a_persona_can_unfollow(): void
    {
        $follower = User::factory()->create();
        $followed = User::factory()->create();
        Follow::factory()->create([
            'follower_persona_id' => PersonaTest::personaOf($follower)->id,
            'followed_persona_id' => PersonaTest::personaOf($followed)->id,
        ]);

        $this->actingAs($follower);
        (new ToggleFollow)->toggle(PersonaTest::personaOf($followed));

        $this->assertSame(0, PersonaTest::personaOf($follower)->fresh()->following_count);
        $this->assertSame(0, PersonaTest::personaOf($followed)->fresh()->followers_count);
    }

    public function test_self_follow_is_silently_rejected(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);
        (new ToggleFollow)->toggle(PersonaTest::personaOf($user));

        $this->assertSame(0, PersonaTest::personaOf($user)->fresh()->following_count);
        $this->assertSame(0, PersonaTest::personaOf($user)->fresh()->followers_count);
        $this->assertSame(0, Follow::count());
    }

    public function test_guest_cannot_follow(): void
    {
        $followed = User::factory()->create();

        (new ToggleFollow)->toggle(PersonaTest::personaOf($followed));

        $this->assertSame(0, PersonaTest::personaOf($followed)->fresh()->followers_count);
        $this->assertSame(0, Follow::count());
    }
}
