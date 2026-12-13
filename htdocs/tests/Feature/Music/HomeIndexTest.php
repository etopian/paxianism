<?php

declare(strict_types=1);

namespace Tests\Feature\Music;

use App\Livewire\Home\Index as HomeIndex;
use App\Models\Playlist;
use App\Models\Track;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\PersonaTest;
use Tests\TestCase;

/**
 * The FRONT PAGE (`/`) -- the curated list of promoted tracks the
 * visitors see before they sign in, with the mission hero.
 *
 * The feed of the latest tracks lives on its own page
 * (`/stream`, `App\Livewire\Stream\Index`).
 */
class HomeIndexTest extends TestCase
{
    use RefreshDatabase;

    public function test_renders_for_guest(): void
    {
        Livewire::test(HomeIndex::class)
            ->assertOk()
            ->assertSee('Featured tracks');
    }

    public function test_only_the_promoted_tracks_are_shown(): void
    {
        $uploader = User::factory()->create();
        Track::factory()->for(PersonaTest::personaOf($uploader))->create(['title' => 'Featured One', 'is_promoted' => true]);
        Track::factory()->for(PersonaTest::personaOf($uploader))->create(['title' => 'Ordinary One', 'is_promoted' => false]);

        Livewire::test(HomeIndex::class)
            ->assertSee('Featured One')
            ->assertDontSee('Ordinary One');
    }

    public function test_a_private_promoted_track_is_not_shown(): void
    {
        $uploader = User::factory()->create();
        Track::factory()->for(PersonaTest::personaOf($uploader))->private()->promoted()->create(['title' => 'Secret One']);

        Livewire::test(HomeIndex::class)
            ->assertDontSee('Secret One');
    }

    public function test_the_list_is_empty_without_promoted_tracks(): void
    {
        $uploader = User::factory()->create();
        Track::factory()->for(PersonaTest::personaOf($uploader))->create(['title' => 'Ordinary One']);

        Livewire::test(HomeIndex::class)
            ->assertSee('No featured tracks yet')
            ->assertDontSee('Ordinary One');
    }

    public function test_the_promoted_tracks_keep_the_administrators_order(): void
    {
        $uploader = User::factory()->create();
        $persona = PersonaTest::personaOf($uploader);

        $first = Track::factory()->for($persona)->promoted()->create(['title' => 'First one', 'promoted_position' => 1]);
        $second = Track::factory()->for($persona)->promoted()->create(['title' => 'Second one', 'promoted_position' => 2]);

        $component = Livewire::test(HomeIndex::class);

        $trackIds = collect($component->viewData('tracks')->items())
            ->map(fn (Track $t): int => $t->id)
            ->all();

        $this->assertSame([$first->id, $second->id], $trackIds);
    }

    public function test_the_home_route_renders_the_front_page(): void
    {
        $this->get(route('home'))
            ->assertOk()
            ->assertSee('Featured tracks');
    }

    public function test_a_guest_sees_the_mission_hero(): void
    {
        Livewire::test(HomeIndex::class)
            ->assertSee('Music with a conscience.')
            ->assertSee('Culture with a purpose.')
            ->assertSee('Create account');
    }

    public function test_the_hero_comes_before_the_trending_row_and_the_feed(): void
    {
        // The page reads top-down: the mission hero first, the
        // "Hear what's trending" carousel beneath it, the featured
        // tracks beneath that.
        $artist = User::factory()->create();
        Playlist::factory()
            ->for(PersonaTest::personaOf($artist))
            ->album()
            ->create(['title' => 'Trending One', 'is_public' => true, 'is_trending' => true, 'trending_position' => 1]);

        $html = (string) $this->get('/')->assertOk()->getContent();

        $hero = strpos($html, 'data-test="stream-hero"');
        $trending = strpos($html, 'data-test="trending-albums"');
        $feed = strpos($html, 'Featured tracks');

        $this->assertNotFalse($hero);
        $this->assertNotFalse($trending);
        $this->assertNotFalse($feed);
        $this->assertLessThan($trending, $hero, 'The hero opens the page.');
        $this->assertLessThan($feed, $trending, 'The trending row sits between the hero and the feed.');
    }

    public function test_the_trending_row_opens_the_page_for_a_signed_in_user(): void
    {
        // A signed-in account sees no hero, so the trending row is
        // the first thing on their page.
        $artist = User::factory()->create();
        $viewer = User::factory()->create();
        Playlist::factory()
            ->for(PersonaTest::personaOf($artist))
            ->album()
            ->create(['title' => 'Trending One', 'is_public' => true, 'is_trending' => true, 'trending_position' => 1]);

        $html = (string) $this->actingAs($viewer)->get('/')->assertOk()->getContent();

        $trending = strpos($html, 'data-test="trending-albums"');
        $feed = strpos($html, 'Featured tracks');

        $this->assertNotFalse($trending);
        $this->assertLessThan($feed, $trending, 'Without a hero the trending row opens the page.');
        $this->assertStringNotContainsString('data-test="stream-hero"', $html);
    }

    public function test_the_hero_carries_the_logo_the_mission_and_a_way_to_the_about_page(): void
    {
        Livewire::test(HomeIndex::class)
            ->assertSee('data-test="stream-hero-logo"', false)
            ->assertSee('paxianism-logo.png', false)
            ->assertSee('data-test="stream-hero-about"', false)
            ->assertSee(route('about'), false);
    }

    public function test_the_hero_can_be_dismissed_and_the_state_is_kept_in_the_storage(): void
    {
        $html = Livewire::test(HomeIndex::class)->html();

        // The dismiss button ...
        $this->assertStringContainsString('data-test="stream-hero-dismiss"', $html);
        $this->assertStringContainsString('x-on:click="dismiss()"', $html);

        // ... the state it keeps (the `streamHero` Alpine store,
        // which writes the local storage) ...
        $this->assertStringContainsString('$store.streamHero.dismissed', $html);

        // The dismiss itself lives in a bundled module (the
        // CSP-safe build of Alpine cannot read a function body in
        // an attribute).
        $module = (string) file_get_contents(base_path('resources/js/stream-hero.js'));

        $this->assertStringContainsString("Alpine.store('streamHero').dismiss()", $module);
    }

    public function test_the_hero_is_animated(): void
    {
        $html = Livewire::test(HomeIndex::class)->html();

        // The banner fades and slides when it is hidden and when
        // it comes back.
        $this->assertStringContainsString('x-transition:enter', $html);
        $this->assertStringContainsString('x-transition:enter-start', $html);
        $this->assertStringContainsString('x-transition:leave', $html);
        $this->assertStringContainsString('x-transition:leave-end', $html);
    }

    public function test_a_guest_gets_the_button_that_brings_the_banner_back(): void
    {
        $this->get(route('home'))
            ->assertOk()
            ->assertSee('data-test="header-show-hero"', false)
            ->assertSee('$store.streamHero.restore()', false)
            ->assertSee('$store.streamHero.dismissed', false);
    }

    public function test_a_signed_in_user_does_not_get_the_banner_button(): void
    {
        // A signed-in user never sees the hero, so there would be
        // nothing to restore.
        $this->actingAs(User::factory()->create())
            ->get(route('home'))
            ->assertOk()
            ->assertDontSee('data-test="header-show-hero"', false);
    }

    public function test_authenticated_user_does_not_see_the_hero(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        Livewire::test(HomeIndex::class)
            ->assertDontSee('Music with a conscience.')
            ->assertDontSee('data-test="stream-hero"', false);
    }
}
