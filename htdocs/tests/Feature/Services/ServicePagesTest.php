<?php

declare(strict_types=1);

namespace Tests\Feature\Services;

use App\Livewire\Profiles\Show;
use App\Models\Service;
use App\Models\User;
use App\Support\ProfileSections;
use App\Support\SearchEngine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\Support\PersonaTest;
use Tests\TestCase;

/**
 * The PUBLIC surfaces of the SERVICE
 * content type:
 *
 *  - the service page
 *    (`/p/{persona}/services/{slug}`),
 *  - the persona's services TAB
 *    (`/p/{persona}/services`),
 *  - the services DIRECTORY with its
 *    dedicated search (`/services`),
 *  - the sitemap part
 *    (`/sitemap-services-1.xml`), and
 *  - the SEO metadata of the pages.
 *
 * The recurring rule: only PUBLIC
 * services of UNBLOCKED personas are
 * public. A draft, and a blocked
 * persona's row, is a 404 / absent
 * everywhere -- the existence of the
 * slug must not leak.
 */
class ServicePagesTest extends TestCase
{
    use RefreshDatabase;

    private function makeService(User $user, array $overrides = []): Service
    {
        return Service::factory()->for(PersonaTest::personaOf($user))->create($overrides);
    }

    private function blockPersona(User $user): void
    {
        PersonaTest::personaOf($user)->forceFill(['blocked_at' => now()])->save();
    }

    // -----------------------------------------------------------------
    // The service page
    // -----------------------------------------------------------------

    public function test_the_service_page_renders_for_a_public_service(): void
    {
        $user = User::factory()->create();
        $service = $this->makeService($user, [
            'title' => 'Mixing & Mastering',
            'summary' => 'Radio-ready mixes.',
            'body_html' => '<p>Two revisions included.</p>',
        ]);

        $response = $this->get(route('services.show', [
            'persona' => PersonaTest::personaOf($user),
            'service' => $service->slug,
        ]));

        $response->assertOk();
        // The title is Blade-escaped in the markup; assertSee escapes
        // the needle the same way.
        $response->assertSee('Mixing & Mastering');
        $response->assertSee('Radio-ready mixes.');
        $response->assertSee('<p>Two revisions included.</p>', false);
    }

    public function test_the_service_page_carries_the_profile_chrome(): void
    {
        $user = User::factory()->create();
        $service = $this->makeService($user, [
            'title' => 'Studio drums',
            'location' => 'Berlin',
        ]);
        $persona = PersonaTest::personaOf($user);

        $response = $this->get(route('services.show', [
            'persona' => $persona,
            'service' => $service->slug,
        ]));

        $response->assertOk();

        // The profile header and the tab bar -- the same chrome the
        // services LISTING tab carries.
        $response->assertSee('data-test="profile-header"', false);
        $response->assertSee('data-test="profile-tabs"', false);

        // The Services tab is the highlighted one (and only one tab
        // carries aria-current). The rendered attributes are spread
        // over several lines, so whitespace is normalized first.
        $normalized = (string) preg_replace('/\s+/', ' ', (string) $response->getContent());
        $this->assertSame(1, substr_count($normalized, 'aria-current="page" data-test="profile-tab"'));
        $this->assertStringContainsString('aria-current="page" data-test="profile-tab" data-tab="services"', $normalized);

        // The location sits in the byline with its map pin.
        $response->assertSee('data-test="service-show-location"', false);
        $response->assertSee('Berlin');

        // And the persona's name in the hero is still the profile's.
        $response->assertSee('data-test="profile-name"', false);
    }

    public function test_the_service_page_404s_for_a_draft_to_a_guest(): void
    {
        $author = User::factory()->create();
        $service = $this->makeService($author, ['is_public' => false]);

        $response = $this->get(route('services.show', [
            'persona' => PersonaTest::personaOf($author),
            'service' => $service->slug,
        ]));

        $response->assertNotFound();
    }

    public function test_the_service_page_404s_for_a_draft_to_a_stranger(): void
    {
        $author = User::factory()->create();
        $service = $this->makeService($author, ['is_public' => false]);

        $response = $this->actingAs(User::factory()->create())
            ->get(route('services.show', [
                'persona' => PersonaTest::personaOf($author),
                'service' => $service->slug,
            ]));

        $response->assertNotFound();
    }

    public function test_the_service_page_is_visible_to_a_manager_when_private(): void
    {
        $author = User::factory()->create();
        $service = $this->makeService($author, ['is_public' => false]);

        $response = $this->actingAs($author)
            ->get(route('services.show', [
                'persona' => PersonaTest::personaOf($author),
                'service' => $service->slug,
            ]));

        $response->assertOk();
    }

    public function test_the_service_page_404s_for_url_smuggling(): void
    {
        $alice = User::factory()->create();
        $bob = User::factory()->create();
        $service = $this->makeService($bob);

        $response = $this->get(route('services.show', [
            'persona' => PersonaTest::personaOf($alice),
            'service' => $service->slug,
        ]));

        $response->assertNotFound();
    }

    public function test_a_blocked_personas_service_page_404s_to_the_public(): void
    {
        $author = User::factory()->create();
        $service = $this->makeService($author);
        $this->blockPersona($author);

        $response = $this->get(route('services.show', [
            'persona' => PersonaTest::personaOf($author),
            'service' => $service->slug,
        ]));

        $response->assertNotFound();
    }

    public function test_a_blocked_personas_service_stays_reachable_for_its_managers(): void
    {
        $author = User::factory()->create();
        $service = $this->makeService($author);
        $this->blockPersona($author);

        $response = $this->actingAs($author)
            ->get(route('services.show', [
                'persona' => PersonaTest::personaOf($author),
                'service' => $service->slug,
            ]));

        $response->assertOk();
    }

    // -----------------------------------------------------------------
    // The profile's services tab
    // -----------------------------------------------------------------

    public function test_the_services_tab_lists_the_public_services_newest_first(): void
    {
        $user = User::factory()->create();
        // Explicit timestamps: two services created in the same second
        // would tie and make the order unstable.
        $this->makeService($user, ['title' => 'Older offering', 'created_at' => now()->subDay()]);
        $this->makeService($user, ['title' => 'Newer offering']);

        $response = $this->get(route('persona.show', [
            'persona' => PersonaTest::personaOf($user),
            'tab' => 'services',
        ]));

        $response->assertOk();
        $response->assertSee('Older offering', false);
        $response->assertSee('Newer offering', false);

        // Newest first: the newer card appears EARLIER in the html.
        $this->assertLessThan(
            strpos((string) $response->getContent(), 'Older offering'),
            strpos((string) $response->getContent(), 'Newer offering'),
        );
    }

    public function test_the_service_card_shows_the_location(): void
    {
        $user = User::factory()->create();
        $this->makeService($user, ['title' => 'Remote mixing', 'location' => 'Lisbon']);
        $this->makeService($user, ['title' => 'No location', 'location' => null]);

        $response = $this->get(route('persona.show', [
            'persona' => PersonaTest::personaOf($user),
            'tab' => 'services',
        ]));

        $response->assertOk();
        $response->assertSee('data-test="service-card-location"', false);
        $response->assertSee('Lisbon');

        // The card WITHOUT a location renders no marker at all.
        $html = (string) $response->getContent();
        $this->assertSame(1, substr_count($html, 'service-card-location'));
    }

    public function test_the_services_tab_hides_drafts_from_visitors(): void
    {
        $user = User::factory()->create();
        $this->makeService($user, ['title' => 'Visible offering']);
        $this->makeService($user, ['title' => 'Hidden draft', 'is_public' => false]);

        $response = $this->get(route('persona.show', [
            'persona' => PersonaTest::personaOf($user),
            'tab' => 'services',
        ]));

        $response->assertOk();
        $response->assertSee('Visible offering', false);
        $response->assertDontSee('Hidden draft', false);
    }

    public function test_the_services_tab_shows_drafts_and_the_add_button_to_a_manager(): void
    {
        $user = User::factory()->create();
        $this->makeService($user, ['title' => 'Visible offering']);
        $this->makeService($user, ['title' => 'Manager draft', 'is_public' => false]);

        $response = $this->actingAs($user)->get(route('persona.show', [
            'persona' => PersonaTest::personaOf($user),
            'tab' => 'services',
        ]));

        $response->assertOk();
        $response->assertSee('Manager draft', false);
        $response->assertSee('services-add-button', false);
    }

    public function test_the_owner_empty_tab_has_no_quiet_line(): void
    {
        // The empty state of the OWNER's own tab is ONLY the
        // create button -- no "you haven't created anything yet".
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get(route('persona.show', [
            'persona' => PersonaTest::personaOf($user),
            'tab' => 'services',
        ]));

        $response->assertOk();
        $this->assertStringNotContainsString('No public services yet.', (string) $response->getContent());
    }

    public function test_the_visitor_empty_tab_keeps_the_quiet_line(): void
    {
        // A visitor has no create button, so a blank tab would
        // look broken: they get the quiet line.
        $user = User::factory()->create();

        $response = $this->get(route('persona.show', [
            'persona' => PersonaTest::personaOf($user),
            'tab' => 'services',
        ]));

        $response->assertOk();
        $response->assertSee('No public services yet.', false);
    }

    public function test_the_services_tab_agrees_with_the_sections_list(): void
    {
        // The routing (Profiles\Show::TABS) and the section list
        // (`App\Support\ProfileSections`) have to agree.
        $tabSlugs = array_map(
            fn (array $def): string => (string) $def['slug'],
            Show::TABS,
        );

        $this->assertSame(ProfileSections::slugs(), array_values(array_diff($tabSlugs, [''])));
    }

    // -----------------------------------------------------------------
    // The services directory + its dedicated search
    // -----------------------------------------------------------------

    public function test_the_directory_lists_public_services_only(): void
    {
        $user = User::factory()->create();
        $this->makeService($user, ['title' => 'Listed offering']);
        $this->makeService($user, ['title' => 'Unlisted draft', 'is_public' => false]);

        $response = $this->get(route('services.index'));

        $response->assertOk();
        $response->assertSee('Listed offering', false);
        $response->assertDontSee('Unlisted draft', false);
    }

    public function test_the_directory_hides_a_blocked_personas_services(): void
    {
        $author = User::factory()->create();
        $this->makeService($author, ['title' => 'Blocked offering']);
        $this->blockPersona($author);

        $response = $this->get(route('services.index'));

        $response->assertOk();
        $response->assertDontSee('Blocked offering', false);
    }

    public function test_the_directory_search_finds_a_service_by_title(): void
    {
        $user = User::factory()->create();
        $this->makeService($user, ['title' => 'Sunset Mixing Service']);

        $response = $this->get(route('services.index', ['q' => 'sunset']));

        $response->assertOk();
        $response->assertSee('Sunset Mixing Service', false);
    }

    public function test_the_directory_search_finds_a_service_by_its_body_text(): void
    {
        $user = User::factory()->create();
        $this->makeService($user, [
            'title' => 'The Quiet Package',
            'body_html' => '<p>We master for vinyl and cassettes.</p>',
        ]);

        $response = $this->get(route('services.index', ['q' => 'vinyl']));

        $response->assertOk();
        $response->assertSee('The Quiet Package', false);
    }

    public function test_the_directory_search_hides_drafts(): void
    {
        $user = User::factory()->create();
        $this->makeService($user, ['title' => 'Sunset Draft Service', 'is_public' => false]);

        // Only a PUBLIC service is indexed (see
        // `shouldBeSearchable()`); the database fallback filters
        // too, so a draft is invisible in both modes.
        $search = app(SearchEngine::class);
        $results = $search->services('sunset', 25);

        $this->assertCount(0, $results);
    }

    public function test_a_blocked_personas_service_is_not_indexed(): void
    {
        $author = User::factory()->create();
        $this->makeService($author, ['title' => 'Blocked Sunset Service']);
        $this->blockPersona($author);

        $search = app(SearchEngine::class);
        $results = $search->services('sunset', 25);

        $this->assertCount(0, $results);
    }

    public function test_the_search_engine_answers_services_queries(): void
    {
        $user = User::factory()->create();
        $this->makeService($user, ['title' => 'Sunset Mixing Service']);

        $search = app(SearchEngine::class);
        $results = $search->services('sunset', 25);

        $this->assertTrue($search->usedEngine());
        $this->assertCount(1, $results);
        $this->assertSame('Sunset Mixing Service', $results->first()?->title);
    }

    // -----------------------------------------------------------------
    // The sitemap
    // ----------------------------------------------------------------=

    public function test_the_sitemap_index_lists_the_services_part(): void
    {
        Cache::clear();

        $xml = (string) $this->get('/sitemap.xml')->getContent();

        $this->assertStringContainsString(
            '<loc>'.route('sitemap.part', ['part' => 'services-1']).'</loc>',
            $xml,
        );
    }

    public function test_the_sitemap_services_part_lists_public_services(): void
    {
        Cache::clear();

        $user = User::factory()->create();
        $public = $this->makeService($user, ['title' => 'Sitemapped offering']);

        $xml = (string) $this->get('/sitemap-services-1.xml')->getContent();

        $this->assertStringContainsString(
            route('services.show', [
                'persona' => PersonaTest::personaOf($user)->slug,
                'service' => $public->slug,
            ]),
            $xml,
        );
    }

    public function test_the_sitemap_omits_private_services_and_blocked_personas(): void
    {
        Cache::clear();

        $author = User::factory()->create();
        $draft = $this->makeService($author, ['is_public' => false]);

        $blocked = User::factory()->create();
        $blockedService = $this->makeService($blocked);
        $this->blockPersona($blocked);

        $xml = (string) $this->get('/sitemap-services-1.xml')->getContent();

        // The loc carries the slug: `/services/{slug}</loc>`.
        $this->assertStringNotContainsString('/services/'.$draft->slug.'</loc>', $xml);
        $this->assertStringNotContainsString(
            '/services/'.$blockedService->slug.'</loc>',
            $xml,
        );
    }

    // -----------------------------------------------------------------
    // The SEO metadata
    // -----------------------------------------------------------------

    public function test_the_service_page_carries_seo_metadata(): void
    {
        $user = User::factory()->create();
        $service = $this->makeService($user, [
            'title' => 'Mixing & Mastering',
            'body_html' => '<p>Two revisions included.</p>',
        ]);

        $response = $this->get(route('services.show', [
            'persona' => PersonaTest::personaOf($user),
            'service' => $service->slug,
        ]));

        $html = (string) $response->getContent();

        // The SEO title carries the offering persona. The title tag
        // is multi-line, so match its shape loosely.
        $this->assertMatchesRegularExpression(
            '/<title>\s*Mixing &amp; Mastering by [^<]+ \| Paxianism\s*<\/title>/',
            $html,
        );

        // The structured data is a schema.org Service whose
        // provider is the persona.
        $this->assertStringContainsString('"@type":"Service"', $html);
        // JSON_HEX_AMP escapes the ampersand inside the payload.
        $this->assertStringContainsString(
            '"serviceType":'.json_encode('Mixing & Mastering', JSON_HEX_AMP),
            $html,
        );
    }

    public function test_a_draft_service_page_is_noindex(): void
    {
        $author = User::factory()->create();
        $service = $this->makeService($author, ['is_public' => false]);

        $response = $this->actingAs($author)->get(route('services.show', [
            'persona' => PersonaTest::personaOf($author),
            'service' => $service->slug,
        ]));

        $response->assertOk();
        $response->assertSee('noindex, follow', false);
    }
}
