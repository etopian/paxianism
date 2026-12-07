<?php

declare(strict_types=1);

namespace Tests\Feature\Layout;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The public "Add the app" page (`/install`).
 *
 * It is the walkthrough for putting Paxianism on a phone's home
 * screen as an app icon (the PWA install). It has to be readable
 * by a GUEST (a visitor on their phone, signed-out) and it has to
 * be reachable from the header: for a guest it is an entry in the
 * bar, for a signed-in user it moves into the "More" popup --
 * exactly the contract the About page follows.
 *
 * The ONE instruction the page exists for: use Google Chrome, on
 * Android AND on iPhone.
 */
class InstallPageTest extends TestCase
{
    // The test creates accounts (the signed-in variants), and the
    // base TestCase does NOT reset the database.
    use RefreshDatabase;

    public function test_a_guest_can_read_the_install_page(): void
    {
        $this->get(route('install.show'))
            ->assertOk()
            ->assertSee('Add Paxianism to your phone')
            ->assertSee('no store, no download', false);
    }

    public function test_the_page_carries_the_install_sections(): void
    {
        $this->get(route('install.show'))
            ->assertOk()
            ->assertSee('Use Google Chrome')
            ->assertSee('On Android')
            ->assertSee('On iPhone')
            ->assertSee('The app icons')
            ->assertSee('Don’t see “Add to Home screen”?')
            ->assertSee('Open Paxianism now');
    }

    public function test_the_page_recommends_google_chrome_for_both_platforms(): void
    {
        $html = (string) $this->get(route('install.show'))->getContent();

        // The recommendation is the point of the page: Chrome is
        // named in the callout AND in both walkthroughs (and again
        // in the troubleshooting list) -- the count is kept loose,
        // the sentences below pin where it must appear.
        $this->assertGreaterThanOrEqual(5, substr_count($html, 'Google Chrome'));
        $this->assertStringContainsString('Android AND iPhone', $html);
        $this->assertStringContainsString('Open Google Chrome on your Android phone', $html);
        $this->assertStringContainsString('Install Google Chrome from the App Store', $html);
    }

    public function test_the_page_shows_both_app_icons(): void
    {
        $this->get(route('install.show'))
            ->assertOk()
            ->assertSee('data-test="install-icon-iphone"', false)
            ->assertSee('data-test="install-icon-android"', false)
            ->assertSee('src="/apple-touch-icon.png"', false)
            ->assertSee('src="/android-chrome-192x192.png"', false);
    }

    public function test_the_page_renders_on_the_landing_layout(): void
    {
        $response = $this->get(route('install.show'));

        $response->assertOk();

        // The landing layout carries the public header (and NOT the
        // in-app sidebar).
        $response->assertSee('data-test="app-header"', false);
        $response->assertDontSee('data-test="admin-sidebar"', false);
    }

    public function test_the_header_links_to_the_install_page_for_a_guest(): void
    {
        $this->get(route('install.show'))
            ->assertOk()
            ->assertSee('data-test="header-nav-install"', false)
            ->assertSee(route('install.show'), false);
    }

    public function test_a_signed_in_user_finds_the_install_page_in_the_overflow_menu(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('install.show'))
            ->assertOk()
            ->assertSee('data-test="overflow-install.account"', false)
            ->assertDontSee('data-test="header-nav-install"', false);
    }

    public function test_the_sitemap_lists_the_install_page(): void
    {
        $this->get(route('sitemap.part', ['part' => 'static']))
            ->assertOk()
            ->assertSee(route('install.show'), false);
    }
}
