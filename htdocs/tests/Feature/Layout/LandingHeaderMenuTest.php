<?php

declare(strict_types=1);

namespace Tests\Feature\Layout;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Coverage for the public-facing landing header
 * (`resources/views/layouts/landing.blade.php`).
 *
 * The landing header is a SEPARATE surface from the
 * in-app `layouts/app/header.blade.php`:
 *
 *  - The in-app header iterates
 *    `App\Navigation\MainMenu::appItems()` (one spec,
 *    two render paths -- desktop navbar + mobile
 *    sidebar). Adding a new item to the in-app menu
 *    is covered by `MainMenuTest` +
 *    `MainMenuRenderTest`.
 *
 *  - The landing header is hand-rolled HTML; each
 *    link is a separate `<a>` element. It does not
 *    share the MainMenu spec, by design (the landing
 *    page has its own UX track -- guest-vs-authed,
 *    search form, notifications, logout, etc.).
 *    Coverage for the landing header therefore has
 *    to live in its own file.
 *
 * These tests pin the public surface of the landing
 * header so a future refactor that drops a link (or
 * accidentally moves it inside an auth-only branch)
 * is caught in CI.
 */
class LandingHeaderMenuTest extends TestCase
{
    use RefreshDatabase;

    public function test_authed_user_sees_a_communities_link_pointing_at_the_discover_route(): void
    {
        // The Communities entry is the newest top-level
        // link on the landing header (added so signed-in
        // users can jump to /communities in one click
        // instead of having to type the URL). Pin the
        // exact href so a typo in the route name or a
        // misnamed route (e.g. `communities.discover`
        // vs `community.discover`) fails the test.
        $user = User::factory()->create();

        $response = $this->actingAs($user)
            ->get(route('stream.index'));

        $response->assertOk();
        $html = (string) $response->getContent();

        $expected = route('communities.discover');

        $this->assertGreaterThanOrEqual(
            1,
            substr_count($html, $expected),
            "Landing header should contain a link to {$expected} so signed-in users can reach the Communities page in one click.",
        );

        // The link must be in the <a href="..."> form,
        // not just somewhere in a JSON payload or a
        // hidden form. We pin the surrounding markup
        // to catch a regression where the href is set
        // on the wrong element (e.g. on a <button>
        // instead of an <a>).
        $this->assertStringContainsString(
            'href="'.$expected.'"',
            $html,
            "Expected an <a href=\"{$expected}\"> in the landing header.",
        );

        // The link should be visible to the user, not
        // hidden behind a CSS class that takes it off-
        // screen. The data-test marker is the selector
        // the project uses for end-to-end tests; the
        // presence of the data attribute confirms the
        // link is in the header's primary nav.
        //
        // There is now ONE header for every layout, so
        // the marker is the same for guests and for
        // signed-in users -- the Communities entry is a
        // primary destination, visible either way.
        $this->assertStringContainsString(
            'data-test="header-nav-communities"',
            $html,
            'The header should include the data-test="header-nav-communities" marker.',
        );
    }

    public function test_guest_sees_a_communities_link_too(): void
    {
        // The discover page is public -- guests can
        // browse communities without an account.
        // The landing header should still surface
        // the link in the @else (guest) branch.
        // Without this, a guest landing on the
        // homepage would have no path to the
        // communities feature short of manually
        // typing /communities in the address bar.
        $response = $this->get(route('stream.index'));

        $response->assertOk();
        $html = (string) $response->getContent();

        $expected = route('communities.discover');

        $this->assertStringContainsString(
            'href="'.$expected.'"',
            $html,
            "Guests should also see a link to {$expected} in the landing header.",
        );

        $this->assertStringContainsString(
            'data-test="header-nav-communities"',
            $html,
            'The header should include the data-test="header-nav-communities" marker for guests too.',
        );
    }

    public function test_communities_link_uses_wire_navigate_for_spa_transitions(): void
    {
        // The other nav links in the landing header
        // (Stream, Library, Upload) all use
        // `wire:navigate` so the page transition
        // is a Livewire SPA-style swap rather than
        // a full reload. The Communities link
        // should follow the same pattern -- a full
        // page reload on every nav click would be a
        // regression.
        $user = User::factory()->create();

        $response = $this->actingAs($user)
            ->get(route('stream.index'));

        $response->assertOk();
        $html = (string) $response->getContent();

        $expected = route('communities.discover');

        // Find the <a> tag with the expected href and
        // confirm it also has wire:navigate. We do a
        // substring search for the href followed by
        // wire:navigate within a reasonable window
        // (a single <a> opening tag, so a few hundred
        // characters is generous).
        $pos = strpos($html, 'href="'.$expected.'"');
        $this->assertNotFalse($pos, 'Expected the href to appear in the HTML.');

        $window = substr($html, $pos, 600);

        $this->assertStringContainsString(
            'wire:navigate',
            $window,
            'Communities link should use wire:navigate for SPA-style page transitions, matching the other nav links.',
        );
    }
}
