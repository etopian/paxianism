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

    public function test_toggle_button_calls_apply_appearance_on_click(): void
    {
        // The click handler is the contract: it
        // must call Flux.applyAppearance with
        // the OPPOSITE of the current mode.
        // $flux.dark is true in dark mode,
        // false in light mode. We assert the
        // exact @click expression so a future
        // refactor (e.g. switching to a
        // third "system" option or removing
        // the Flux magic) fails in CI.
        $html = $this->get(route('home'))->assertOk()->getContent();

        $this->assertStringContainsString(
            "@click=\"\$flux.dark ? Flux.applyAppearance('light') : Flux.applyAppearance('dark')\"",
            $html,
            'Appearance toggle must call Flux.applyAppearance(light|dark) on click so the choice persists in localStorage',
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
