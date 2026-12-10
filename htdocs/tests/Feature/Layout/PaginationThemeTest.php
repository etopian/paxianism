<?php

declare(strict_types=1);

namespace Tests\Feature\Layout;

use App\Livewire\Profiles\Show as ProfileShow;
use App\Livewire\Stream\Index as StreamIndex;
use App\Livewire\Tags\Show as TagsShow;
use App\Models\Repost;
use App\Models\Track;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\PersonaTest;
use Tests\TestCase;

class PaginationThemeTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Laravel's stock pagination views are grey with blue focus rings,
     * which does not match the app's zinc/rose palette. The app ships
     * overridden views in `resources/views/vendor/`.
     */
    public function test_the_pagination_views_are_overridden_with_the_site_palette(): void
    {
        $views = [
            resource_path('views/vendor/pagination/tailwind.blade.php'),
            resource_path('views/vendor/livewire/tailwind.blade.php'),
            resource_path('views/vendor/livewire/simple-tailwind.blade.php'),
        ];

        foreach ($views as $view) {
            $this->assertFileExists($view);

            $contents = (string) file_get_contents($view);

            $this->assertStringContainsString('focus:ring-rose-500', $contents, "{$view} should use the rose focus ring");

            // No leftovers from the stock grey/blue palette.
            $this->assertStringNotContainsString('gray-', $contents, "{$view} should not use the grey palette");
            $this->assertStringNotContainsString('blue-', $contents, "{$view} should not use the blue palette");
        }

        // The full paginators highlight the current page with the accent.
        foreach (array_slice($views, 0, 2) as $view) {
            $this->assertStringContainsString('bg-rose-500', (string) file_get_contents($view));
        }
    }

    public function test_the_active_page_uses_the_rose_accent(): void
    {
        $uploader = User::factory()->create();
        Track::factory()->for(PersonaTest::personaOf($uploader))->count(13)->create();

        // Signed in: the feed shows the latest tracks. A visitor
        // (not signed in) sees the promoted tracks only.
        $html = Livewire::actingAs($uploader)->test(StreamIndex::class)->html();

        $this->assertStringContainsString('data-test="pagination-current"', $html);
        $this->assertStringContainsString('bg-rose-500', $html);
    }

    public function test_the_paginator_still_navigates(): void
    {
        $uploader = User::factory()->create();
        Track::factory()->for(PersonaTest::personaOf($uploader))->count(13)->create();

        Livewire::actingAs($uploader)
            ->test(StreamIndex::class)
            ->call('gotoPage', 2)
            ->assertOk()
            ->assertSet('paginators.page', 2);
    }

    // --------------------------------------------------------------
    // EVERY paginated page navigates IN PLACE
    // --------------------------------------------------------------
    // A component that paginates WITHOUT Livewire's `WithPagination`
    // falls back to Laravel's plain paginator view, whose page
    // numbers are real `<a href="?page=N">` links: clicking one
    // RELOADS the whole page. On the profile that reload also
    // dropped the visitor back onto the landing tab, because the
    // tab lives in the URL segment and `?page=N` drops it. The two
    // tests below pin that the tag facet and the profile tabs use
    // the Livewire view (`wire:click.prevent="gotoPage"` links)
    // instead -- the page numbers are REAL links now (they carry the
    // page in their href, so the URL can be shared), and Livewire
    // still intercepts the click and paginates IN PLACE.

    public function test_the_tag_page_paginates_in_place(): void
    {
        $uploader = User::factory()->create();
        Track::factory()
            ->for(PersonaTest::personaOf($uploader))
            ->count(13)
            ->create(['tags' => ['rock']]);

        $component = Livewire::test(TagsShow::class, ['tag' => 'rock']);
        $html = (string) $component->html();

        // The LIVEWIRE paginator: the page number is a link Livewire
        // intercepts.
        $this->assertStringContainsString('wire:click.prevent="gotoPage(2, \'page\')"', $html);
        $this->assertStringNotContainsString('rel="prev"', $html, 'The plain paginator (real links) must not render on the tag page');

        $component->call('gotoPage', 2)
            ->assertOk()
            ->assertSet('paginators.page', 2);
    }

    public function test_the_profile_tabs_paginate_in_place(): void
    {
        $owner = User::factory()->create();
        $ownerPersona = PersonaTest::personaOf($owner);

        Track::factory()->for($ownerPersona)->count(13)->create();

        // The reposts tab is the second paginated branch of the
        // profile view: thirteen tracks by another persona, all
        // reposted by the profile's persona.
        $stranger = User::factory()->create();
        $strangerTracks = Track::factory()
            ->for(PersonaTest::personaOf($stranger))
            ->count(13)
            ->create();
        foreach ($strangerTracks as $track) {
            Repost::create(['persona_id' => $ownerPersona->id, 'track_id' => $track->id]);
        }

        // The "Tracks" tab (the track-shaped branch).
        $tracks = Livewire::test(ProfileShow::class, ['persona' => $ownerPersona, 'tab' => 'tracks']);
        $tracksHtml = (string) $tracks->html();

        $this->assertStringContainsString('wire:click.prevent="gotoPage(2, \'page\')"', $tracksHtml);
        $this->assertStringNotContainsString('rel="prev"', $tracksHtml, 'The plain paginator (real links) must not render on the profile tabs');

        $tracks->call('gotoPage', 2)
            ->assertOk()
            ->assertSet('paginators.page', 2);

        // The "Reposts" tab (the repost-shaped branch).
        $reposts = Livewire::test(ProfileShow::class, ['persona' => $ownerPersona, 'tab' => 'reposts']);
        $repostsHtml = (string) $reposts->html();

        $this->assertStringContainsString('wire:click.prevent="gotoPage(2, \'page\')"', $repostsHtml);
        $this->assertStringNotContainsString('rel="prev"', $repostsHtml, 'The plain paginator (real links) must not render on the profile tabs');

        $reposts->call('gotoPage', 2)
            ->assertOk()
            ->assertSet('paginators.page', 2);
    }
}
