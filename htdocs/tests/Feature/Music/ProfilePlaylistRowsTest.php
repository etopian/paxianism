<?php

declare(strict_types=1);

namespace Tests\Feature\Music;

use App\Models\Playlist;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\PersonaTest;
use Tests\TestCase;

/**
 * The rows of the profile's "Albums" and "Playlists" tabs.
 *
 * A row carries the COVER (the playlist's banner), the title and
 * the two row actions: "Copy link" (client side) and "Edit" (the
 * owner only).
 */
class ProfilePlaylistRowsTest extends TestCase
{
    use RefreshDatabase;

    private function playlist(User $owner, array $attributes = []): Playlist
    {
        return Playlist::factory()
            ->for($owner->defaultPersona())
            ->create($attributes);
    }

    public function test_the_row_shows_the_cover(): void
    {
        $owner = User::factory()->create();
        $playlist = $this->playlist($owner, ['banner_path' => 'playlists/cover.jpg']);

        $this->actingAs($owner)
            ->get(route('persona.show', ['persona' => PersonaTest::personaOf($owner), 'tab' => 'sets']))
            ->assertOk()
            ->assertSee('profile-playlist-cover', false)
            ->assertSee('/storage/playlists/cover.jpg', false);
    }

    public function test_the_row_falls_back_to_a_placeholder_without_a_cover(): void
    {
        $owner = User::factory()->create();
        $playlist = $this->playlist($owner, ['banner_path' => null]);

        $this->actingAs($owner)
            ->get(route('persona.show', ['persona' => PersonaTest::personaOf($owner), 'tab' => 'sets']))
            ->assertOk()
            ->assertSee('profile-playlist-cover-placeholder', false)
            ->assertDontSee('data-test="profile-playlist-cover"', false);
    }

    public function test_the_row_carries_the_copy_link_button(): void
    {
        $owner = User::factory()->create();
        $playlist = $this->playlist($owner);

        $this->actingAs($owner)
            ->get(route('persona.show', ['persona' => PersonaTest::personaOf($owner), 'tab' => 'sets']))
            ->assertOk()
            ->assertSee('profile-playlist-copy-link', false)
            // The copy goes through the delegated listener in
            // `resources/js/app.js` -- the CSP-safe Alpine build
            // cannot call a global from an attribute.
            ->assertSee('data-copy-text=', false);
    }

    public function test_the_owner_sees_the_edit_link(): void
    {
        $owner = User::factory()->create();
        $playlist = $this->playlist($owner);

        $this->actingAs($owner)
            ->get(route('persona.show', ['persona' => PersonaTest::personaOf($owner), 'tab' => 'sets']))
            ->assertOk()
            ->assertSee('profile-playlist-edit', false)
            ->assertSee(route('playlists.edit', [
                'persona' => PersonaTest::personaOf($owner)->slug,
                'playlist' => $playlist->slug,
            ]), false);
    }

    public function test_a_visitor_does_not_see_the_edit_link(): void
    {
        $owner = User::factory()->create();
        $this->playlist($owner);

        $this->get(route('persona.show', ['persona' => PersonaTest::personaOf($owner), 'tab' => 'sets']))
            ->assertOk()
            ->assertDontSee('profile-playlist-edit', false)
            ->assertSee('profile-playlist-copy-link', false);
    }

    public function test_the_album_rows_carry_the_cover_and_the_actions(): void
    {
        $owner = User::factory()->create();
        $album = Playlist::factory()
            ->for($owner->defaultPersona())
            ->album()
            ->create(['banner_path' => 'playlists/album-cover.jpg']);

        $this->actingAs($owner)
            ->get(route('persona.show', ['persona' => PersonaTest::personaOf($owner), 'tab' => 'albums']))
            ->assertOk()
            ->assertSee('profile-album-cover', false)
            ->assertSee('/storage/playlists/album-cover.jpg', false)
            ->assertSee('profile-album-copy-link', false)
            ->assertSee('profile-album-edit', false);
    }

    public function test_the_edit_modal_shows_the_cover(): void
    {
        $owner = User::factory()->create();
        $playlist = $this->playlist($owner, ['banner_path' => 'playlists/cover.jpg']);

        $this->actingAs($owner)
            ->get(route('playlists.show', [
                'persona' => PersonaTest::personaOf($owner)->slug,
                'playlist' => $playlist->slug,
            ]))
            ->assertOk()
            ->assertSee('edit-playlist-cover', false)
            ->assertSee('/storage/playlists/cover.jpg', false);
    }
}
