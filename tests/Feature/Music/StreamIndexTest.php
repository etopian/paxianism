<?php

declare(strict_types=1);

namespace Tests\Feature\Music;

use App\Livewire\Stream\Index as StreamIndex;
use App\Models\Track;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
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
        Track::factory()->for($uploader)->create(['title' => 'Public One', 'is_public' => true, 'is_promoted' => true]);
        Track::factory()->for($uploader)->create(['title' => 'Private One', 'is_public' => false, 'is_promoted' => true]);

        Livewire::test(StreamIndex::class)
            ->assertSee('Public One')
            ->assertDontSee('Private One');
    }

    public function test_tracks_are_ordered_latest_first(): void
    {
        $uploader = User::factory()->create();
        $old = Track::factory()->for($uploader)->create([
            'title' => 'Older Track',
            'created_at' => now()->subDays(7),
        ]);
        $new = Track::factory()->for($uploader)->create([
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
        Track::factory()->for($uploader)->count(13)->create();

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

    public function test_guest_sees_listen_now_hero(): void
    {
        Livewire::test(StreamIndex::class)
            ->assertSee('Listen now')
            ->assertSee('Create account');
    }

    public function test_authenticated_user_does_not_see_listen_now_hero(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        Livewire::test(StreamIndex::class)
            ->assertDontSee('Listen now');
    }
}
