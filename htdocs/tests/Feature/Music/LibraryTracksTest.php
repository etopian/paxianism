<?php

declare(strict_types=1);

namespace Tests\Feature\Music;

use App\Livewire\Library\Tracks as LibraryTracks;
use App\Models\Track;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Livewire\Livewire;
use Tests\Support\PersonaTest;
use Tests\TestCase;

class LibraryTracksTest extends TestCase
{
    use RefreshDatabase;

    public function test_route_requires_authentication(): void
    {
        $this->get(route('library.tracks'))
            ->assertRedirect(route('login'));
    }

    public function test_renders_for_authenticated_user(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        Livewire::test(LibraryTracks::class)
            ->assertOk()
            ->assertSee('Your tracks');
    }

    public function test_the_empty_library_has_no_noise_text(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        // The header already carries the "Upload" button, so the
        // empty state does not repeat it in a line of text.
        Livewire::test(LibraryTracks::class)
            ->assertOk()
            ->assertDontSee("You haven't uploaded anything yet.")
            ->assertDontSee('Upload your first track');
    }

    public function test_shows_only_auth_users_own_tracks(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();
        Track::factory()->for(PersonaTest::personaOf($me))->create(['title' => 'Mine', 'is_public' => true]);
        Track::factory()->for(PersonaTest::personaOf($other))->create(['title' => 'Theirs', 'is_public' => true]);

        $this->actingAs($me);

        Livewire::test(LibraryTracks::class)
            ->assertSee('Mine')
            ->assertDontSee('Theirs');
    }

    public function test_shows_both_public_and_private_tracks(): void
    {
        $me = User::factory()->create();
        Track::factory()->for(PersonaTest::personaOf($me))->create(['title' => 'Public Mine', 'is_public' => true]);
        Track::factory()->for(PersonaTest::personaOf($me))->create(['title' => 'Private Mine', 'is_public' => false]);

        $this->actingAs($me);

        Livewire::test(LibraryTracks::class)
            ->assertSee('Public Mine')
            ->assertSee('Private Mine');
    }

    public function test_pagination_present_when_more_than_per_page(): void
    {
        $me = User::factory()->create();
        Track::factory()->for(PersonaTest::personaOf($me))->count(13)->create();

        $this->actingAs($me);

        $paginator = Livewire::test(LibraryTracks::class)->viewData('tracks');

        $this->assertSame(13, $paginator->total());
        $this->assertSame(2, $paginator->lastPage());
    }

    public function test_empty_state_for_user_with_no_tracks(): void
    {
        $me = User::factory()->create();

        $this->actingAs($me);

        // The header already carries the "Upload" button, so the
        // empty state does not repeat it in a line of text.
        Livewire::test(LibraryTracks::class)
            ->assertDontSee("haven't uploaded anything yet")
            ->assertSee('Upload');
    }

    public function test_component_self_aborts_403_if_reached_unauthenticated(): void
    {
        // No actingAs() — Auth::id() will be null. The component's
        // mount() must abort.
        $this->assertFalse(Auth::check());

        Livewire::test(LibraryTracks::class)
            ->assertForbidden();
    }
}
