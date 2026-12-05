<?php

declare(strict_types=1);

namespace Tests\Feature\Layout;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The public "About" page (`/about`).
 *
 * It is the mission statement of the platform. It has to be
 * readable by a GUEST (a visitor who has never signed in) and it
 * has to be reachable from the header: for a guest it is an entry
 * in the bar, for a signed-in user it moves into the "More" popup
 * (the bar is for the destinations people live in).
 */
class AboutPageTest extends TestCase
{
    // The test creates accounts (the signed-in variants), and the
    // base TestCase does NOT reset the database -- a leaked user
    // breaks the prefix-search assertions in
    // `TracksShowTest::test_search_users_returns_matching_users`.
    use RefreshDatabase;

    public function test_a_guest_can_read_the_about_page(): void
    {
        $this->get(route('about'))
            ->assertOk()
            ->assertSee('About Paxianism')
            ->assertSee('Music with a conscience. Culture with a purpose.');
    }

    public function test_the_page_carries_the_mission_sections(): void
    {
        $this->get(route('about'))
            ->assertOk()
            ->assertSee('Our Mission')
            ->assertSee('Music Beyond Entertainment')
            ->assertSee('A Different Voice in a Changing Culture')
            ->assertSee('Our Vision')
            ->assertSee('Why Paxianism?')
            ->assertSee('Join the Movement')
            ->assertSee('Not just music. A voice for a better culture.');
    }

    public function test_the_page_explains_how_the_music_is_discovered(): void
    {
        $this->get(route('about'))
            ->assertOk()
            ->assertSee('Discovery Without Algorithms')
            ->assertSee('we believe music discovery should remain a human experience')
            ->assertSee('We do not use AI-driven recommendation systems')
            ->assertSee('Human curation')
            ->assertSee('Editorial selections')
            ->assertSee('We don’t push music down people’s throats. We give them the freedom to discover it themselves.');
    }

    public function test_the_page_lists_the_values(): void
    {
        $this->get(route('about'))
            ->assertOk()
            ->assertSee('Promotes dignity, respect, compassion, and human values.')
            ->assertSee('Gives meaningful expression to the realities and struggles of society.');
    }

    public function test_the_page_renders_on_the_landing_layout(): void
    {
        $response = $this->get(route('about'));

        $response->assertOk();

        // The landing layout carries the public header (and NOT the
        // in-app sidebar).
        $response->assertSee('data-test="app-header"', false);
        $response->assertDontSee('data-test="admin-sidebar"', false);
    }

    public function test_the_header_links_to_the_about_page_for_a_guest(): void
    {
        $this->get(route('about'))
            ->assertOk()
            ->assertSee('data-test="header-nav-about"', false)
            ->assertSee(route('about'), false);
    }

    public function test_a_signed_in_user_finds_the_about_page_in_the_overflow_menu(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('about'))
            ->assertOk()
            ->assertSee('data-test="overflow-about.account"', false)
            ->assertDontSee('data-test="header-nav-about"', false);
    }

    public function test_a_guest_is_offered_the_sign_up_call_to_action(): void
    {
        $this->get(route('about'))
            ->assertOk()
            ->assertSee('data-test="about-join-register"', false)
            ->assertSee('data-test="about-join-login"', false);
    }

    public function test_a_signed_in_user_is_offered_the_upload_call_to_action(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('about'))
            ->assertOk()
            ->assertSee('data-test="about-join-upload"', false)
            ->assertDontSee('data-test="about-join-register"', false);
    }

    public function test_the_sitemap_lists_the_about_page(): void
    {
        $this->get(route('sitemap.part', ['part' => 'static']))
            ->assertOk()
            ->assertSee(route('about'), false);
    }
}
