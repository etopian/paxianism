<?php

namespace Tests\Feature\Music;

use App\Models\Like;
use App\Models\Track;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TrackTest extends TestCase
{
    use RefreshDatabase;

    public function test_track_belongs_to_a_user(): void
    {
        $user = User::factory()->create();
        $track = Track::factory()->for($user)->create();

        $this->assertTrue($track->user->is($user));
    }

    public function test_user_has_many_tracks(): void
    {
        $user = User::factory()->create();
        Track::factory()->for($user)->count(3)->create();

        $this->assertCount(3, $user->fresh()->tracks);
        $this->assertInstanceOf(Collection::class, $user->tracks);
    }

    public function test_track_has_many_likes_and_comments(): void
    {
        $track = Track::factory()->create();
        Like::factory()->for($track)->count(2)->create();

        $userOne = User::factory()->create();
        $userTwo = User::factory()->create();
        $track->comments()->createMany([
            ['user_id' => $userOne->id, 'body' => 'great'],
            ['user_id' => $userTwo->id, 'body' => 'wow'],
        ]);

        $this->assertCount(2, $track->fresh()->likes);
        $this->assertCount(2, $track->fresh()->comments);
    }

    public function test_track_slug_is_auto_generated_from_title(): void
    {
        $track = Track::factory()->create(['title' => 'My First Beat']);

        $this->assertSame('my-first-beat', $track->slug);
    }

    public function test_track_slug_uniqueness_appends_numeric_suffix(): void
    {
        Track::factory()->create(['title' => 'Untitled']);
        $second = Track::factory()->create(['title' => 'Untitled']);
        $third = Track::factory()->create(['title' => 'Untitled']);

        $this->assertSame('untitled', Track::query()->where('title', 'Untitled')->orderBy('id')->first()->slug);
        $this->assertSame('untitled-1', $second->slug);
        $this->assertSame('untitled-2', $third->slug);
    }

    public function test_explicit_track_slug_is_preserved(): void
    {
        $track = Track::factory()->create([
            'title' => 'Whatever',
            'slug' => 'custom-slug',
        ]);

        $this->assertSame('custom-slug', $track->slug);
    }

    public function test_track_uses_slug_as_route_key(): void
    {
        $track = Track::factory()->create(['title' => 'My Track']);

        $this->assertSame('slug', $track->getRouteKeyName());
    }

    public function test_tags_are_cast_to_array(): void
    {
        $track = Track::factory()->create(['tags' => ['lofi', 'chill']]);

        $this->assertSame(['lofi', 'chill'], $track->fresh()->tags);
    }

    public function test_is_public_is_cast_to_boolean(): void
    {
        $public = Track::factory()->create(['is_public' => 1]);
        $private = Track::factory()->private()->create();

        $this->assertTrue($public->fresh()->is_public);
        $this->assertFalse($private->fresh()->is_public);
    }

    public function test_user_tracks_count_increments_on_create_and_decrements_on_delete(): void
    {
        $user = User::factory()->create();
        $this->assertSame(0, $user->fresh()->tracks_count);

        $track = Track::factory()->for($user)->create();
        $this->assertSame(1, $user->fresh()->tracks_count);

        $track->delete();
        $this->assertSame(0, $user->fresh()->tracks_count);
    }

    public function test_track_delete_cascades_to_likes_and_comments(): void
    {
        $user = User::factory()->create();
        $track = Track::factory()->create();
        Like::factory()->for($track)->create();
        $track->comments()->create([
            'user_id' => $user->id,
            'body' => 'cool',
        ]);

        $track->delete();

        $this->assertDatabaseCount('likes', 0);
        $this->assertDatabaseCount('comments', 0);
    }
}
