<?php

declare(strict_types=1);

namespace Tests\Feature\Layout;

use App\Models\User;
use App\Navigation\MainMenu;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * End-to-end coverage for the in-app menu consolidation.
 *
 * The desktop top navbar and the mobile sidebar in
 * resources/views/layouts/app/header.blade.php used to declare
 * the same items twice. They now iterate
 * App\Navigation\MainMenu::appItems() -- one spec, two render
 * paths. These tests hit a real page (authed + verified, so
 * the header renders both surfaces) and assert the HTML
 * contains the expected menu entries on BOTH the desktop and
 * the mobile sides.
 *
 * If a future refactor breaks the render path (e.g. moves
 * an item out of the spec, or introduces a new render-time
 * branch that the spec doesn't cover), one of these tests
 * fails in CI.
 */
class MainMenuRenderTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_route_renders_every_main_menu_item_in_both_surfaces(): void
    {
        // The dashboard route lives behind {current_team} and
        // requires a team. The User factory auto-creates a
        // personal team on registration (see App\Models\User::
        // boot), so $user->currentTeam is populated.
        //
        // There is now ONE header surface, not two. The bar
        // carries the `primary` items and the overflow popup
        // carries the rest, so every item renders EXACTLY once --
        // there is no duplicate mobile drawer to keep in sync.
        $user = User::factory()->create();
        $team = $user->currentTeam;

        $response = $this->actingAs($user)
            ->get(route('dashboard'));

        $response->assertOk();
        $html = (string) $response->getContent();

        foreach (MainMenu::primaryItems() as $item) {
            if (! MainMenu::isVisibleTo($item, true)) {
                // The About page's bar entry is for GUESTS; a
                // signed-in user finds it in the "More" popup.
                $this->assertStringNotContainsString(
                    'data-test="header-nav-'.$item['key'].'"',
                    $html,
                    "Guest-only primary item '{$item['key']}' must not render in the header bar of a signed-in user.",
                );

                continue;
            }

            $this->assertStringContainsString(
                'data-test="header-nav-'.$item['key'].'"',
                $html,
                "Primary item '{$item['key']}' ({$item['label']}) must render in the header bar.",
            );
        }

        foreach (MainMenu::overflowItems() as $item) {
            // An item with children renders as a group heading
            // plus one entry per child; a leaf renders as a single
            // menu entry.
            $marker = empty($item['children'])
                ? 'data-test="overflow-'.$item['key'].'"'
                : 'data-test="overflow-'.$item['key'].'-heading"';

            $this->assertStringContainsString(
                $marker,
                $html,
                "Overflow item '{$item['key']}' ({$item['label']}) must render in the header's More popup.",
            );
        }

        // The Library group and its three children live in the
        // popup.
        $library = MainMenu::find('library');
        $this->assertNotNull($library);
        foreach ($library['children'] as $child) {
            $this->assertStringContainsString(
                'data-test="overflow-'.$child['key'].'"',
                $html,
                "Library child '{$child['key']}' ({$child['label']}) must render in the header's More popup.",
            );
        }

        // And nothing renders twice: there is a single header,
        // not a bar plus a mirrored drawer. The marker follows the
        // item's PLACEMENT -- the bar renders `header-nav-{key}`,
        // the popup `overflow-{key}` -- so an item that moved from
        // one surface to the other is still counted exactly once.
        foreach (MainMenu::appItems() as $item) {
            if (! empty($item['children'])) {
                continue;
            }

            if (! MainMenu::isVisibleTo($item, true)) {
                continue;
            }

            $marker = ($item['placement'] ?? MainMenu::PLACEMENT_PRIMARY) === MainMenu::PLACEMENT_OVERFLOW
                ? 'data-test="overflow-'.$item['key'].'"'
                : 'data-test="header-nav-'.$item['key'].'"';

            $this->assertSame(
                1,
                substr_count($html, $marker),
                "Menu item '{$item['key']}' must render exactly once in the header.",
            );
        }
    }

    public function test_upload_page_renders_the_same_menu_items_as_dashboard(): void
    {
        // The menu is layout-driven, not page-driven. Any
        // authed page that uses layouts/app should render
        // exactly the same items. Hit /upload and assert the
        // same set of labels appears (with at least the same
        // per-item count -- one desktop, one mobile).
        $user = User::factory()->create();

        $response = $this->actingAs($user)
            ->get(route('tracks.upload'));

        $response->assertOk();
        $html = (string) $response->getContent();

        foreach (MainMenu::appItems() as $item) {
            $this->assertGreaterThanOrEqual(
                1,
                substr_count($html, $item['label']),
                "Menu item '{$item['key']}' ({$item['label']}) should appear in the upload page header.",
            );
        }
    }

    public function test_repository_and_documentation_items_are_not_in_the_header(): void
    {
        // The Repository and Documentation entries were
        // removed from the MainMenu spec (the in-app
        // SoundCloud MVP doesn't need external links to
        // the upstream starter kit / Laravel docs). The
        // inverse of the previous test (which pinned
        // their presence with target="_blank"): the
        // labels must not appear in the rendered header
        // and the target="_blank" attribute that the
        // external renderer produced must be absent too
        // (so a future spec that re-adds an external
        // item is forced to update this test and
        // consciously re-introduce the new-tab
        // behaviour).
        $user = User::factory()->create();
        $team = $user->currentTeam;

        $response = $this->actingAs($user)
            ->get(route('dashboard'));

        $response->assertOk();
        $html = (string) $response->getContent();

        $this->assertStringNotContainsString(
            '>Repository<',
            $html,
            'The Repository item should not appear in the rendered header.',
        );
        $this->assertStringNotContainsString(
            '>Documentation<',
            $html,
            'The Documentation item should not appear in the rendered header.',
        );
        // The only `target="_blank"` that the header
        // ever produced came from the external item
        // branch. With those items gone, no
        // target="_blank" should appear in the header
        // at all. (We don't assert against the whole
        // HTML because a future flux component might
        // legitimately use target="_blank" for, e.g., a
        // help popover -- but right now nothing does.)
        $navbarItemTarget = substr_count(
            $this->headerSection($html),
            'target="_blank"',
        );
        $this->assertSame(
            0,
            $navbarItemTarget,
            'No menu item in the header should render with target="_blank" after Repository/Documentation were removed.',
        );
    }

    /**
     * Slice the rendered HTML down to the header element so
     * the target="_blank" check doesn't accidentally count
     * one elsewhere on the page.
     */
    private function headerSection(string $html): string
    {
        $start = strpos($html, 'data-test="app-header"');
        if ($start === false) {
            return '';
        }

        $end = strpos($html, '</header>', $start);
        if ($end === false) {
            return substr($html, $start);
        }

        return substr($html, $start, $end - $start);
    }

    public function test_desktop_navbar_labels_render_inside_data_content_divs(): void
    {
        // Regression: the Flux `navbar.item` and `sidebar.item`
        // stubs read the LABEL from the slot, not from a
        // `:label` prop. An earlier refactor passed the label
        // as `:label="__($item['label'])"`, which Blade happily
        // turned into `label="..."` on the rendered <a> -- the
        // label was never visible to the user (the Flux
        // component didn't render it), and worse, the
        // `@if/@else/@endif` that conditionally set
        // `target="_blank"` vs `wire:navigate` was inside the
        // opening tag where Blade does NOT process directives,
        // so the literal `@if ... @endif` text leaked into the
        // HTML attribute bag as garbage (`@if=""`,
        // `empty="empty"`, `target="_blank" @else=@else ...`).
        //
        // The header no longer uses the Flux navbar stubs --
        // it renders plain <a> elements -- but the failure mode
        // is unchanged, so the contract is pinned the same way:
        // every label must appear as visible TEXT, and no
        // Blade directive may leak into an attribute bag.
        $user = User::factory()->create();
        $team = $user->currentTeam;

        $response = $this->actingAs($user)
            ->get(route('dashboard'));

        $response->assertOk();
        $html = (string) $response->getContent();

        foreach (MainMenu::appItems() as $item) {
            if (! empty($item['children'])) {
                continue;
            }
            $this->assertStringContainsString(
                $item['label'],
                $html,
                "Menu item '{$item['key']}' ({$item['label']}) must render as visible text.",
            );
        }

        // And the Blade-directive-leak strings from the
        // broken version must be gone.
        $this->assertStringNotContainsString(
            '@if=',
            $html,
            'Rendered menu HTML must not contain the literal "@if=" attribute that Blade leaks when @if/@endif is used inside an HTML attribute.',
        );
        $this->assertStringNotContainsString(
            '@else=',
            $html,
            'Rendered menu HTML must not contain the literal "@else=" attribute.',
        );
        $this->assertStringNotContainsString(
            '@endif=',
            $html,
            'Rendered menu HTML must not contain the literal "@endif=" attribute.',
        );

        // The leaked variable-name-as-attribute marker:
        // before the fix, the broken `empty($item['children'])
        // && empty($item['route'])` expression rendered as
        // `empty="empty" item="item" external="external"` on
        // the <a> tag.
        $this->assertStringNotContainsString(
            ' empty="empty" item="item" external="external"',
            $html,
            'Rendered menu HTML must not leak Blade expression variable names as HTML attributes.',
        );
    }
}
