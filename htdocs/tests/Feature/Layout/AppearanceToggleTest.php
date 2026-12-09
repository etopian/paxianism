<?php

declare(strict_types=1);

namespace Tests\Feature\Layout;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
    // This test creates real users (to reach the
    // authenticated part of the header). Without
    // `RefreshDatabase` those rows are COMMITTED and
    // stay in the shared test database for the rest of
    // the process -- and `User`'s `creating` hook derives
    // the username from the factory's randomly generated
    // name, so a leaked "Alice ..." / "Bob ..." user
    // would match the prefix searches in
    // `TracksShowTest::test_search_users_returns_matching_users`
    // and make that test's counts flaky.
    use RefreshDatabase;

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

    /**
     * The scope of the toggle lives in a bundled module (the
     * CSP-safe build of Alpine cannot read a function body in an
     * attribute), so the behaviour is asserted THERE.
     */
    private function toggleModule(): string
    {
        $module = file_get_contents(base_path('resources/js/appearance-toggle.js'));

        $this->assertNotFalse($module);

        return $module;
    }

    /**
     * The body of the `toggle()` method of the module.
     */
    private function toggleMethod(): string
    {
        $module = $this->toggleModule();

        $this->assertSame(
            1,
            preg_match('/\n        toggle\(\) \{(.*?)\n        \},/s', $module, $matches),
            'The appearance toggle module must have exactly one toggle() method.',
        );

        return $matches[1];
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
        $toggleHtml = $this->toggleMethod();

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
        // choice survives a page reload. The
        // anti-flicker script in
        // `partials/head.blade.php` reads
        // `localStorage.getItem('flux-appearance')`
        // (note: dash, not dot -- the dash
        // form is the single source of truth
        // for OUR persistence, distinct from
        // the Flux library's internal
        // `flux.appearance` key) on each page
        // load to restore the choice.
        //
        // The toggle ALSO writes to
        // `flux.appearance` (dot form, Flux
        // library key) because the
        // @fluxAppearance script runs AFTER
        // the anti-flicker script and would
        // fall back to the system preference
        // if its key is null -- that would
        // override the dark class the
        // anti-flicker script just set on
        // light-OS systems.
        $module = $this->toggleModule();
        $toggleHtml = $this->toggleMethod();

        $this->assertStringContainsString(
            "localStorage.setItem('flux-appearance'",
            $module,
            'Appearance toggle must write the new mode to localStorage[\'flux-appearance\'] (dash form, read by the anti-flicker script on next page load)',
        );
        $this->assertStringContainsString(
            "localStorage.setItem('flux.appearance'",
            $module,
            'Appearance toggle must also write to localStorage[\'flux.appearance\'] (dot form, Flux library key) so the @fluxAppearance script reads the same value and does not fall back to the system preference',
        );

        // The toggle must ALSO push the choice into the Flux
        // library's reactive state. Without it the reactive value
        // stays 'system', and the Flux library's own
        // `livewire:navigated -> applyAppearance(Flux.appearance)`
        // handler repaints the page from the OS preference on
        // every navigation -- which is what made the app flip to
        // dark mode whenever a header link was pressed while the
        // user was in light mode.
        $this->assertStringContainsString(
            'window.Flux.appearance =',
            $module,
            'Appearance toggle must sync the Flux library\'s reactive state (window.Flux.appearance) so its livewire:navigated handler applies the user\'s choice instead of the system preference',
        );

        // The order matters: the class flip and the localStorage
        // writes must happen BEFORE the reactive sync, so a
        // failure in the sync can never stop the toggle from
        // working. That is exactly what broke in commit 6cd3c19
        // (assignment first) and was reverted in 4310ed4.
        // The ORDER is a RUNTIME contract: the class flip and the
        // persistence happen before the reactive sync. The helper
        // functions live ABOVE `toggle()` in the module, so the
        // order is asserted on the method body.
        $classPos = strpos($toggleHtml, "classList.toggle('dark')");
        $storagePos = strpos($toggleHtml, 'persistAppearance(value)');
        $reactivePos = strpos($toggleHtml, 'syncFluxAppearance(value)');

        $this->assertNotFalse($classPos);
        $this->assertNotFalse($storagePos);
        $this->assertNotFalse($reactivePos);

        $this->assertLessThan(
            $storagePos,
            $classPos,
            'Appearance toggle must flip the <html> class BEFORE writing to localStorage so the UI reacts immediately',
        );
        $this->assertLessThan(
            $reactivePos,
            $storagePos,
            'Appearance toggle must persist to localStorage BEFORE syncing the Flux reactive state, so the sync can never abort the persistence',
        );

        // The persistence helper writes BOTH keys.
        $this->assertLessThan(
            strpos($module, "localStorage.setItem('flux.appearance'"),
            strpos($module, "localStorage.setItem('flux-appearance'"),
            'The dash key (ours) is written before the dot key (the Flux library\'s).',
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
        // We assert the broken `applyAppearance`
        // call is not there. Setting
        // `Flux.appearance` IS required now: it is
        // what stops the Flux library from
        // resetting the page to the system
        // appearance on every navigation. The
        // difference is the ORDER -- the class
        // flip and the localStorage writes happen
        // first, so the reactive assignment can
        // never abort them.
        $module = $this->toggleModule();

        $this->assertStringNotContainsString(
            'Flux.applyAppearance',
            $module,
            'Appearance toggle must NOT call Flux.applyAppearance() -- that method is replaced by a reactive object on alpine:init. Use direct classList.toggle instead.',
        );

        $this->assertStringContainsString(
            'window.Flux.appearance =',
            $module,
            'Appearance toggle must sync the Flux reactive state so the library\'s livewire:navigated handler applies the user\'s choice instead of falling back to the system preference',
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
        $module = $this->toggleModule();

        $this->assertStringContainsString(
            'MutationObserver',
            $module,
            'Appearance toggle must use a MutationObserver to keep its local isDark flag in sync with the <html> class (so aria attributes stay correct when the OS theme changes)',
        );
        $this->assertStringContainsString(
            "attributeFilter: ['class']",
            $module,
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
        // had picked light).
        //
        // The class is rendered from the
        // appearance cookie now
        // (`App\Support\Appearance::htmlClass()`), so
        // without the cookie it is EMPTY and the
        // inline @fluxAppearance script (which
        // runs early in <head>) sets the right
        // class from localStorage before the
        // body paints.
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
        // block, so guests get it too. A guest has NO account
        // popup, so the bar toggle stays at EVERY width -- a guest
        // on a phone must not lose the control.
        $html = (string) $this->get(route('home'))->assertOk()->getContent();

        $this->assertStringContainsString('data-test="appearance-toggle"', $html);
        // The guest wrapper stays classless -- the bar toggle is
        // visible at EVERY width for a visitor.
        $this->assertMatchesRegularExpression('/<div class="">\s*<div x-persist="appearance-toggle"/', $html);
    }

    public function test_toggle_button_is_visible_to_authed_users(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('home'))
            ->assertOk()
            ->assertSee('data-test="appearance-toggle"', false);
    }

    public function test_the_bar_toggle_is_desktop_only_and_the_popup_row_is_mobile_only_for_authed_users(): void
    {
        // On MOBILE the control moves into the account popup (the
        // bar has no room next to the icons). The bar's instance
        // stays in the DOM at every width (its MutationObserver
        // keeps working) -- only the display switches: the
        // wrapper is `hidden md:block`. The popup row is
        // `md:hidden`. On DESKTOP it is the other way round, so
        // exactly one control is reachable per breakpoint.
        $user = User::factory()->create();

        $html = (string) $this->actingAs($user)
            ->get(route('home'))
            ->assertOk()
            ->getContent();

        $this->assertMatchesRegularExpression(
            '/<div class="hidden md:block">\s*<div x-persist="appearance-toggle"/',
            $html,
            'The bar toggle must be hidden below md for a signed-in user (it lives in the popup there).',
        );

        $this->assertStringContainsString('data-test="appearance-toggle-menu"', $html);
        $this->assertMatchesRegularExpression(
            '/class="[^\"]*md:hidden"[^>]*data-test="appearance-toggle-menu"/',
            $html,
            'The popup row must be mobile-only (md:hidden).',
        );
        // It drives the same Alpine factory and CSP-safe call.
        $this->assertStringContainsString('x-data="appearanceToggle"', $html);
        $this->assertStringContainsString('x-on:click="toggle()"', $html);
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
        // The scope lives in the shared module, so the in-app
        // header gets the SAME contract as the landing toggle.
        $module = $this->toggleModule();

        $this->assertStringContainsString(
            "classList.toggle('dark')",
            $module,
            'In-app header toggle must toggle classList.dark directly (same contract as the landing toggle)',
        );
        $this->assertStringContainsString(
            "localStorage.setItem('flux-appearance'",
            $module,
            'In-app header toggle must write the new mode to localStorage[\'flux-appearance\']',
        );
        $this->assertStringContainsString(
            "localStorage.setItem('flux.appearance'",
            $module,
            'In-app header toggle must also write to localStorage[\'flux.appearance\'] (Flux library key) so the @fluxAppearance script does not fall back to the system preference',
        );
        $this->assertStringContainsString(
            'window.Flux.appearance =',
            $module,
            'In-app header toggle must sync the Flux reactive state so the library\'s livewire:navigated handler does not reset the page to the system appearance',
        );

        // ...and the header really renders the shared component.
        $this->assertStringContainsString(
            'x-data="appearanceToggle"',
            $html,
            'The in-app header toggle must use the shared appearanceToggle scope',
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
        //
        // A layout must render the class FROM the
        // appearance cookie
        // (`App\Support\Appearance::htmlClass()`), not
        // leave the `<html>` tag bare: Livewire's
        // `wire:navigate` swap syncs the `<html>`
        // attributes from the page it fetches, so a
        // bare `<html>` tag makes Livewire strip the
        // live `dark` class and the new content
        // flashes white.
        $layoutFiles = glob(resource_path('views/layouts/**/*.blade.php'));

        $this->assertNotEmpty($layoutFiles, 'Expected to find at least one layout file');

        foreach ($layoutFiles as $file) {
            $contents = file_get_contents($file);

            $this->assertStringNotContainsString(
                '<html lang="'.str_replace('_', '-', app()->getLocale()).'" class="dark">',
                $contents,
                basename($file).' hardcodes class="dark" on <html> -- the class must come from the appearance cookie, otherwise users who picked light see a flash of dark on first paint',
            );

            $this->assertStringContainsString(
                'Appearance::htmlClass()',
                $contents,
                basename($file).' must render the appearance class on <html> from the cookie (App\Support\Appearance::htmlClass()) -- a bare <html> tag lets Livewire\'s navigate swap strip the dark class and flash the page white',
            );
        }
    }

    public function test_anti_flicker_script_runs_before_any_stylesheet(): void
    {
        // The user said the state wasn't
        // persisting even after the toggle
        // was wired up. Root cause: the
        // existing @fluxAppearance script
        // was placed AFTER @fonts and the
        // @font-face styles in <head>, so
        // there was still a window where
        // styles could be calculated against
        // the wrong initial class. The fix
        // is an inline anti-flicker script
        // at the TOP of <head> (before the
        // @font-face styles, before the
        // Flux @fluxAppearance script,
        // before the vite stylesheets)
        // that synchronously sets the
        // `dark` class on <html> from
        // localStorage (or the system
        // preference for first-time
        // visitors) before any style
        // computation.

        // Assert the script is present and
        // reads `flux-appearance` (the
        // dash form -- our single source
        // of truth).
        $html = $this->get(route('home'))->assertOk()->getContent();

        $this->assertStringContainsString(
            "localStorage.getItem('flux-appearance')",
            $html,
            'Anti-flicker script must read localStorage[\'flux-appearance\'] to restore the saved choice on first paint',
        );
        $this->assertStringContainsString(
            'prefers-color-scheme: dark',
            $html,
            'Anti-flicker script must fall back to the system preference for first-time visitors who have no localStorage value',
        );
        $this->assertStringContainsString(
            "classList.add('dark')",
            $html,
            'Anti-flicker script must call classList.add(\'dark\') to apply the dark class on first paint',
        );
        $this->assertStringContainsString(
            "classList.remove('dark')",
            $html,
            'Anti-flicker script must call classList.remove(\'dark\') to clear the dark class for light-mode visitors',
        );
    }

    public function test_anti_flicker_script_is_first_in_head_before_fonts(): void
    {
        // The anti-flicker script MUST be
        // the first thing in <head> --
        // before @fonts (which emits
        // preload links and @font-face
        // styles), before the Flux
        // @fluxAppearance script, before
        // the vite stylesheets. Otherwise
        // a light-mode user sees a brief
        // flash of the dark variant as
        // the styles are calculated.
        //
        // We look at the RENDERED HTML, not
        // the blade source, because comments
        // in the source can mention
        // `@fluxAppearance` in prose and
        // throw off the position search. The
        // rendered <script> is the actual
        // anti-flicker script (the one that
        // reads `flux-appearance`, not the
        // `flux.appearance` Flux script).
        $html = $this->get(route('home'))->assertOk()->getContent();

        // Locate the anti-flicker script by
        // its unique signature (reads
        // `flux-appearance`, not the Flux
        // library's `flux.appearance` key).
        $antiFlickerPos = strpos($html, "localStorage.getItem('flux-appearance')");
        $fontFacePos = strpos($html, '@font-face');
        $fluxScriptPos = strpos($html, 'applyAppearance');
        $viteStylesheetPos = strpos($html, '<link rel="stylesheet"');

        $this->assertNotFalse($antiFlickerPos, 'Anti-flicker script must be present in the rendered <head>');
        $this->assertNotFalse($fontFacePos, '@font-face styles must be present in the rendered <head>');
        $this->assertNotFalse($fluxScriptPos, 'Flux @fluxAppearance script must be present in the rendered <head>');
        $this->assertNotFalse($viteStylesheetPos, 'Vite <link rel="stylesheet"> must be present in the rendered <head>');

        $this->assertLessThan(
            $fontFacePos,
            $antiFlickerPos,
            'Anti-flicker <script> must appear BEFORE the @font-face styles in the rendered <head> so the dark class is set before any font-related style is calculated',
        );
        $this->assertLessThan(
            $fluxScriptPos,
            $antiFlickerPos,
            'Anti-flicker <script> must appear BEFORE the Flux @fluxAppearance script in the rendered <head>',
        );
        $this->assertLessThan(
            $viteStylesheetPos,
            $antiFlickerPos,
            'Anti-flicker <script> must appear BEFORE the vite <link rel="stylesheet"> in the rendered <head> so the dark class is set before the app.css is calculated',
        );
    }

    public function test_toggle_is_persisted_across_wire_navigate_transitions(): void
    {
        // Livewire's `wire:navigate` SPA-style
        // page transitions re-render the body
        // without a full page reload. The
        // MutationObserver that keeps the
        // toggle's `isDark` flag in sync
        // would be torn down on each
        // transition if the toggle component
        // is re-mounted, so the icon /
        // aria-label / title would lag
        // behind the actual class on <html>.
        // @persist wraps the toggle so it
        // survives the transition with its
        // state intact.
        //
        // We assert on the RENDERED output
        // (`<div x-persist="appearance-toggle">`)
        // because the @persist directive
        // compiles to that.
        $html = $this->get(route('home'))->assertOk()->getContent();

        $this->assertStringContainsString(
            'x-persist="appearance-toggle"',
            $html,
            'Landing header toggle must be wrapped in @persist(\'appearance-toggle\') so it survives wire:navigate transitions',
        );
    }

    public function test_anti_flicker_script_handles_localstorage_unavailable(): void
    {
        // localStorage can throw in private
        // mode (Safari) or when storage is
        // disabled by browser settings. The
        // script must catch that error and
        // fall back to the system preference
        // rather than crashing and leaving
        // the page stuck in the wrong mode.
        $headContents = file_get_contents(resource_path('views/partials/head.blade.php'));

        $this->assertStringContainsString(
            'try {',
            $headContents,
            'Anti-flicker script must wrap localStorage access in try/catch (localStorage can throw in private mode)',
        );
        $this->assertStringContainsString(
            'catch (e)',
            $headContents,
            'Anti-flicker script must catch localStorage errors and fall back gracefully',
        );
    }

    public function test_anti_flicker_script_uses_mutation_observer_to_restore_class(): void
    {
        // The Flux library's livewire:navigated
        // handler calls applyAppearance('system')
        // (which clears localStorage and uses
        // prefers-color-scheme) whenever its own
        // reactive Flux.appearance is 'system'
        // (the default). That handler runs AFTER
        // any livewire:navigated listener we
        // register, so a sync listener alone
        // cannot win the race. The fix is a
        // MutationObserver on the <html> `class`
        // attribute that fires in a microtask
        // AFTER both listeners have run -- by the
        // time it executes, the Flux handler has
        // already set the class, so we can
        // compare it to the saved choice and
        // restore if it doesn't match. This
        // approach is race-free because
        // MutationObserver callbacks are
        // guaranteed to run AFTER all
        // synchronous event listeners on the
        // same task.
        $headContents = file_get_contents(resource_path('views/partials/head.blade.php'));

        $this->assertStringContainsString(
            'new MutationObserver',
            $headContents,
            'Anti-flicker script must register a MutationObserver on the <html> class to restore the saved choice AFTER the Flux library\'s livewire:navigated handler has clobbered it',
        );
        $this->assertStringContainsString(
            "attributeFilter: ['class']",
            $headContents,
            'MutationObserver must filter on the `class` attribute so it only fires for appearance changes',
        );
        $this->assertStringContainsString(
            'observe(document.documentElement',
            $headContents,
            'MutationObserver must observe the <html> element\'s class attribute (not <body> or any other element)',
        );
        $this->assertStringContainsString(
            'window.Flux.appearance =',
            $headContents,
            'MutationObserver must push the saved choice into the Flux reactive state so the NEXT livewire:navigated reads `dark`/`light` from Flux.appearance and does not fall back to `system` -- this breaks the cycle',
        );
        $this->assertStringNotContainsString(
            "addEventListener('livewire:navigated'",
            $headContents,
            'Anti-flicker script must NOT rely on a sync livewire:navigated listener; that approach loses the race to the Flux library\'s own listener (Flux registers on alpine:init, which runs AFTER the inline script). The MutationObserver is the right tool.',
        );
    }

    public function test_anti_flicker_script_syncs_the_flux_reactive_state_before_the_early_return(): void
    {
        // Regression pin for "light mode turns into dark mode when
        // a header button is pressed".
        //
        // The Flux library registers
        //   livewire:navigated -> applyAppearance(Flux.appearance)
        // and its reactive value is 'system' until somebody writes
        // to it. 'system' makes Flux CLEAR
        // localStorage.flux.appearance and repaint the page from
        // the OS preference -- so on a dark-OS machine every
        // navigation briefly flipped the whole app to dark mode.
        //
        // The observer's job is to write the saved choice back
        // into that reactive state. It used to do so AFTER the
        // `shouldBeDark === currentlyDark` early return, which
        // meant the sync was SKIPPED whenever the class already
        // matched -- i.e. in exactly the state we care about (the
        // user is in light mode, the class is right, but Flux
        // still thinks 'system'). The sync has to run first.
        $headContents = file_get_contents(resource_path('views/partials/head.blade.php'));

        $syncPos = strpos($headContents, 'window.Flux.appearance =');
        $earlyReturnPos = strpos($headContents, 'if (shouldBeDark === currentlyDark)');

        $this->assertNotFalse($syncPos, 'Anti-flicker script must sync the Flux reactive state.');
        $this->assertNotFalse($earlyReturnPos, 'Anti-flicker script must keep its early return.');

        $this->assertLessThan(
            $earlyReturnPos,
            $syncPos,
            'Anti-flicker script must sync the Flux reactive state BEFORE the `shouldBeDark === currentlyDark` early return. Otherwise the reactive value stays \'system\' (the class is already correct at that point) and the Flux library resets the page to the system appearance on the next navigation.',
        );

        $this->assertStringContainsString(
            "typeof window.Flux.appearance !== 'undefined'",
            $headContents,
            'The reactive sync must be guarded -- window.Flux is only replaced by the reactive object after alpine:init, so the property may not exist yet.',
        );
    }

    public function test_toggle_disconnects_its_mutation_observer_on_destroy(): void
    {
        // The toggle creates a MutationObserver in init(). The
        // landing layout and the in-app header use DIFFERENT
        // persist keys, so a `wire:navigate` transition between
        // them re-creates the component. Without disconnecting the
        // old observer, every transition leaves another one
        // running against a dead Alpine scope.
        $module = $this->toggleModule();

        $this->assertStringContainsString(
            'destroy()',
            $module,
            'Appearance toggle must implement destroy() so it can tear down what it set up',
        );
        $this->assertStringContainsString(
            'this.observer.disconnect()',
            $module,
            'Appearance toggle must disconnect its MutationObserver on destroy so re-created toggles do not leak observers',
        );
    }
}
