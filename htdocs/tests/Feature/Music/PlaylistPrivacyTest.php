<?php

declare(strict_types=1);

namespace Tests\Feature\Music;

use App\Models\Playlist;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\PersonaTest;
use Tests\TestCase;

use function route;

/**
 * The privacy of a PRIVATE playlist: it hides from every listing a
 * visitor can see, and its page is a 404 -- never a blank page, a
 * 403 that confirms the existence, or an empty tab.
 *
 * An album is a playlist row (`is_album`), so the same rule covers
 * it: a private album hides from the profile's Albums tab and its
 * album page 404s.
 */
class PlaylistPrivacyTest extends TestCase
{
    use RefreshDatabase;

    public function test_private_playlists_do_not_appear_on_the_profile_for_a_guest(): void
    {
        $persona = PersonaTest::personaOf(User::factory()->create());

        Playlist::factory()->for($persona, 'persona')->create(['title' => 'Public Set', 'is_public' => true]);
        Playlist::factory()->for($persona, 'persona')->create(['title' => 'Secret Set', 'is_public' => false]);

        $html = (string) $this->get(route('persona.show', ['persona' => $persona->slug, 'tab' => 'sets']))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('Public Set', $html);
        $this->assertStringNotContainsString('Secret Set', $html);
    }

    public function test_private_playlists_do_not_appear_on_the_profile_for_another_user(): void
    {
        $persona = PersonaTest::personaOf(User::factory()->create());

        Playlist::factory()->for($persona, 'persona')->create(['title' => 'Public Set', 'is_public' => true]);
        Playlist::factory()->for($persona, 'persona')->create(['title' => 'Secret Set', 'is_public' => false]);

        $html = (string) $this->actingAs(User::factory()->create())
            ->get(route('persona.show', ['persona' => $persona->slug, 'tab' => 'sets']))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('Public Set', $html);
        $this->assertStringNotContainsString('Secret Set', $html);
    }

    public function test_the_owner_still_sees_their_private_playlists_on_the_profile(): void
    {
        $owner = User::factory()->create();
        $persona = PersonaTest::personaOf($owner);

        Playlist::factory()->for($persona, 'persona')->create(['title' => 'Public Set', 'is_public' => true]);
        Playlist::factory()->for($persona, 'persona')->create(['title' => 'Secret Set', 'is_public' => false]);

        $html = (string) $this->actingAs($owner)
            ->get(route('persona.show', ['persona' => $persona->slug, 'tab' => 'sets']))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('Public Set', $html);
        $this->assertStringContainsString('Secret Set', $html);
    }

    public function test_private_albums_do_not_appear_on_the_profile_for_a_guest(): void
    {
        $persona = PersonaTest::personaOf(User::factory()->create());

        Playlist::factory()->for($persona, 'persona')->album()->create(['title' => 'Public Album', 'is_public' => true]);
        Playlist::factory()->for($persona, 'persona')->album()->create(['title' => 'Secret Album', 'is_public' => false]);

        $html = (string) $this->get(route('persona.show', ['persona' => $persona->slug, 'tab' => 'albums']))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('Public Album', $html);
        $this->assertStringNotContainsString('Secret Album', $html);
    }

    public function test_the_owner_still_sees_their_private_albums_on_the_profile(): void
    {
        $owner = User::factory()->create();
        $persona = PersonaTest::personaOf($owner);

        Playlist::factory()->for($persona, 'persona')->album()->create(['title' => 'Secret Album', 'is_public' => false]);

        $html = (string) $this->actingAs($owner)
            ->get(route('persona.show', ['persona' => $persona->slug, 'tab' => 'albums']))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('Secret Album', $html);
    }

    public function test_a_private_playlist_page_is_not_found_for_a_guest(): void
    {
        $persona = PersonaTest::personaOf(User::factory()->create());
        $private = Playlist::factory()->for($persona, 'persona')->create(['title' => 'Secret Set', 'is_public' => false]);

        $response = $this->get(route('playlists.show', ['persona' => $persona->slug, 'playlist' => $private->slug]));

        // A NOT FOUND, and a page that actually RENDERS (the old
        // symptom was a blank page).
        $response->assertNotFound();
        $this->assertNotSame('', trim((string) $response->getContent()));
    }

    public function test_a_private_playlist_page_is_not_found_for_another_user(): void
    {
        $persona = PersonaTest::personaOf(User::factory()->create());
        $private = Playlist::factory()->for($persona, 'persona')->create(['title' => 'Secret Set', 'is_public' => false]);

        $this->actingAs(User::factory()->create())
            ->get(route('playlists.show', ['persona' => $persona->slug, 'playlist' => $private->slug]))
            ->assertNotFound();
    }

    public function test_a_private_playlist_page_still_renders_for_the_owner(): void
    {
        $owner = User::factory()->create();
        $persona = PersonaTest::personaOf($owner);
        $private = Playlist::factory()->for($persona, 'persona')->create(['title' => 'Secret Set', 'is_public' => false]);

        $this->actingAs($owner)
            ->get(route('playlists.show', ['persona' => $persona->slug, 'playlist' => $private->slug]))
            ->assertOk()
            ->assertSee('Secret Set');
    }

    public function test_a_private_album_page_is_not_found_for_a_guest(): void
    {
        $persona = PersonaTest::personaOf(User::factory()->create());
        $private = Playlist::factory()->for($persona, 'persona')->album()->create(['title' => 'Secret Album', 'is_public' => false]);

        $this->get(route('albums.show', ['persona' => $persona->slug, 'playlist' => $private->slug]))
            ->assertNotFound();
    }

    public function test_a_private_playlist_is_not_in_the_search_results(): void
    {
        $persona = PersonaTest::personaOf(User::factory()->create());

        Playlist::factory()->for($persona, 'persona')->create(['title' => 'Public Night Drive', 'is_public' => true]);
        Playlist::factory()->for($persona, 'persona')->create(['title' => 'Secret Night Drive', 'is_public' => false]);

        $this->get('/search?q=night+drive')
            ->assertOk()
            ->assertSee('Public Night Drive')
            ->assertDontSee('Secret Night Drive');
    }
}
