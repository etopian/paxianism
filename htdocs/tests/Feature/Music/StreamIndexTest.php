<?php

declare(strict_types=1);

namespace Tests\Feature\Music;

use App\Livewire\Stream\Index as StreamIndex;
use App\Models\Track;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\PersonaTest;
use Tests\TestCase;

class StreamIndexTest extends TestCase
{
    use RefreshDatabase;

    public function test_renders_for_guest(): void
    {
        Livewire::test(StreamIndex::class)
            ->assertOk()
            ->assertSee('Featured tracks');
    }

    public function test_renders_for_authenticated_user(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        Livewire::test(StreamIndex::class)
            ->assertOk()
            ->assertSee('Latest tracks');
    }

    public function test_only_public_tracks_are_shown(): void
    {
        $uploader = User::factory()->create();
        Track::factory()->for(PersonaTest::personaOf($uploader))->create(['title' => 'Public One', 'is_public' => true, 'is_promoted' => true]);
        Track::factory()->for(PersonaTest::personaOf($uploader))->create(['title' => 'Private One', 'is_public' => false, 'is_promoted' => true]);

        Livewire::test(StreamIndex::class)
            ->assertSee('Public One')
            ->assertDontSee('Private One');
    }

    public function test_tracks_are_ordered_latest_first(): void
    {
        $uploader = User::factory()->create();
        $old = Track::factory()->for(PersonaTest::personaOf($uploader))->create([
            'title' => 'Older Track',
            'created_at' => now()->subDays(7),
        ]);
        $new = Track::factory()->for(PersonaTest::personaOf($uploader))->create([
            'title' => 'Newer Track',
            'created_at' => now(),
        ]);

        $component = Livewire::actingAs($uploader)->test(StreamIndex::class);

        $trackIds = collect($component->viewData('tracks')->items())
            ->map(fn (Track $t): int => $t->id)
            ->all();

        // Newer first, older second.
        $this->assertSame([$new->id, $old->id], $trackIds);
    }

    public function test_pagination_present_when_more_than_per_page(): void
    {
        $uploader = User::factory()->create();
        // PER_PAGE is 12 in the component; create 13.
        Track::factory()->for(PersonaTest::personaOf($uploader))->count(13)->create();

        $component = Livewire::actingAs($uploader)->test(StreamIndex::class);
        $paginator = $component->viewData('tracks');

        $this->assertSame(13, $paginator->total());
        $this->assertSame(12, $paginator->perPage());
        $this->assertSame(2, $paginator->lastPage());
    }

    public function test_home_route_renders_stream_component(): void
    {
        $this->get(route('home'))
            ->assertOk()
            ->assertSee('Featured tracks');
    }

    public function test_stream_index_route_renders_stream_component(): void
    {
        $this->get(route('stream.index'))
            ->assertOk()
            ->assertSee('Featured tracks');
    }

    public function test_guest_sees_the_mission_hero(): void
    {
        Livewire::test(StreamIndex::class)
            ->assertSee('Music with a conscience.')
            ->assertSee('Culture with a purpose.')
            ->assertSee('Create account');
    }

    public function test_the_hero_carries_the_logo_the_mission_and_a_way_to_the_about_page(): void
    {
        Livewire::test(StreamIndex::class)
            ->assertSee('data-test="stream-hero-logo"', false)
            ->assertSee('paxianism-logo.png', false)
            ->assertSee('data-test="stream-hero-about"', false)
            ->assertSee(route('about'), false);
    }

    public function test_the_hero_can_be_dismissed_and_the_state_is_kept_in_the_storage(): void
    {
        $html = Livewire::test(StreamIndex::class)->html();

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
        $html = Livewire::test(StreamIndex::class)->html();

        // The banner fades and slides when it is hidden and when it
        // comes back.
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

        Livewire::test(StreamIndex::class)
            ->assertDontSee('Music with a conscience.')
            ->assertDontSee('data-test="stream-hero"', false);
    }
}
