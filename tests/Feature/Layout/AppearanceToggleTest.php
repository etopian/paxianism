<?php

declare(strict_types=1);

namespace Tests\Feature\Layout;

use App\Models\User;
use Tests\TestCase;

/**
 * Pins the dark / light mode toggle on the landing
 * layout header.
 *
 * The user said: "add a dark/light mode toggle on
 * the header of the frontend like
 * http://127.0.0.1:8000/."
 *
 * The toggle is rendered on EVERY page that uses
 * `resources/views/layouts/landing.blade.php` (the
 * stream, profile, search, tag, track, article, and
 * playlist detail pages). The home page is the
 * representative sample for the suite; the assertion
 * is on the rendered HTML, so the test catches the
 * toggle no matter which Livewire component the
 * user lands on.
 */
class AppearanceToggleTest extends TestCase
{
    /**
     * Extract the appearance toggle button's HTML
     * from the response.
     *
     * The button's x-data attribute contains `> `
     * characters (the arrow in `() =>` and the
     * closing `>` of object literal values
     * followed by attribute terminators), so a
     * naive `<button[^>]*...` regex stops mid-
     * attribute. We use a non-greedy DOTALL match
     * that anchors on both the opening `<button`
     * and the literal data-test string, with no
     * `[^>]*` constraint.
     */
    private function extractToggle(string $html): string
    {
        $pattern = '/<button\b.*?data-test="appearance-toggle".*?<\/button>/s';
        preg_match($pattern, $html, $matches);

        $this->assertNotEmpty(
            $matches,
            'Could not locate the appearance toggle button (data-test="appearance-toggle") in the rendered HTML',
        );

        return $matches[0];
    }

    public function test_landing_header_renders_an_appearance_toggle_button(): void
    {
        $this->get(route('home'))
            ->assertOk()
            ->assertSee('data-test="appearance-toggle"', false);
    }

    public function test_toggle_button_toggles_the_html_dark_class_directly_on_click(): void
    {
        // The click handler is the contract.
        // Earlier implementations tried to
        // route the click through the Flux
        // reactive system (either via
        // `Flux.applyAppearance(...)` which
        // throws because the function no
        // longer exists on `window.Flux` after
        // `alpine:init`, or via
        // `Flux.appearance = 'dark' | 'light'`
        // which silently did nothing because
        // the Alpine effect registered by the
        // Flux library doesn't fire reliably
        // for assignments from click handlers).
        //
        // The fix: toggle the `dark` class
        // on <html> directly. This is exactly
        // what the original `applyAppearance`
        // function does, and it bypasses the
        // reactive system entirely. We assert
        // the click handler calls
        // `classList.toggle('dark')` so a
        // future refactor that re-introduces
        // a broken Flux call fails in CI.
        $html = $this->get(route('home'))->assertOk()->getContent();
        $toggleHtml = $this->extractToggle($html);

        $this->assertStringContainsString(
            "classList.toggle('dark')",
            $toggleHtml,
            'Appearance toggle must call classList.toggle(\'dark\') on document.documentElement so the click always takes effect (the Flux reactive routing is unreliable)',
        );
    }

    public function test_toggle_button_writes_flux_appearance_to_localstorage(): void
    {
        // The click handler must also write
        // the new mode to localStorage so the
        // choice survives a page reload (the
        // inline @fluxAppearance script reads
        // `localStorage.getItem('flux.appearance')`
        // on each page load to restore the
        // choice).
        $html = $this->get(route('home'))->assertOk()->getContent();
        $toggleHtml = $this->extractToggle($html);

        $this->assertStringContainsString(
            "localStorage.setItem('flux.appearance'",
            $toggleHtml,
            'Appearance toggle must write the new mode to localStorage[\'flux.appearance\'] so the choice survives a page reload',
        );
    }

    public function test_toggle_button_does_not_call_flux_apply_appearance(): void
    {
        // Regression pin: the very first
        // implementation called
        // `Flux.applyAppearance('light' | 'dark')`
        // in the @click handler. That function
        // is not on `window.Flux` after
        // `alpine:init` fires -- it's been
        // replaced by a reactive object.
        // Calling it throws
        // `TypeError: Flux.applyAppearance is
        // not a function` in the browser
        // console and the toggle silently
        // does nothing.
        //
        // The second implementation set
        // `Flux.appearance = 'dark' | 'light'`
        // instead. That doesn't throw, but the
        // Alpine effect that should call the
        // original `applyAppearance` doesn't
        // fire reliably from a click handler --
        // the toggle still silently does
        // nothing.
        //
        // We assert neither pattern is in the
        // toggle's HTML so neither broken
        // approach can be re-introduced.
        $html = $this->get(route('home'))->assertOk()->getContent();
        $toggleHtml = $this->extractToggle($html);

        $this->assertStringNotContainsString(
            'Flux.applyAppearance',
            $toggleHtml,
            'Appearance toggle must NOT call Flux.applyAppearance() in its @click -- that method is replaced by a reactive object on alpine:init. Use direct classList.toggle instead.',
        );

        $this->assertStringNotContainsString(
            'Flux.appearance =',
            $toggleHtml,
            'Appearance toggle must NOT set Flux.appearance from a click handler -- the Alpine effect that would propagate the change to the <html> class does not fire reliably. Use direct classList.toggle instead.',
        );
    }

    public function test_toggle_keeps_is_dark_in_sync_via_mutation_observer(): void
    {
        // The aria attributes and :title are
        // bound to a local `isDark` flag.
        // Without a MutationObserver, that
        // flag would only update when OUR
        // toggle() runs -- so a user whose OS
        // flips the `dark` class at sundown
        // (with `appearance = system`) would
        // see stale aria labels.
        $html = $this->get(route('home'))->assertOk()->getContent();
        $toggleHtml = $this->extractToggle($html);

        $this->assertStringContainsString(
            'MutationObserver',
            $toggleHtml,
            'Appearance toggle must use a MutationObserver to keep its local isDark flag in sync with the <html> class (so aria attributes stay correct when the OS theme changes)',
        );
        $this->assertStringContainsString(
            "attributeFilter: ['class']",
            $toggleHtml,
            'MutationObserver must filter on the `class` attribute so it only fires for appearance changes, not any <html> attribute change',
        );
    }

    public function test_toggle_aria_attributes_are_bound_to_local_is_dark_state(): void
    {
        // The aria attributes must use the
        // local `isDark` (not `$flux.dark`,
        // which doesn't update when WE toggle
        // the class directly). Assert the
        // bindings read from `isDark`, not
        // `$flux.dark`.
        $html = $this->get(route('home'))->assertOk()->getContent();
        $toggleHtml = $this->extractToggle($html);

        $this->assertStringContainsString(
            ':aria-label="isDark',
            $toggleHtml,
            'Appearance toggle :aria-label must be bound to the local isDark state (not $flux.dark, which doesn\'t update when we toggle the class directly)',
        );
        $this->assertStringContainsString(
            ':aria-pressed="isDark',
            $toggleHtml,
            'Appearance toggle :aria-pressed must be bound to the local isDark state',
        );
    }

    public function test_toggle_renders_both_sun_and_moon_icons(): void
    {
        // Both icons live in the DOM at all
        // times. Tailwind's `dark:block` /
        // `dark:hidden` utilities swap which
        // one is visible based on the
        // current appearance.
        $html = $this->get(route('home'))->assertOk()->getContent();

        $this->assertStringContainsString(
            'M10 2a.75.75 0 0 1 .75.75v1.5',
            $html,
            'Sun icon (Flux sun mini variant) must be present in the toggle so dark mode can show a click-to-light affordance',
        );
        $this->assertStringContainsString(
            'M7.455 2.004a.75.75 0 0 1 .26.77',
            $html,
            'Moon icon (Flux moon mini variant) must be present in the toggle so light mode can show a click-to-dark affordance',
        );
    }

    public function test_landing_html_does_not_hardcode_dark_class(): void
    {
        // The landing layout used to ship
        // with `<html class="dark">` hard-
        // coded, which forced dark mode
        // until the @fluxAppearance script
        // ran and overrode it (causing a
        // flash of dark mode for users who
        // had picked light). The fix is to
        // leave the html class empty and let
        // the inline @fluxAppearance script
        // (which runs early in <head>) set
        // the right class from localStorage
        // before the body paints.
        $html = $this->get(route('home'))->assertOk()->getContent();

        $this->assertStringNotContainsString(
            '<html lang="'.app()->getLocale().'" class="dark">',
            $html,
            'Landing layout must NOT hardcode class="dark" on <html> -- the @fluxAppearance script sets the class from localStorage on first paint',
        );
    }

    public function test_toggle_has_aria_label_that_reflects_the_target_mode(): void
    {
        // The aria-label is bound to the
        // local `isDark` flag so a screen
        // reader user always hears what the
        // click WILL do, not what the
        // current mode is.
        $html = $this->get(route('home'))->assertOk()->getContent();
        $toggleHtml = $this->extractToggle($html);

        $this->assertStringContainsString(
            ":aria-label=\"isDark ? 'Switch to light mode' : 'Switch to dark mode'\"",
            $toggleHtml,
            'Appearance toggle must have an :aria-label that names the mode the click will switch to',
        );
    }

    public function test_toggle_has_aria_pressed_for_state(): void
    {
        // :aria-pressed reflects the
        // current mode (true = dark,
        // false = light). This is a
        // toggle button so it should
        // have a pressed state.
        $html = $this->get(route('home'))->assertOk()->getContent();
        $toggleHtml = $this->extractToggle($html);

        $this->assertStringContainsString(
            ":aria-pressed=\"isDark ? 'true' : 'false'\"",
            $toggleHtml,
            'Appearance toggle must have :aria-pressed so assistive tech can read the current state',
        );
    }

    public function test_toggle_button_is_visible_to_guests(): void
    {
        // The toggle lives in the public
        // header, not behind the @auth
        // block, so guests get it too.
        $this->get(route('home'))
            ->assertOk()
            ->assertSee('data-test="appearance-toggle"', false);
    }

    public function test_toggle_button_is_visible_to_authed_users(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('home'))
            ->assertOk()
            ->assertSee('data-test="appearance-toggle"', false);
    }

    public function test_in_app_header_renders_an_appearance_toggle(): void
    {
        // The in-app layout (used by dashboard,
        // library, upload, etc.) used to ship
        // with NO toggle button. Users on those
        // pages could only change the mode by
        // navigating back to the landing page
        // and clicking the toggle there -- the
        // in-app pages would visually "reset" to
        // the hardcoded `class="dark"` regardless
        // of the localStorage value, making it
        // look like the choice was lost.
        //
        // The fix: the same `x-appearance-toggle`
        // partial used in the landing header is
        // now rendered in the in-app header (both
        // the desktop navbar and the mobile
        // sidebar -- so we expect TWO occurrences
        // on a single page).
        $user = User::factory()->create();

        $response = $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk();

        $html = $response->getContent();
        $toggleCount = substr_count($html, 'data-test="appearance-toggle"');

        $this->assertGreaterThanOrEqual(
            1,
            $toggleCount,
            'In-app header (dashboard) must render the appearance toggle so users can change mode from any page',
        );

        // The same x-data contract applies: the
        // toggle must read the current class on
        // init (so the initial render is correct)
        // and write the new mode to localStorage
        // (so the next page load restores it).
        $this->assertStringContainsString(
            "classList.toggle('dark')",
            $html,
            'In-app header toggle must toggle classList.dark directly (same contract as the landing toggle)',
        );
        $this->assertStringContainsString(
            "localStorage.setItem('flux.appearance'",
            $html,
            'In-app header toggle must write the new mode to localStorage[\'flux.appearance\']',
        );
    }

    public function test_in_app_header_does_not_hardcode_dark_class(): void
    {
        // The in-app header (used by the team-
        // scoped dashboard / library / etc.)
        // used to ship with `<html class="dark">`
        // hardcoded. The @fluxAppearance script
        // would still run and remove the class if
        // localStorage said 'light', but there
        // was a brief flash of dark on every page
        // load. Removing the hardcoded class is
        // the same fix the landing layout got.
        $user = User::factory()->create();

        $html = $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->getContent();

        $this->assertStringNotContainsString(
            '<html lang="'.app()->getLocale().'" class="dark">',
            $html,
            'In-app header must NOT hardcode class="dark" on <html> -- the @fluxAppearance script sets the class from localStorage on first paint',
        );
    }

    public function test_auth_login_page_does_not_hardcode_dark_class(): void
    {
        // The auth layouts (login, register,
        // password reset) used to hardcode
        // `class="dark"` on <html> too, which
        // forced dark mode on first-time
        // visitors who hadn't picked a
        // preference yet. The @fluxAppearance
        // script reads `prefers-color-scheme`
        // for the initial 'system' appearance,
        // so a light-OS user got a flash of
        // dark on the login page. The fix is
        // the same as everywhere else: leave
        // the class empty and let the inline
        // script set it.
        $html = $this->get(route('login'))->assertOk()->getContent();

        $this->assertStringNotContainsString(
            '<html lang="'.app()->getLocale().'" class="dark">',
            $html,
            'Auth login layout must NOT hardcode class="dark" on <html> -- the @fluxAppearance script sets the class from localStorage / system preference on first paint',
        );
    }

    public function test_no_layout_in_the_app_hardcodes_dark_class_on_html(): void
    {
        // Defensive scan: if a future PR adds
        // a new layout and ships it with a
        // hardcoded `<html class="dark">`,
        // this test fails in CI before the
        // visual flash reaches the user. The
        // match is on the EXACT opening tag
        // pattern; comments that mention
        // `class="dark"` in prose are not
        // affected (they don't include the
        // angle brackets).
        $layoutFiles = glob(resource_path('views/layouts/**/*.blade.php'));

        $this->assertNotEmpty($layoutFiles, 'Expected to find at least one layout file');

        foreach ($layoutFiles as $file) {
            $contents = file_get_contents($file);

            $this->assertStringNotContainsString(
                '<html lang="'.str_replace('_', '-', app()->getLocale()).'" class="dark">',
                $contents,
                basename($file).' hardcodes class="dark" on <html> -- the @fluxAppearance script must be the only source of the dark class, otherwise users who picked light see a flash of dark on first paint',
            );
        }
    }
}
