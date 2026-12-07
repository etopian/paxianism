<?php

declare(strict_types=1);

namespace Tests\Feature\Music;

use App\Livewire\Search\Index as SearchIndex;
use App\Models\Track;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\PersonaTest;
use Tests\TestCase;

class SearchIndexTest extends TestCase
{
    use RefreshDatabase;

    public function test_search_renders_for_guest(): void
    {
        Livewire::test(SearchIndex::class)
            ->assertOk()
            ->assertSee('Search');
    }

    public function test_search_finds_tracks_by_title(): void
    {
        $owner = User::factory()->create();
        Track::factory()->for(PersonaTest::personaOf($owner))->create(['title' => 'Sunset Drive', 'is_public' => true]);
        Track::factory()->for(PersonaTest::personaOf($owner))->create(['title' => 'Ocean Floor', 'is_public' => true]);

        Livewire::test(SearchIndex::class, ['query' => 'sunset'])
            ->assertSee('Sunset Drive')
            ->assertDontSee('Ocean Floor');
    }

    public function test_search_finds_tracks_by_description(): void
    {
        $owner = User::factory()->create();
        Track::factory()->for(PersonaTest::personaOf($owner))->create([
            'title' => 'Untitled',
            'description' => 'A morning ritual in the studio',
            'is_public' => true,
        ]);

        Livewire::test(SearchIndex::class, ['query' => 'morning'])
            ->assertSee('Untitled');
    }

    public function test_search_excludes_private_tracks(): void
    {
        $owner = User::factory()->create();
        Track::factory()->for(PersonaTest::personaOf($owner))->create(['title' => 'Private Find', 'is_public' => false]);
        Track::factory()->for(PersonaTest::personaOf($owner))->create(['title' => 'Public Find', 'is_public' => true]);

        Livewire::test(SearchIndex::class, ['query' => 'find'])
            ->assertSee('Public Find')
            ->assertDontSee('Private Find');
    }

    public function test_search_finds_users_by_name(): void
    {
        User::factory()->create(['name' => 'Alice Cooper', 'username' => 'alice']);
        User::factory()->create(['name' => 'Bob', 'username' => 'bob']);

        Livewire::test(SearchIndex::class, ['query' => 'alice'])
            ->assertSee('Alice Cooper')
            ->assertDontSee('Bob');
    }

    public function test_search_finds_personas_by_slug(): void
    {
        // The slug is the persona's public URL fragment; a search on
        // it must find the persona even when the name does not
        // contain it.
        $user = User::factory()->create(['name' => 'Alice', 'username' => 'cooper']);
        $persona = PersonaTest::personaOf($user);
        $persona->forceFill(['slug' => 'nightowl', 'name' => 'Alice'])->save();
        User::factory()->create(['name' => 'Bob', 'username' => 'bobby']);

        Livewire::test(SearchIndex::class, ['query' => 'nightowl'])
            ->assertSee('Alice')
            ->assertDontSee('Bob');
    }

    public function test_search_finds_tags(): void
    {
        $owner = User::factory()->create();
        Track::factory()->for(PersonaTest::personaOf($owner))->create(['title' => 'A', 'tags' => ['rock', 'guitar'], 'is_public' => true]);
        Track::factory()->for(PersonaTest::personaOf($owner))->create(['title' => 'B', 'tags' => ['jazz'], 'is_public' => true]);

        Livewire::test(SearchIndex::class, ['query' => 'rock'])
            ->assertSee('search-tags', false)
            ->assertSee('#rock');
    }

    public function test_search_is_case_insensitive(): void
    {
        $owner = User::factory()->create();
        Track::factory()->for(PersonaTest::personaOf($owner))->create(['title' => 'Bohemian Rhapsody', 'is_public' => true]);

        Livewire::test(SearchIndex::class, ['query' => 'BOHEMIAN'])
            ->assertSee('Bohemian Rhapsody');
    }

    public function test_empty_query_shows_prompt(): void
    {
        Livewire::test(SearchIndex::class)
            ->assertSee('Type something in the search bar');
    }

    public function test_no_results_shows_empty_state(): void
    {
        Livewire::test(SearchIndex::class, ['query' => 'no-such-thing'])
            ->assertSee('No matches');
    }

    public function test_search_route_works_with_q_param(): void
    {
        $owner = User::factory()->create();
        Track::factory()->for(PersonaTest::personaOf($owner))->create(['title' => 'Sample', 'is_public' => true]);

        $this->get(route('search.index', ['q' => 'sample']))
            ->assertOk()
            ->assertSee('Sample');
    }
}
