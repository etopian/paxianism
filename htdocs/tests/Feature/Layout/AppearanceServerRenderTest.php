<?php

declare(strict_types=1);

namespace Tests\Feature\Layout;

use App\Models\User;
use App\Support\Appearance;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Pins the SERVER-RENDERED appearance class on `<html>`.
 *
 * The bug: on a `wire:navigate` transition (the profile tabs,
 * any header link) the page briefly flashed WHITE -- a light
 * background behind the tabs and a light border on the track
 * cards -- and the borders then animated back to dark.
 *
 * Root cause: Livewire's navigate swap syncs the `<html>`
 * element's attributes with the page it fetches:
 *
 *     // Livewire's replaceHtmlAttributes()
 *     Array.from(current.attributes).forEach(attribute => {
 *         if (! fetched.hasAttribute(attribute.name)) {
 *             current.removeAttribute(attribute.name)
 *         }
 *     })
 *
 * The `dark` class is added by JavaScript at runtime, so the
 * fetched page's `<html>` tag carried NO class attribute --
 * and Livewire therefore REMOVED the live `dark` class for the
 * duration of the swap. The new content was inserted (and
 * style-computed) inside that window, so it painted in light
 * mode before Flux's `livewire:navigated` handler put the
 * class back.
 *
 * The fix: the server renders the class on `<html>` from the
 * `paxianism-appearance` cookie, which the client mirrors from
 * localStorage. The fetched page then carries `class="dark"`,
 * Livewire keeps it, and the new content is never painted
 * light.
 *
 * @see App\Support\Appearance
 */
class AppearanceServerRenderTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_html_element_carries_the_dark_class_when_the_cookie_says_dark(): void
    {
        // `withUnencryptedCookie()` -- the cookie is written by
        // JavaScript, so it is NOT encrypted. `withCookie()` would
        // encrypt the value, and the `EncryptCookies` middleware
        // skips the decryption for this cookie (it is in the
        // exception list), so the server would read the encrypted
        // blob instead of "dark".
        $html = $this->withUnencryptedCookie(Appearance::COOKIE, 'dark')
            ->get(route('home'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString(
            '<html lang="en" class="dark">',
            $html,
            'The server must render class="dark" on <html> when the appearance cookie says dark -- otherwise Livewire\'s navigate swap strips the class and the page flashes white',
        );
    }

    public function test_the_html_element_has_no_dark_class_when_the_cookie_says_light(): void
    {
        $html = $this->withUnencryptedCookie(Appearance::COOKIE, 'light')
            ->get(route('home'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString(
            '<html lang="en" class="">',
            $html,
            'The server must NOT render the dark class when the appearance cookie says light',
        );
    }

    public function test_the_html_element_has_no_dark_class_without_the_cookie(): void
    {
        // A first-time visitor has no cookie. The server renders
        // the light variant; the anti-flicker script in <head>
        // sets the class before the first paint, so there is no
        // flash, and it mirrors the resolved mode into the cookie
        // for the next navigation.
        $html = $this->get(route('home'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString(
            '<html lang="en" class="">',
            $html,
            'Without the appearance cookie the server must render the light variant on <html>',
        );
    }

    public function test_the_appearance_cookie_is_readable_by_the_server(): void
    {
        // The cookie is written by JavaScript, so Laravel's
        // `EncryptCookies` middleware would drop it (it can only
        // decrypt cookies it encrypted itself). The cookie is
        // excluded from encryption in `bootstrap/app.php`; this
        // test fails if that exclusion is ever removed.
        $middleware = app(EncryptCookies::class);

        $this->assertTrue(
            $middleware->isDisabled(Appearance::COOKIE),
            'The appearance cookie must be excluded from EncryptCookies -- it is written by JavaScript and cannot be decrypted',
        );

        $this->withUnencryptedCookie(Appearance::COOKIE, 'dark')
            ->get(route('home'))
            ->assertOk();

        $this->assertSame(
            'dark',
            request()->cookie(Appearance::COOKIE),
            'The appearance cookie must be readable by the server (it is excluded from EncryptCookies)',
        );

        $this->assertTrue(
            Appearance::isDark(),
            'Appearance::isDark() must return true when the cookie says dark',
        );
    }

    public function test_the_in_app_layout_renders_the_appearance_class_from_the_cookie(): void
    {
        $user = User::factory()->create();

        $html = $this->actingAs($user)
            ->withUnencryptedCookie(Appearance::COOKIE, 'dark')
            ->get(route('dashboard'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString(
            '<html lang="en" class="dark">',
            $html,
            'The in-app layout must render the appearance class on <html> too -- it is a full page load, but the class has to match the cookie',
        );
    }

    public function test_every_layout_renders_the_appearance_class(): void
    {
        // Defensive scan: a layout that renders a bare
        // `<html lang="...">` (no class) would let Livewire's
        // navigate swap strip the `dark` class again.
        $layoutFiles = glob(resource_path('views/layouts/**/*.blade.php'));

        $this->assertNotEmpty($layoutFiles, 'Expected to find at least one layout file');

        foreach ($layoutFiles as $file) {
            $contents = file_get_contents($file);

            $this->assertStringContainsString(
                'Appearance::htmlClass()',
                $contents,
                basename($file).' must render the appearance class on <html> (App\\Support\\Appearance::htmlClass()) -- a bare <html> tag lets Livewire\'s navigate swap strip the dark class and flash the page white',
            );
        }
    }

    public function test_the_anti_flicker_script_mirrors_the_appearance_into_the_cookie(): void
    {
        $headContents = file_get_contents(resource_path('views/partials/head.blade.php'));

        $this->assertStringContainsString(
            'paxianism-appearance=',
            $headContents,
            'The anti-flicker script must mirror the resolved appearance into the cookie -- the server needs it to render the class on <html>',
        );

        $this->assertStringContainsString(
            'persistAppearance(isDark)',
            $headContents,
            'The anti-flicker script must persist the resolved appearance on first paint',
        );
    }

    public function test_the_anti_flicker_script_keeps_the_cookie_in_sync_with_the_os_theme(): void
    {
        $headContents = file_get_contents(resource_path('views/partials/head.blade.php'));

        $this->assertStringContainsString(
            "addEventListener('change'",
            $headContents,
            'The anti-flicker script must re-persist the appearance when the OS theme changes -- otherwise the server would render the stale class on the next navigation',
        );
    }

    public function test_the_toggle_mirrors_the_appearance_into_the_cookie(): void
    {
        $html = $this->get(route('home'))->assertOk()->getContent();

        $pattern = '/<button\b.*?data-test="appearance-toggle".*?<\/button>/s';
        preg_match($pattern, $html, $matches);

        $this->assertNotEmpty(
            $matches,
            'Could not locate the appearance toggle button (data-test="appearance-toggle") in the rendered HTML',
        );

        // The scope lives in a bundled module (the CSP-safe build
        // of Alpine cannot read a function body in an attribute),
        // so the cookie is written THERE.
        $module = file_get_contents(base_path('resources/js/appearance-toggle.js'));

        $this->assertNotFalse($module);

        $this->assertStringContainsString(
            'paxianism-appearance=',
            $module,
            'The appearance toggle must mirror the chosen mode into the cookie -- the server renders the class on <html> from it',
        );
    }
}
