<?php

declare(strict_types=1);

namespace Tests\Feature\Music;

use App\Livewire\Actions\ToggleFollow;
use App\Models\Follow;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FollowTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_follow_another_user(): void
    {
        $follower = User::factory()->create();
        $followed = User::factory()->create();

        $this->actingAs($follower);
        (new ToggleFollow)->toggle($followed);

        $this->assertSame(1, $follower->fresh()->following_count);
        $this->assertSame(1, $followed->fresh()->followers_count);
        $this->assertDatabaseHas('follows', [
            'follower_id' => $follower->id,
            'followed_id' => $followed->id,
        ]);
    }

    public function test_user_can_unfollow(): void
    {
        $follower = User::factory()->create();
        $followed = User::factory()->create();
        Follow::factory()->create([
            'follower_id' => $follower->id,
            'followed_id' => $followed->id,
        ]);

        $this->actingAs($follower);
        (new ToggleFollow)->toggle($followed);

        $this->assertSame(0, $follower->fresh()->following_count);
        $this->assertSame(0, $followed->fresh()->followers_count);
    }

    public function test_self_follow_is_silently_rejected(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);
        (new ToggleFollow)->toggle($user);

        $this->assertSame(0, $user->fresh()->following_count);
        $this->assertSame(0, $user->fresh()->followers_count);
        $this->assertSame(0, Follow::count());
    }

    public function test_guest_cannot_follow(): void
    {
        $followed = User::factory()->create();

        (new ToggleFollow)->toggle($followed);

        $this->assertSame(0, $followed->fresh()->followers_count);
        $this->assertSame(0, Follow::count());
    }
}
