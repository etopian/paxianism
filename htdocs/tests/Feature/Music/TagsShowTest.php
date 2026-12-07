<?php

declare(strict_types=1);

namespace Tests\Feature\Music;

use App\Livewire\Tags\Show as TagShow;
use App\Models\Track;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\PersonaTest;
use Tests\TestCase;

class TagsShowTest extends TestCase
{
    use RefreshDatabase;

    public function test_tag_page_renders(): void
    {
        $owner = User::factory()->create();
        Track::factory()->for(PersonaTest::personaOf($owner))->create([
            'title' => 'A',
            'tags' => ['rock'],
            'is_public' => true,
        ]);

        Livewire::test(TagShow::class, ['tag' => 'rock'])
            ->assertOk()
            ->assertSee('rock')
            ->assertSee('A');
    }

    public function test_tag_page_excludes_private_tracks(): void
    {
        $owner = User::factory()->create();
        Track::factory()->for(PersonaTest::personaOf($owner))->create(['title' => 'Pub', 'tags' => ['rock'], 'is_public' => true]);
        Track::factory()->for(PersonaTest::personaOf($owner))->create(['title' => 'Priv', 'tags' => ['rock'], 'is_public' => false]);

        Livewire::test(TagShow::class, ['tag' => 'rock'])
            ->assertSee('Pub')
            ->assertDontSee('Priv');
    }

    public function test_tag_page_empty_state_for_no_matches(): void
    {
        Livewire::test(TagShow::class, ['tag' => 'unknown'])
            ->assertSee('No public tracks tagged with this yet');
    }

    public function test_tag_route_works(): void
    {
        $owner = User::factory()->create();
        Track::factory()->for(PersonaTest::personaOf($owner))->create([
            'title' => 'Trk',
            'tags' => ['indie'],
            'is_public' => true,
        ]);

        $this->get(route('tags.show', ['tag' => 'indie']))
            ->assertOk()
            ->assertSee('Trk');
    }

    public function test_pagination_present_when_many_tracks(): void
    {
        $owner = User::factory()->create();
        Track::factory()->for(PersonaTest::personaOf($owner))->count(13)->create([
            'tags' => ['indie'],
            'is_public' => true,
        ]);

        $paginator = Livewire::test(TagShow::class, ['tag' => 'indie'])
            ->viewData('tracks');

        $this->assertSame(13, $paginator->total());
        $this->assertSame(2, $paginator->lastPage());
    }
}
