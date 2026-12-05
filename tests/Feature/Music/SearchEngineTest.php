<?php

declare(strict_types=1);

namespace Tests\Feature\Music;

use App\Livewire\Search\Index as SearchIndex;
use App\Models\Playlist;
use App\Models\Track;
use App\Models\User;
use App\Support\SearchEngine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\PersonaTest;
use Tests\TestCase;

/**
 * The search itself.
 *
 * The suite runs on Scout's in-memory engine (`collection`), so no
 * test needs a running Typesense server. The engine that IS running
 * in production is exercised by `RequiresTypesenseSearchTest`.
 */
class SearchEngineTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_search_runs_through_the_search_engine(): void
    {
        $owner = User::factory()->create();
        Track::factory()->for(PersonaTest::personaOf($owner))->create(['title' => 'Sunset Drive', 'is_public' => true]);

        $search = app(SearchEngine::class);
        $results = $search->tracks('sunset', 25);

        $this->assertTrue($search->usedEngine());
        $this->assertCount(1, $results);
        $this->assertSame('Sunset Drive', $results->first()->title);
    }

    public function test_the_database_is_the_fallback_when_the_engine_is_off(): void
    {
        $owner = User::factory()->create();
        Track::factory()->for(PersonaTest::personaOf($owner))->create(['title' => 'Sunset Drive', 'is_public' => true]);

        // The `null` driver means "no search engine".
        config(['scout.driver' => 'null']);

        $search = app(SearchEngine::class);
        $results = $search->tracks('sunset', 25);

        $this->assertFalse($search->usedEngine());
        $this->assertCount(1, $results);
        $this->assertSame('Sunset Drive', $results->first()->title);
    }

    public function test_a_broken_engine_falls_back_to_the_database(): void
    {
        $owner = User::factory()->create();
        Track::factory()->for(PersonaTest::personaOf($owner))->create(['title' => 'Sunset Drive', 'is_public' => true]);

        // A driver that does not exist: the engine throws, and the
        // search must still answer.
        config(['scout.driver' => 'no-such-driver']);

        $search = app(SearchEngine::class);
        $results = $search->tracks('sunset', 25);

        $this->assertFalse($search->usedEngine());
        $this->assertCount(1, $results);
    }

    public function test_a_private_track_is_not_indexed(): void
    {
        $owner = User::factory()->create();
        $persona = PersonaTest::personaOf($owner);

        $private = Track::factory()->for($persona)->create(['title' => 'Hidden Gem', 'is_public' => false]);
        $public = Track::factory()->for($persona)->create(['title' => 'Hidden Gem', 'is_public' => true]);

        $this->assertFalse($private->shouldBeSearchable());
        $this->assertTrue($public->shouldBeSearchable());

        $results = app(SearchEngine::class)->tracks('Hidden', 25);

        $this->assertCount(1, $results);
        $this->assertSame($public->id, $results->first()->id);
    }

    public function test_a_track_that_is_still_processing_is_not_indexed(): void
    {
        $owner = User::factory()->create();

        $processing = Track::factory()->for(PersonaTest::personaOf($owner))->processing()->create([
            'title' => 'Half Done',
            'is_public' => true,
        ]);

        $this->assertFalse($processing->shouldBeSearchable());
    }

    public function test_a_blocked_persona_is_not_indexed(): void
    {
        $owner = User::factory()->create();
        $persona = PersonaTest::personaOf($owner);

        $this->assertTrue($persona->shouldBeSearchable());

        $persona->forceFill(['blocked_at' => now()])->save();

        $this->assertFalse($persona->fresh()->shouldBeSearchable());
    }

    public function test_a_blocked_persona_is_not_in_the_results(): void
    {
        $owner = User::factory()->create();
        $persona = PersonaTest::personaOf($owner);
        $persona->forceFill(['name' => 'Hidden Artist'])->save();

        $persona->forceFill(['blocked_at' => now()])->save();

        $results = app(SearchEngine::class)->personas('Hidden', 25);

        $this->assertCount(0, $results);
    }

    public function test_the_search_finds_playlists(): void
    {
        $owner = User::factory()->create();
        $persona = PersonaTest::personaOf($owner);

        Playlist::factory()->for($persona)->create(['title' => 'Late Night Frequencies', 'is_public' => true]);
        Playlist::factory()->for($persona)->create(['title' => 'Morning Light', 'is_public' => true]);

        $results = app(SearchEngine::class)->playlists('Late Night', 25);

        $this->assertCount(1, $results);
        $this->assertSame('Late Night Frequencies', $results->first()->title);
    }

    public function test_a_private_playlist_is_not_indexed(): void
    {
        $owner = User::factory()->create();
        $persona = PersonaTest::personaOf($owner);

        $playlist = Playlist::factory()->for($persona)->create(['title' => 'Secret Mix', 'is_public' => false]);

        $this->assertFalse($playlist->shouldBeSearchable());
        $this->assertCount(0, app(SearchEngine::class)->playlists('Secret', 25));
    }

    public function test_the_tags_follow_the_matching_tracks(): void
    {
        $owner = User::factory()->create();
        $persona = PersonaTest::personaOf($owner);

        Track::factory()->for($persona)->create([
            'title' => 'A',
            'tags' => ['ambient', 'drone'],
            'is_public' => true,
        ]);

        $tags = app(SearchEngine::class)->tags('ambient', 25);

        $this->assertContains('ambient', $tags->all());
        $this->assertContains('drone', $tags->all());
    }

    public function test_the_search_page_shows_the_playlists(): void
    {
        $owner = User::factory()->create();
        $persona = PersonaTest::personaOf($owner);

        Playlist::factory()->for($persona)->create(['title' => 'Late Night Frequencies', 'is_public' => true]);

        Livewire::test(SearchIndex::class, ['query' => 'Late Night'])
            ->assertSee('search-playlists', false)
            ->assertSee('Late Night Frequencies');
    }

    public function test_the_persona_in_the_results_is_the_persona_not_the_account(): void
    {
        $owner = User::factory()->create(['name' => 'Alice Cooper']);
        $persona = PersonaTest::personaOf($owner);
        $persona->forceFill(['name' => 'The Night Owl'])->save();

        Livewire::test(SearchIndex::class, ['query' => 'Night Owl'])
            ->assertSee('The Night Owl')
            ->assertDontSee('Alice Cooper');
    }
}
