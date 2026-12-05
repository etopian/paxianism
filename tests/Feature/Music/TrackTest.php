<?php

namespace Tests\Feature\Music;

use App\Models\Like;
use App\Models\Track;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\PersonaTest;
use Tests\TestCase;

class TrackTest extends TestCase
{
    use RefreshDatabase;

    public function test_track_belongs_to_a_persona(): void
    {
        $user = User::factory()->create();
        $persona = PersonaTest::personaOf($user);
        $track = Track::factory()->for($persona)->create();

        $this->assertTrue($track->persona->is($persona));
        $this->assertTrue($track->persona->isManagedBy($user));
    }

    public function test_a_persona_has_many_tracks(): void
    {
        $user = User::factory()->create();
        $persona = PersonaTest::personaOf($user);
        Track::factory()->for($persona)->count(3)->create();

        $this->assertCount(3, $persona->fresh()->tracks);
        $this->assertInstanceOf(Collection::class, $persona->tracks);
    }

    public function test_track_has_many_likes_and_comments(): void
    {
        $track = Track::factory()->create();
        Like::factory()->for($track)->count(2)->create();

        $userOne = User::factory()->create();
        $userTwo = User::factory()->create();
        $track->comments()->createMany([
            ['persona_id' => PersonaTest::personaOf($userOne)->id, 'body' => 'great'],
            ['persona_id' => PersonaTest::personaOf($userTwo)->id, 'body' => 'wow'],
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

    public function test_persona_tracks_count_increments_on_create_and_decrements_on_delete(): void
    {
        $user = User::factory()->create();
        $persona = PersonaTest::personaOf($user);
        $this->assertSame(0, $persona->fresh()->tracks_count);

        $track = Track::factory()->for($persona)->create();
        $this->assertSame(1, $persona->fresh()->tracks_count);

        $track->delete();
        $this->assertSame(0, $persona->fresh()->tracks_count);
    }

    public function test_track_delete_cascades_to_likes_and_comments(): void
    {
        $user = User::factory()->create();
        $track = Track::factory()->create();
        Like::factory()->for($track)->create();
        $track->comments()->create([
            'persona_id' => PersonaTest::personaOf($user)->id,
            'body' => 'cool',
        ]);

        $track->delete();

        $this->assertDatabaseCount('likes', 0);
        $this->assertDatabaseCount('comments', 0);
    }
}
