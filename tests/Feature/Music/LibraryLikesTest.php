<?php

declare(strict_types=1);

namespace Tests\Feature\Music;

use App\Livewire\Library\Likes as LibraryLikes;
use App\Models\Like;
use App\Models\Track;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Livewire\Livewire;
use Tests\Support\PersonaTest;
use Tests\TestCase;

class LibraryLikesTest extends TestCase
{
    use RefreshDatabase;

    public function test_route_requires_authentication(): void
    {
        $this->get(route('library.likes'))
            ->assertRedirect(route('login'));
    }

    public function test_renders_for_authenticated_user(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        Livewire::test(LibraryLikes::class)
            ->assertOk()
            ->assertSee('Your likes');
    }

    public function test_shows_only_auth_users_own_likes(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();

        $mine = Track::factory()->for(PersonaTest::personaOf($other))->create(['title' => 'Liked By Me']);
        $theirs = Track::factory()->for(PersonaTest::personaOf($other))->create(['title' => 'Liked By Other']);

        Like::factory()->create(['persona_id' => PersonaTest::personaOf($me)->id, 'track_id' => $mine->id]);
        Like::factory()->create(['persona_id' => PersonaTest::personaOf($other)->id, 'track_id' => $theirs->id]);

        $this->actingAs($me);

        Livewire::test(LibraryLikes::class)
            ->assertSee('Liked By Me')
            ->assertDontSee('Liked By Other');
    }

    public function test_empty_state_for_user_with_no_likes(): void
    {
        $me = User::factory()->create();

        $this->actingAs($me);

        Livewire::test(LibraryLikes::class)
            ->assertSee("haven't liked anything yet");
    }

    public function test_pagination_present_when_more_than_per_page(): void
    {
        $me = User::factory()->create();
        $uploader = User::factory()->create();
        $tracks = Track::factory()->for(PersonaTest::personaOf($uploader))->count(13)->create();
        foreach ($tracks as $track) {
            Like::factory()->create(['persona_id' => PersonaTest::personaOf($me)->id, 'track_id' => $track->id]);
        }

        $this->actingAs($me);

        $paginator = Livewire::test(LibraryLikes::class)->viewData('tracks');

        $this->assertSame(13, $paginator->total());
        $this->assertSame(2, $paginator->lastPage());
    }

    public function test_component_self_aborts_403_if_reached_unauthenticated(): void
    {
        $this->assertFalse(Auth::check());

        Livewire::test(LibraryLikes::class)
            ->assertForbidden();
    }
}
