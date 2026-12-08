<?php

declare(strict_types=1);

namespace Tests\Feature\Layout;

use App\Models\Persona;
use App\Models\User;
use App\Navigation\MainMenu;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\PersonaTest;
use Tests\TestCase;

/**
 * Coverage for the ONE app header.
 *
 * The product used to have two hand-rolled header bars -- a plain
 * HTML one in `resources/views/layouts/landing.blade.php` and a
 * Flux one in `resources/views/layouts/app/header.blade.php` --
 * plus a mobile navigation drawer that mirrored the in-app nav a
 * third time. They drifted apart: the landing bar had a Library
 * link, the in-app bar had a Library dropdown, and only one of
 * them had a working search box.
 *
 * There is now a single component,
 * `resources/views/components/app-header.blade.php`, rendered by
 * both layouts. It shows the most-used destinations in the bar and
 * moves the long tail into a "More" popup.
 *
 * These tests pin that contract:
 *   - one header, on every layout,
 *   - solid (opaque) and sticky,
 *   - primary items in the bar, overflow items in the popup,
 *   - guest and authed variants,
 *   - no duplicated navigation surface.
 */
class AppHeaderTest extends TestCase
{
    use RefreshDatabase;

    public function test_both_layouts_render_the_same_header_component(): void
    {
        $user = User::factory()->create();

        // The public landing layout.
        $landing = $this->get(route('stream.index'));
        $landing->assertOk();

        // The in-app layout (the team-scoped dashboard).
        $inApp = $this->actingAs($user)->get(route('dashboard'));
        $inApp->assertOk();

        foreach (['landing' => $landing, 'in-app' => $inApp] as $name => $response) {
            $html = (string) $response->getContent();

            $this->assertStringContainsString(
                'data-test="app-header"',
                $html,
                "The {$name} layout must render the shared app-header component.",
            );

            // The header must NOT be hand-rolled per layout any
            // more -- there is exactly one of them per page.
            $this->assertSame(
                1,
                substr_count($html, 'data-test="app-header"'),
                "The {$name} layout must render exactly one header.",
            );
        }
    }

    public function test_header_is_solid_and_sticky(): void
    {
        $html = (string) $this->get(route('stream.index'))->assertOk()->getContent();

        $header = $this->headerHtml($html);

        $this->assertStringContainsString(
            'sticky top-0',
            $header,
            'The header must be sticky so the navigation stays reachable on long pages.',
        );

        // "Solid" means an opaque background -- the old landing
        // header used `bg-white/95 backdrop-blur`, which let page
        // content bleed through as the user scrolled.
        $this->assertStringNotContainsString(
            'backdrop-blur',
            $header,
            'The header must be solid (opaque), not translucent with a backdrop blur.',
        );
        $this->assertStringNotContainsString(
            'bg-white/95',
            $header,
            'The header background must be fully opaque.',
        );
        $this->assertStringContainsString(
            'bg-white',
            $header,
            'The header must have an opaque background.',
        );
    }

    public function test_header_declares_its_flux_grid_area(): void
    {
        // Flux turns any element with a direct `flux:main` child
        // into a CSS grid with named areas. The in-app layout
        // renders a `flux:main`, so the BODY becomes that grid.
        // A grid item that does not declare an area is
        // auto-placed, which pushed the header into the sidebar
        // column and squeezed the page content to the right.
        $html = $this->headerHtml(
            (string) $this->get(route('stream.index'))->assertOk()->getContent(),
        );

        $this->assertStringContainsString(
            '[grid-area:header]',
            $html,
            'The header must declare grid-area:header so it lands on the top row of the Flux body grid.',
        );
    }

    public function test_primary_destinations_are_in_the_bar_and_the_rest_are_in_the_popup(): void
    {
        $user = User::factory()->create();

        $html = (string) $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->getContent();

        foreach (MainMenu::primaryItems() as $item) {
            if (! MainMenu::isVisibleTo($item, true)) {
                // A GUEST-only destination (the About page) must
                // NOT be in the bar of a signed-in user -- it lives
                // in the "More" popup for them.
                $this->assertStringNotContainsString(
                    'data-test="header-nav-'.$item['key'].'"',
                    $html,
                    "Guest-only destination '{$item['key']}' must not be visible in the header bar of a signed-in user.",
                );

                continue;
            }

            $this->assertStringContainsString(
                'data-test="header-nav-'.$item['key'].'"',
                $html,
                "Primary destination '{$item['key']}' must be visible in the header bar.",
            );
        }

        foreach (MainMenu::overflowItems() as $item) {
            $marker = empty($item['children'])
                ? 'data-test="overflow-'.$item['key'].'"'
                : 'data-test="overflow-'.$item['key'].'-heading"';

            $this->assertStringContainsString(
                $marker,
                $html,
                "Overflow destination '{$item['key']}' must live in the header's More popup.",
            );
        }

        // The popup itself must be reachable.
        $this->assertStringContainsString(
            'data-test="header-overflow-trigger"',
            $html,
            'The header must expose the trigger that opens the More popup.',
        );
    }

    public function test_overflow_destinations_are_not_in_the_bar(): void
    {
        $user = User::factory()->create();

        $html = (string) $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->getContent();

        // The bar's primary nav must not carry the long tail.
        $nav = $this->primaryNavHtml($html);

        foreach (MainMenu::overflowItems() as $item) {
            $this->assertStringNotContainsString(
                'data-test="header-nav-'.$item['key'].'"',
                $nav,
                "Overflow destination '{$item['key']}' must not be duplicated into the header bar.",
            );
        }
    }

    public function test_guests_get_the_auth_actions_and_no_popup(): void
    {
        $html = (string) $this->get(route('stream.index'))->assertOk()->getContent();

        // ONE "Account" button; it opens the existing auth modal
        // through the delegated `data-auth-required` listener, so it
        // carries the attribute and no href of its own.
        $this->assertStringContainsString('data-test="header-account-button"', $html);
        $this->assertStringContainsString('data-auth-required', $html);
        $this->assertStringNotContainsString('data-test="header-login-link"', $html);
        $this->assertStringNotContainsString('data-test="header-register-link"', $html);

        // No account menu for a guest -- there is nothing in it
        // to show.
        $this->assertStringNotContainsString(
            'data-test="header-overflow-trigger"',
            $html,
            'Guests must not get the account / More popup.',
        );
    }

    public function test_authed_users_get_the_popup_and_not_the_inline_auth_actions(): void
    {
        $user = User::factory()->create();

        $html = (string) $this->actingAs($user)
            ->get(route('stream.index'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('data-test="header-overflow-trigger"', $html);
        $this->assertStringNotContainsString('data-test="header-account-button"', $html);
        $this->assertStringNotContainsString('data-test="header-login-link"', $html);
        $this->assertStringNotContainsString('data-test="header-register-link"', $html);
    }

    public function test_the_popup_carries_the_account_actions(): void
    {
        $user = User::factory()->create();

        $html = (string) $this->actingAs($user)
            ->get(route('stream.index'))
            ->assertOk()
            ->getContent();

        foreach (['overflow-profile', 'overflow-settings', 'logout-button'] as $marker) {
            $this->assertStringContainsString(
                'data-test="'.$marker.'"',
                $html,
                "The More popup must carry the '{$marker}' entry.",
            );
        }

        // Notifications moved to their own bell in the bar.
        $this->assertStringNotContainsString(
            'data-test="overflow-notifications"',
            $html,
            'Notifications live in the header bar now, not in the More popup.',
        );

        $this->assertStringContainsString(
            'data-test="notifications-bell"',
            $html,
            'The header bar must carry the notifications bell.',
        );
    }

    public function test_the_notifications_bell_is_hidden_from_guests(): void
    {
        $html = (string) $this->get(route('stream.index'))->assertOk()->getContent();

        $this->assertStringNotContainsString('data-test="notifications-bell"', $html);
    }

    public function test_the_bar_carries_the_active_persona_profile_link(): void
    {
        // The account's own public page sits in the bar (on the
        // left), next to the other destinations: it is a first
        // class page, not a thing buried in the account popup.
        $user = User::factory()->create(['username' => 'ikram']);
        $persona = PersonaTest::personaOf($user);

        $html = (string) $this->actingAs($user)
            ->get(route('stream.index'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('data-test="header-nav-persona"', $html);

        $this->assertStringContainsString(
            'href="'.route('persona.show', ['persona' => $persona]).'"',
            $html,
            'The bar must link to the profile of the persona the account is acting as.',
        );

        // The bar shows the label ("Profile"), and the tooltip
        // names the persona the link points at.
        $this->assertStringContainsString('>Profile<', $html);

        $this->assertStringContainsString(
            'title="'.__('View :persona', ['persona' => $persona->name]).'"',
            $html,
            'The persona entry must name the persona it points at.',
        );
    }

    public function test_the_persona_link_follows_the_persona_the_account_acts_as(): void
    {
        $user = User::factory()->create(['username' => 'ikram']);
        $other = Persona::factory()->forUser($user)->create([
            'name' => 'Midnight Drive',
            'slug' => 'midnight-drive',
        ]);

        $this->actingAs($user);
        PersonaTest::actAs($user, $other);

        $html = (string) $this->get(route('stream.index'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString(
            'href="'.route('persona.show', ['persona' => $other]).'"',
            $html,
        );

        $this->assertStringNotContainsString(
            'href="'.route('persona.show', ['persona' => PersonaTest::personaOf($user)]).'"',
            $html,
            'The bar must link to the persona the account is acting as, not to the default one.',
        );
    }

    public function test_a_guest_has_no_persona_link_in_the_bar(): void
    {
        $html = (string) $this->get(route('stream.index'))->assertOk()->getContent();

        $this->assertStringNotContainsString('data-test="header-nav-persona"', $html);
    }

    public function test_the_search_button_opens_the_quick_search_modal(): void
    {
        $html = (string) $this->get(route('stream.index'))->assertOk()->getContent();

        // ONE search button (with a tooltip -- it is icon-only)
        // opens the quick-search modal; the results render IN the
        // modal, so the header carries no GET form any more.
        $this->assertStringContainsString('data-test="header-search-button"', $html);
        $this->assertStringContainsString('title="Search"', $html);
        $this->assertStringContainsString('data-test="search-modal-input"', $html);
        $this->assertStringNotContainsString('data-test="header-search-link"', $html);
    }

    public function test_the_mobile_header_icons_are_thirty_percent_bigger(): void
    {
        // Below `lg` the labels disappear and the icons ARE the
        // buttons -- so they are drawn 30% bigger there: a 16px
        // glyph (nav items, Account) becomes 1.3rem, a 20px glyph
        // (search, megaphone, bell, messages) becomes 1.625rem.
        // From `lg` up the labelled row keeps the quiet sizes.
        $user = User::factory()->create();

        $html = (string) $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('size-[1.3rem] lg:size-4', $html);
        $this->assertStringContainsString('size-[1.625rem] lg:size-5', $html);
    }

    public function test_there_is_no_second_navigation_drawer(): void
    {
        // The mobile drawer used to mirror the whole nav a second
        // time. It is gone -- the bar carries the primary
        // destinations (as icons on narrow screens) and the popup
        // carries the rest, so every destination is rendered
        // exactly once.
        $user = User::factory()->create();

        $html = (string) $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->getContent();

        $this->assertStringNotContainsString(
            'data-flux-sidebar-toggle',
            $html,
            'The mobile navigation drawer must not come back -- the header is the single navigation surface.',
        );

        $this->assertFileDoesNotExist(
            base_path('resources/views/layouts/app/sidebar.blade.php'),
            'The mobile navigation drawer must not come back -- the header is the single navigation surface.',
        );

        foreach (MainMenu::appItems() as $item) {
            if (! empty($item['children'])) {
                continue;
            }

            if (! MainMenu::isVisibleTo($item, true)) {
                // Not for signed-in users (the About page's bar
                // entry is for guests) -- it is not rendered at
                // all here.
                continue;
            }

            // The marker follows the item's PLACEMENT: the bar
            // renders `header-nav-{key}`, the popup
            // `overflow-{key}`.
            $marker = ($item['placement'] ?? MainMenu::PLACEMENT_PRIMARY) === MainMenu::PLACEMENT_OVERFLOW
                ? 'data-test="overflow-'.$item['key'].'"'
                : 'data-test="header-nav-'.$item['key'].'"';

            $this->assertSame(
                1,
                substr_count($html, $marker),
                "Destination '{$item['key']}' must be rendered exactly once across the whole page.",
            );
        }
    }

    /**
     * Slice the rendered HTML down to the header element.
     *
     * The `data-test` attribute sits at the END of the opening
     * tag, so the slice has to start at the `<header` itself --
     * otherwise the classes (which come first) are cut off.
     */
    private function headerHtml(string $html): string
    {
        $start = strpos($html, 'data-test="app-header"');
        if ($start === false) {
            return '';
        }

        $open = strrpos(substr($html, 0, $start), '<header');
        if ($open === false) {
            return '';
        }

        $end = strpos($html, '</header>', $start);
        if ($end === false) {
            return substr($html, $open);
        }

        return substr($html, $open, $end - $open);
    }

    /**
     * Slice the rendered HTML down to the header's primary nav.
     */
    private function primaryNavHtml(string $html): string
    {
        $start = strpos($html, 'data-test="landing-header-nav"');
        if ($start === false) {
            return '';
        }

        $open = strrpos(substr($html, 0, $start), '<nav');
        if ($open === false) {
            return '';
        }

        $end = strpos($html, '</nav>', $start);
        if ($end === false) {
            return substr($html, $open);
        }

        return substr($html, $open, $end - $open);
    }
}
