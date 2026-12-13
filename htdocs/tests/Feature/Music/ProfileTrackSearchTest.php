<?php

declare(strict_types=1);

namespace Tests\Feature\Music;

use App\Livewire\Profiles\Show as ProfileShow;
use App\Models\Track;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\PersonaTest;
use Tests\TestCase;

use function route;

/**
 * The profile's own TRACK search (the box in the profile header).
 *
 * It searches ONLY the persona whose profile is open -- never the
 * rest of the site -- and it narrows the SAME visibility-filtered
 * query the tabs already run: a guest can never conjure a private
 * track into the results by typing its title. The term travels in
 * the URL (`?q=...`), so a filtered list can be reloaded and
 * shared like a paginated one.
 */
class ProfileTrackSearchTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_search_box_renders_in_both_heroes(): void
    {
        $persona = PersonaTest::personaOf(User::factory()->create());

        $html = (string) $this->get(route('persona.show', ['persona' => $persona->slug]))
            ->assertOk()
            ->getContent();

        // The banner hero AND the stacked hero are always in the
        // markup; only one is visible at a time.
        $this->assertSame(
            2,
            substr_count($html, 'data-test="profile-track-search"'),
            'The search box renders in both profile heroes.',
        );
    }

    public function test_the_clear_button_renders_only_with_a_term(): void
    {
        $persona = PersonaTest::personaOf(User::factory()->create());

        $plain = (string) $this->get(route('persona.show', ['persona' => $persona->slug]))
            ->assertOk()
            ->getContent();

        $searching = (string) $this->get(route('persona.show', ['persona' => $persona->slug, 'q' => 'drive']))
            ->assertOk()
            ->getContent();

        $this->assertStringNotContainsString('profile-track-search-clear', $plain);
        $this->assertStringContainsString('profile-track-search-clear', $searching);
    }

    public function test_a_guest_searches_only_the_personas_own_public_tracks(): void
    {
        $owner = User::factory()->create();
        $persona = PersonaTest::personaOf($owner);
        $stranger = PersonaTest::personaOf(User::factory()->create());

        Track::factory()->for($persona)->create(['title' => 'Drive Slow']);
        Track::factory()->for($persona)->private()->create(['title' => 'Drive Fast']);
        Track::factory()->for($persona)->create(['title' => 'Sunday Morning']);
        Track::factory()->for($stranger)->create(['title' => 'Drive Home']);

        $html = (string) $this->get(route('persona.show', ['persona' => $persona->slug, 'q' => 'drive']))
            ->assertOk()
            ->getContent();

        // The persona's own PUBLIC match.
        $this->assertStringContainsString('Drive Slow', $html);
        // A PRIVATE track of the same persona never surfaces --
        // the search narrows the visibility-filtered query.
        $this->assertStringNotContainsString('Drive Fast', $html);
        // A non-matching track of the persona stays hidden under
        // this term.
        $this->assertStringNotContainsString('Sunday Morning', $html);
        // ANOTHER persona's matching track is not this profile's
        // business: the search is profile-scoped, never site-wide.
        $this->assertStringNotContainsString('Drive Home', $html);
    }

    public function test_the_search_is_case_insensitive(): void
    {
        $persona = PersonaTest::personaOf(User::factory()->create());

        Track::factory()->for($persona)->create(['title' => 'Midnight Drive']);

        $html = (string) $this->get(route('persona.show', ['persona' => $persona->slug, 'q' => 'MIDNIGHT']))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('Midnight Drive', $html);
    }

    public function test_the_owner_searches_their_private_tracks_too(): void
    {
        $owner = User::factory()->create();
        $persona = PersonaTest::personaOf($owner);

        Track::factory()->for($persona)->create(['title' => 'Drive Slow']);
        Track::factory()->for($persona)->private()->create(['title' => 'Drive Fast']);

        $html = (string) $this->actingAs($owner)
            ->get(route('persona.show', ['persona' => $persona->slug, 'q' => 'drive']))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('Drive Slow', $html);
        $this->assertStringContainsString('Drive Fast', $html);
    }

    public function test_a_non_matching_search_says_so(): void
    {
        $owner = User::factory()->create();
        $persona = PersonaTest::personaOf($owner);

        Track::factory()->for($persona)->create(['title' => 'Drive Slow']);

        $html = (string) $this->get(route('persona.show', ['persona' => $persona->slug, 'q' => 'jazz']))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('profile-tracks-search-empty', $html);
        $this->assertStringContainsString('No tracks match &quot;jazz&quot;.', $html);
    }

    public function test_a_blank_search_leaves_the_tab_alone(): void
    {
        $owner = User::factory()->create();
        $persona = PersonaTest::personaOf($owner);

        Track::factory()->for($persona)->create(['title' => 'Drive Slow']);

        $html = (string) $this->get(route('persona.show', ['persona' => $persona->slug, 'q' => '   ']))
            ->assertOk()
            ->getContent();

        // A whitespace-only term is no search at all: the tab
        // keeps its ordinary behaviour (and the owner's empty
        // state stays the button-only one).
        $this->assertStringNotContainsString('profile-tracks-search-empty', $html);
    }

    public function test_the_search_narrows_the_popular_tracks_tab_too(): void
    {
        $persona = PersonaTest::personaOf(User::factory()->create());

        Track::factory()->for($persona)->create(['title' => 'Drive Slow']);
        Track::factory()->for($persona)->create(['title' => 'Sunday Morning']);

        $html = (string) $this->get(route('persona.show', ['persona' => $persona->slug, 'tab' => 'popular-tracks', 'q' => 'drive']))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('Drive Slow', $html);
        $this->assertStringNotContainsString('Sunday Morning', $html);
    }

    public function test_typing_on_a_non_track_tab_takes_the_visitor_to_the_tracks_tab(): void
    {
        $persona = PersonaTest::personaOf(User::factory()->create());

        Livewire::withQueryParams([])
            ->test(ProfileShow::class, ['persona' => $persona, 'tab' => 'sets'])
            ->set('trackSearch', '  drive  ')
            ->assertRedirect(route('persona.show', ['persona' => $persona->slug, 'tab' => 'tracks']).'?q=drive');
    }

    public function test_typing_on_a_track_tab_does_not_redirect(): void
    {
        $persona = PersonaTest::personaOf(User::factory()->create());

        Track::factory()->for($persona)->create(['title' => 'Drive Slow']);

        Livewire::withQueryParams([])
            ->test(ProfileShow::class, ['persona' => $persona])
            ->set('trackSearch', 'drive')
            ->assertOk()
            ->assertSee('Drive Slow');
    }
}
