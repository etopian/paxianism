<?php

declare(strict_types=1);

namespace Tests\Feature\Layout;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The public "Features" page (`/features`).
 *
 * The MARKETING page of the platform: what Paxianism does, shown
 * with real screenshots of the app. It has to be readable by a
 * GUEST (a visitor who is deciding whether to join) and it has to
 * be reachable from the header: for a guest it is an entry in the
 * bar, for a signed-in user it moves into the "More" popup --
 * exactly the contract the About and Install pages follow.
 *
 * The same copy -- with the same screenshots -- lives in
 * `docs/FEATURES.md` in the repository root.
 */
class FeaturesPageTest extends TestCase
{
    // The test creates accounts (the signed-in variants), and the
    // base TestCase does NOT reset the database.
    use RefreshDatabase;

    public function test_a_guest_can_read_the_features_page(): void
    {
        $this->get(route('features.show'))
            ->assertOk()
            ->assertSee('Everything a musician needs to share their sound')
            ->assertSee('The platform, feature by feature');
    }

    public function test_the_page_carries_the_feature_sections(): void
    {
        $this->get(route('features.show'))
            ->assertOk()
            ->assertSee('At a glance')
            ->assertSee('Curation, not a feed')
            ->assertSee('A page for every track')
            ->assertSee('A player that follows you')
            ->assertSee('Albums are releases. Playlists are curation.')
            ->assertSee('Know your audience. Not their names.')
            ->assertSee('Upload once. Everything else is done for you.')
            ->assertSee('Made for the phone in your pocket')
            ->assertSee('Try it for yourself');
    }

    public function test_the_page_explains_the_no_algorithms_promise(): void
    {
        // The promise is the platform's differentiator; the
        // wording must agree with the About page's contract.
        $this->get(route('features.show'))
            ->assertOk()
            ->assertSee('Discovery without algorithms')
            ->assertDontSee('recommended for you', false);
    }

    public function test_the_page_shows_the_real_screenshots(): void
    {
        $html = (string) $this->get(route('features.show'))->getContent();

        // A selection of the shots the page is built from; every
        // one of them must exist as a real file, too (the page
        // must not ship an alt and a broken image).
        foreach ([
            'images/features/hero.png',
            'images/features/trending-albums.png',
            'images/features/track-page.png',
            'images/features/track-page-dark.png',
            'images/features/player.png',
            'images/features/queue-panel.png',
            'images/features/upload.png',
            'images/features/track-stats.png',
            'images/features/communities.png',
            'images/features/mobile-track.png',
        ] as $shot) {
            $this->assertStringContainsString($shot, $html);
            $this->assertFileExists(public_path($shot));
        }
    }

    public function test_the_screenshots_lazy_load_with_dimensions(): void
    {
        $html = (string) $this->get(route('features.show'))->getContent();

        // The page carries ~30 screenshots: every one of them
        // lazy-loads, and the intrinsic size travels with the tag
        // so the layout does not shift while they arrive.
        $this->assertStringContainsString('loading="lazy"', $html);
        $this->assertStringContainsString('decoding="async"', $html);
        $this->assertStringContainsString('width="1240"', $html);
    }

    public function test_the_page_renders_on_the_landing_layout(): void
    {
        $response = $this->get(route('features.show'));

        $response->assertOk();

        // The landing layout carries the public header (and NOT the
        // in-app sidebar).
        $response->assertSee('data-test="app-header"', false);
        $response->assertDontSee('data-test="admin-sidebar"', false);
    }

    public function test_a_guest_gets_the_join_calls_to_action(): void
    {
        $this->get(route('features.show'))
            ->assertOk()
            ->assertSee('data-test="features-cta-join"', false)
            ->assertSee('data-test="features-join-register"', false)
            ->assertDontSee('data-test="features-cta-upload"', false);
    }

    public function test_a_signed_in_user_gets_the_upload_call_to_action(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('features.show'))
            ->assertOk()
            ->assertSee('data-test="features-cta-upload"', false)
            ->assertSee('data-test="features-join-upload"', false)
            ->assertDontSee('data-test="features-cta-join"', false)
            ->assertDontSee('data-test="features-join-register"', false);
    }

    public function test_the_header_links_to_the_features_page_for_a_guest(): void
    {
        $this->get(route('features.show'))
            ->assertOk()
            ->assertSee('data-test="header-nav-features"', false)
            ->assertSee(route('features.show'), false);
    }

    public function test_a_signed_in_user_finds_the_features_page_in_the_overflow_menu(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('features.show'))
            ->assertOk()
            ->assertSee('data-test="overflow-features.account"', false)
            ->assertDontSee('data-test="header-nav-features"', false);
    }

    public function test_the_page_carries_seo_metadata(): void
    {
        $response = $this->get(route('features.show'));

        $response->assertOk();

        // The head partial renders the <title> multi-line, so the
        // title text is asserted on its own (the same shape the
        // services and profile tests use).
        $this->assertMatchesRegularExpression(
            '/<title>\s*Features \| Paxianism\s*<\/title>/',
            (string) $response->getContent(),
        );
        $response->assertSee('rel="canonical"', false);
        $response->assertSee(route('features.show'), false);
    }

    public function test_the_sitemap_lists_the_features_page(): void
    {
        $this->get(route('sitemap.part', ['part' => 'static']))
            ->assertOk()
            ->assertSee(route('features.show'), false);
    }
}
