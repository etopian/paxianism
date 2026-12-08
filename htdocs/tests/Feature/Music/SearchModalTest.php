<?php

declare(strict_types=1);

namespace Tests\Feature\Music;

use App\Livewire\Search\SearchModal;
use App\Models\Playlist;
use App\Models\Track;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\PersonaTest;
use Tests\TestCase;

class SearchModalTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_empty_query_shows_the_hint_and_searches_nothing(): void
    {
        $owner = User::factory()->create();
        Track::factory()->for(PersonaTest::personaOf($owner))->create(['title' => 'Sunset Drive', 'is_public' => true]);

        Livewire::test(SearchModal::class, ['open' => true])
            ->set('q', '')
            ->assertSee('Type to find tracks, people, and playlists.')
            ->assertDontSee('Sunset Drive');
    }

    public function test_a_closed_modal_searches_nothing(): void
    {
        $owner = User::factory()->create();
        Track::factory()->for(PersonaTest::personaOf($owner))->create(['title' => 'Sunset Drive', 'is_public' => true]);

        Livewire::test(SearchModal::class)
            ->set('q', 'sunset')
            ->assertDontSee('Sunset Drive');
    }

    public function test_the_modal_shows_matching_tracks_personas_and_playlists(): void
    {
        $owner = User::factory()->create();
        $persona = PersonaTest::personaOf($owner);

        Track::factory()->for($persona)->create(['title' => 'Sunset Drive', 'is_public' => true]);
        Playlist::factory()->for($persona)->create(['title' => 'Sunset Vibes', 'is_public' => true, 'is_album' => false]);

        Livewire::test(SearchModal::class, ['open' => true])
            ->set('q', 'sunset')
            ->assertSee('Sunset Drive')
            ->assertSee('Sunset Vibes')
            ->assertSee($persona->name)
            ->assertSee('See all results');
    }

    public function test_the_see_all_link_carries_the_capped_query(): void
    {
        $owner = User::factory()->create();

        // A track whose title contains the whole capped query, so
        // the link's q= must show up in full even at 100 characters.
        $longQuery = str_repeat('a', 100);
        Track::factory()->for(PersonaTest::personaOf($owner))->create([
            'title' => 'Abc '.$longQuery,
            'is_public' => true,
        ]);

        Livewire::test(SearchModal::class, ['open' => true])
            ->set('q', str_repeat('a', 300))
            ->assertSee('q='.$longQuery, escape: false)
            ->assertDontSee('q='.$longQuery.'a', escape: false);
    }

    public function test_no_matches_shows_the_empty_message(): void
    {
        $owner = User::factory()->create();
        Track::factory()->for(PersonaTest::personaOf($owner))->create(['title' => 'Sunset Drive', 'is_public' => true]);

        Livewire::test(SearchModal::class, ['open' => true])
            ->set('q', 'zzzznothing')
            ->assertSee('No matches.')
            ->assertDontSee('Sunset Drive');
    }
}
