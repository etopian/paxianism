<?php

namespace Tests\Feature\Music;

use App\Models\Follow;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FollowTest extends TestCase
{
    use RefreshDatabase;

    public function test_follow_belongs_to_follower_and_followed_user(): void
    {
        $follower = User::factory()->create();
        $followed = User::factory()->create();

        $follow = Follow::factory()->create([
            'follower_id' => $follower->id,
            'followed_id' => $followed->id,
        ]);

        $this->assertTrue($follow->follower->is($follower));
        $this->assertTrue($follow->followed->is($followed));
    }

    public function test_users_can_be_followed_and_unfollowed(): void
    {
        $follower = User::factory()->create();
        $followed = User::factory()->create();

        $follower->following()->attach($followed->id);
        $this->assertCount(1, $follower->fresh()->following);
        $this->assertCount(1, $followed->fresh()->followers);

        $follower->following()->detach($followed->id);
        $this->assertCount(0, $follower->fresh()->following);
        $this->assertCount(0, $followed->fresh()->followers);
    }

    public function test_follow_counter_caches_update_correctly(): void
    {
        $follower = User::factory()->create();
        $followed = User::factory()->create();

        $this->assertSame(0, $follower->fresh()->following_count);
        $this->assertSame(0, $followed->fresh()->followers_count);

        $follow = Follow::factory()->create([
            'follower_id' => $follower->id,
            'followed_id' => $followed->id,
        ]);

        $this->assertSame(1, $follower->fresh()->following_count);
        $this->assertSame(1, $followed->fresh()->followers_count);

        $follow->delete();

        $this->assertSame(0, $follower->fresh()->following_count);
        $this->assertSame(0, $followed->fresh()->followers_count);
    }

    public function test_users_cannot_follow_themselves(): void
    {
        $this->expectException(\LogicException::class);

        $user = User::factory()->create();

        Follow::factory()->create([
            'follower_id' => $user->id,
            'followed_id' => $user->id,
        ]);
    }

    public function test_follows_are_unique_per_pair(): void
    {
        $follower = User::factory()->create();
        $followed = User::factory()->create();

        Follow::factory()->create([
            'follower_id' => $follower->id,
            'followed_id' => $followed->id,
        ]);

        $this->expectException(QueryException::class);

        Follow::factory()->create([
            'follower_id' => $follower->id,
            'followed_id' => $followed->id,
        ]);
    }
}
