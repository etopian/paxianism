<?php

namespace Tests\Feature\Music;

use App\Models\Like;
use App\Models\Track;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LikeTest extends TestCase
{
    use RefreshDatabase;

    public function test_like_belongs_to_user_and_track(): void
    {
        $user = User::factory()->create();
        $track = Track::factory()->create();
        $like = Like::factory()->create(['user_id' => $user->id, 'track_id' => $track->id]);

        $this->assertTrue($like->user->is($user));
        $this->assertTrue($like->track->is($track));
    }

    public function test_user_has_many_likes_via_pivot(): void
    {
        $user = User::factory()->create();
        $tracks = Track::factory()->count(3)->create();

        $user->likes()->attach($tracks->pluck('id'));

        $this->assertCount(3, $user->fresh()->likes);
    }

    public function test_track_likes_count_increments_on_create_and_decrements_on_delete(): void
    {
        $track = Track::factory()->create();
        $this->assertSame(0, $track->fresh()->likes_count);

        $like = Like::factory()->create(['track_id' => $track->id]);
        $this->assertSame(1, $track->fresh()->likes_count);

        $like->delete();
        $this->assertSame(0, $track->fresh()->likes_count);
    }

    public function test_likes_are_unique_per_user_and_track(): void
    {
        $user = User::factory()->create();
        $track = Track::factory()->create();

        Like::factory()->create(['user_id' => $user->id, 'track_id' => $track->id]);

        $this->expectException(QueryException::class);

        Like::factory()->create(['user_id' => $user->id, 'track_id' => $track->id]);
    }

    public function test_user_likes_relation_returns_liked_tracks(): void
    {
        $user = User::factory()->create();
        $tracks = Track::factory()->count(3)->create();

        $tracks->each(fn (Track $track) => Like::factory()->create([
            'user_id' => $user->id,
            'track_id' => $track->id,
        ]));

        $this->assertCount(3, $user->fresh()->likes);
        $this->assertEqualsCanonicalizing(
            $tracks->pluck('id')->all(),
            $user->likes->pluck('id')->all(),
        );
    }
}
