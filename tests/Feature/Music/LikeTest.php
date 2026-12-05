<?php

namespace Tests\Feature\Music;

use App\Models\Like;
use App\Models\Persona;
use App\Models\Track;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\PersonaTest;
use Tests\TestCase;

class LikeTest extends TestCase
{
    use RefreshDatabase;

    public function test_like_belongs_to_a_persona_and_track(): void
    {
        $user = User::factory()->create();
        $persona = PersonaTest::personaOf($user);
        $track = Track::factory()->create();
        $like = Like::factory()->create(['persona_id' => $persona->id, 'track_id' => $track->id]);

        $this->assertTrue($like->persona->is($persona));
        $this->assertTrue($like->track->is($track));
    }

    public function test_a_persona_has_many_likes(): void
    {
        $user = User::factory()->create();
        $persona = PersonaTest::personaOf($user);
        $tracks = Track::factory()->count(3)->create();

        foreach ($tracks as $track) {
            Like::factory()->create(['persona_id' => $persona->id, 'track_id' => $track->id]);
        }

        $this->assertCount(3, $persona->fresh()->likes);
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

    public function test_likes_are_unique_per_persona_and_track(): void
    {
        $persona = Persona::factory()->create();
        $track = Track::factory()->create();

        Like::factory()->create(['persona_id' => $persona->id, 'track_id' => $track->id]);

        $this->expectException(QueryException::class);

        Like::factory()->create(['persona_id' => $persona->id, 'track_id' => $track->id]);
    }

    public function test_a_persona_liked_tracks_relation_returns_liked_tracks(): void
    {
        $persona = Persona::factory()->create();
        $tracks = Track::factory()->count(3)->create();

        $tracks->each(fn (Track $track) => Like::factory()->create([
            'persona_id' => $persona->id,
            'track_id' => $track->id,
        ]));

        $this->assertCount(3, $persona->fresh()->likes);
        $this->assertEqualsCanonicalizing(
            $tracks->pluck('id')->all(),
            $persona->likedTracks->pluck('id')->all(),
        );
    }
}
