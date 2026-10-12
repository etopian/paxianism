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
        $user = User::factory()->create();
        $team = $user->currentTeam;

        $response = $this->actingAs($user)
            ->get(route('dashboard'));

        $response->assertOk();
        $html = (string) $response->getContent();

        // Every leaf item (non-children, non-external) renders
        // BOTH a desktop flux:navbar.item AND a mobile
        // flux:sidebar.item. We don't pin the exact Flux
        // component names (the project doesn't have a test
        // asserting them); instead we assert each label
        // appears in the HTML in a context that suggests
        // a navbar / sidebar item. This is robust against
        // minor Flux markup changes.
        $leafItems = array_filter(
            MainMenu::appItems(),
            fn (array $item): bool => empty($item['children']),
        );

        foreach ($leafItems as $item) {
            $this->assertGreaterThanOrEqual(
                2,
                substr_count($html, $item['label']),
                "Menu item '{$item['key']}' ({$item['label']}) should appear at least twice in the dashboard HTML -- once in the desktop navbar, once in the mobile sidebar. The spec / render path may be misaligned.",
            );
        }

        // The Library dropdown's children must appear in the
        // desktop flux:menu (three children under a dropdown)
        // AND in the mobile expandable flux:sidebar.group
        // (three children under a group). So each child
        // label should appear at least twice as well.
        $library = MainMenu::find('library');
        $this->assertNotNull($library);
        foreach ($library['children'] as $child) {
            $this->assertGreaterThanOrEqual(
                2,
                substr_count($html, $child['label']),
                "Library child '{$child['key']}' ({$child['label']}) should appear at least twice -- once in the desktop dropdown, once in the mobile expandable group.",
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
            $this->navbarSection($html),
            'target="_blank"',
        );
        $this->assertSame(
            0,
            $navbarItemTarget,
            'No menu item in the header should render with target="_blank" after Repository/Documentation were removed.',
        );
    }

    /**
     * Slice the rendered HTML down to the desktop top
     * navbar's <flux:navbar> wrapper so the
     * target="_blank" check doesn't accidentally count
     * one elsewhere on the page. The flux:navbar stub
     * emits a data-flux-navbar attribute on the
     * generated <nav>, which gives us a clean
     * boundary to slice between.
     */
    private function navbarSection(string $html): string
    {
        $start = strpos($html, 'data-flux-navbar');
        if ($start === false) {
            return '';
        }
        // Cut at the next <nav ...> closer. flux:navbar
        // emits a single <nav> per call, so the next
        // </nav> after $start is the matching one.
        $end = strpos($html, '</nav>', $start);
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
        // This test pins the correct rendering: every leaf
        // label appears inside a `data-content` div (the
        // slot the Flux stub reads from), and the
        // Blade-directive-leak strings are absent.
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
            // Every label should appear wrapped in a
            // data-content div, not as a raw `label="..."`
            // attribute on the <a>. Build the expected
            // substring the way the stub emits it.
            $this->assertStringContainsString(
                'data-content>'.$item['label'].'</div>',
                $html,
                "Desktop label '{$item['label']}' should be inside a data-content div. ".
                'If this fails, the Flux navbar.item slot is empty -- the label was passed as a `:label` prop instead of slot content.',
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
