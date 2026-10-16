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
    public function test_landing_header_renders_an_appearance_toggle_button(): void
    {
        $this->get(route('home'))
            ->assertOk()
            ->assertSee('data-test="appearance-toggle"', false);
    }

    public function test_toggle_button_sets_flux_appearance_on_click(): void
    {
        // The click handler is the contract: it
        // must set `Flux.appearance` to the
        // OPPOSITE of the current mode. Setting
        // the reactive property triggers an
        // Alpine effect that calls the original
        // `applyAppearance` function (captured
        // into a closure by the Flux library
        // on `alpine:init`), which flips the
        // `<html>` dark class and writes the
        // choice to `localStorage` under
        // `flux.appearance`.
        //
        // We MUST NOT call
        // `Flux.applyAppearance('light' | 'dark')`
        // directly: the `applyAppearance`
        // function is replaced by a reactive
        // object (`{ appearance, dark, toast,
        // ... }`) on `alpine:init` and the
        // original function only survives as
        // a closure used by an Alpine effect.
        // Calling `Flux.applyAppearance` from
        // a click handler throws
        // `TypeError: Flux.applyAppearance is
        // not a function`.
        $html = $this->get(route('home'))->assertOk()->getContent();

        $this->assertStringContainsString(
            "@click=\"\$flux.dark ? (Flux.appearance = 'light') : (Flux.appearance = 'dark')\"",
            $html,
            'Appearance toggle must set Flux.appearance on click (not call Flux.applyAppearance, which is replaced by a reactive object on alpine:init) so the choice persists in localStorage',
        );
    }

    public function test_toggle_button_does_not_call_flux_apply_appearance(): void
    {
        // Regression pin: the original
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
        // We extract the toggle button's HTML
        // (data-test="appearance-toggle") and
        // assert `Flux.applyAppearance` does
        // NOT appear inside it. The legitimate
        // `Flux.applyAppearance` references in
        // the inline `@fluxAppearance` init
        // script in the <head> are unaffected
        // (and correct -- the function exists
        // there because the init script defines
        // and calls it BEFORE `alpine:init`
        // replaces `window.Flux`).
        $html = $this->get(route('home'))->assertOk()->getContent();

        preg_match(
            '/<button[^>]*data-test="appearance-toggle".*?<\/button>/s',
            $html,
            $matches,
        );

        $this->assertNotEmpty(
            $matches,
            'Could not locate the appearance toggle button in the rendered HTML',
        );

        $toggleHtml = $matches[0];

        $this->assertStringNotContainsString(
            'Flux.applyAppearance',
            $toggleHtml,
            'Appearance toggle must NOT call Flux.applyAppearance() in its @click -- that method is replaced by a reactive object on alpine:init. Use Flux.appearance = ... instead.',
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

    public function test_toggle_renders_both_sun_and_moon_icons(): void
    {
        // Both icons live in the DOM at all
        // times. Tailwind's `dark:block` /
        // `dark:hidden` utilities swap which
        // one is visible based on the
        // current appearance. We assert
        // both icon paths are present in the
        // rendered HTML.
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
        // The aria-label is bound to
        // $flux.dark so a screen reader
        // user always hears what the
        // click WILL do, not what the
        // current mode is. We assert the
        // binding expression is present
        // (the actual string is resolved
        // at runtime in the browser; the
        // :aria-label directive is the
        // contract).
        $html = $this->get(route('home'))->assertOk()->getContent();

        $this->assertStringContainsString(
            ":aria-label=\"\$flux.dark ? 'Switch to light mode' : 'Switch to dark mode'\"",
            $html,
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

        $this->assertStringContainsString(
            ":aria-pressed=\"\$flux.dark ? 'true' : 'false'\"",
            $html,
            'Appearance toggle must have :aria-pressed so assistive tech can read the current state',
        );
    }
}
