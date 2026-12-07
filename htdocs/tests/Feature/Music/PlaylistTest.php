<?php

namespace Tests\Feature\Music;

use App\Models\Playlist as PlaylistModel;
use App\Models\Track;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\PersonaTest;
use Tests\TestCase;

class PlaylistTest extends TestCase
{
    use RefreshDatabase;

    public function test_playlist_belongs_to_persona(): void
    {
        $user = User::factory()->create();
        $persona = PersonaTest::personaOf($user);
        $playlist = PlaylistModel::factory()->for($persona)->create();

        $this->assertTrue($playlist->persona->is($persona));
    }

    public function test_persona_has_many_playlists(): void
    {
        $user = User::factory()->create();
        $persona = PersonaTest::personaOf($user);
        PlaylistModel::factory()->for($persona)->count(2)->create();

        $this->assertCount(2, $persona->fresh()->playlists);
    }

    public function test_playlist_can_contain_many_tracks_with_position(): void
    {
        $playlist = PlaylistModel::factory()->create();
        $tracks = Track::factory()->count(3)->create();

        $tracks->each(function (Track $track, int $index) use ($playlist): void {
            $playlist->tracks()->attach($track->id, ['position' => $index + 1]);
        });

        $this->assertCount(3, $playlist->fresh()->tracks);

        // Position is preserved on the pivot row.
        $pivot = $playlist->tracks()->first()->pivot;
        $this->assertSame(1, (int) $pivot->position);
    }

    public function test_playlist_slug_is_auto_generated_from_title(): void
    {
        $playlist = PlaylistModel::factory()->create(['title' => 'Late Night Beats']);

        $this->assertSame('late-night-beats', $playlist->slug);
    }

    public function test_playlist_slug_uniqueness_appends_numeric_suffix(): void
    {
        PlaylistModel::factory()->create(['title' => 'Mix']);
        $second = PlaylistModel::factory()->create(['title' => 'Mix']);
        $third = PlaylistModel::factory()->create(['title' => 'Mix']);

        $this->assertSame('mix', PlaylistModel::query()->where('title', 'Mix')->orderBy('id')->first()->slug);
        $this->assertSame('mix-1', $second->slug);
        $this->assertSame('mix-2', $third->slug);
    }

    public function test_explicit_playlist_slug_is_preserved(): void
    {
        $playlist = PlaylistModel::factory()->create([
            'title' => 'Whatever',
            'slug' => 'custom-handle',
        ]);

        $this->assertSame('custom-handle', $playlist->slug);
    }

    public function test_playlist_uses_slug_as_route_key(): void
    {
        $playlist = PlaylistModel::factory()->create(['title' => 'My Mix']);

        $this->assertSame('slug', $playlist->getRouteKeyName());
    }

    public function test_playlist_is_public_default_and_can_be_private(): void
    {
        $public = PlaylistModel::factory()->create();
        $private = PlaylistModel::factory()->private()->create();

        $this->assertTrue($public->fresh()->is_public);
        $this->assertFalse($private->fresh()->is_public);
    }
}
