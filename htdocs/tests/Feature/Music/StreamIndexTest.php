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

/**
 * The STREAM (`/stream`) -- the feed of the latest public tracks.
 *
 * The CURATED list the visitors see before they sign in lives on
 * the front page (`/`, `App\Livewire\Home\Index`).
 */
class StreamIndexTest extends TestCase
{
    use RefreshDatabase;

    public function test_renders_for_guest(): void
    {
        Livewire::test(StreamIndex::class)
            ->assertOk()
            ->assertSee('Latest tracks');
    }

    public function test_renders_for_authenticated_user(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        Livewire::test(StreamIndex::class)
            ->assertOk()
            ->assertSee('Latest tracks');
    }

    public function test_the_stream_shows_the_latest_tracks(): void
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

    public function test_stream_index_route_renders_the_stream(): void
    {
        $this->get(route('stream.index'))
            ->assertOk()
            ->assertSee('Latest tracks');
    }

    public function test_the_stream_has_no_mission_hero(): void
    {
        // The hero belongs to the FRONT PAGE: it is written for
        // the visitor who has not signed in yet.
        Livewire::test(StreamIndex::class)
            ->assertDontSee('data-test="stream-hero"', false);
    }
}
