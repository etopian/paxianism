<?php

declare(strict_types=1);

namespace Tests\Feature\Layout;

use App\Livewire\Stream\Index as StreamIndex;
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
}
