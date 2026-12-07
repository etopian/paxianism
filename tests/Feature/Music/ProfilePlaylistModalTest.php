<?php

declare(strict_types=1);

namespace Tests\Feature\Music;

use App\Livewire\Profiles\Show as ProfileShow;
use App\Models\Playlist;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\PersonaTest;
use Tests\TestCase;

/**
 * The create modal on the profile's "Playlists" and "Albums" tabs.
 *
 * The modal creates the row in place -- no separate page, no
 * redirect -- and it is owner-only.
 */
class ProfilePlaylistModalTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_owner_sees_a_create_button_on_the_playlists_tab(): void
    {
        $user = User::factory()->create(['username' => 'artist']);
        Playlist::factory()->for(PersonaTest::personaOf($user))->create(['title' => 'Road Trip']);

        $this->actingAs($user)
            ->get('/p/'.PersonaTest::personaOf($user)->slug.'/sets')
            ->assertOk()
            ->assertSee('data-test="profile-playlists-add-button"', false);
    }

    public function test_the_owner_sees_a_create_button_on_the_albums_tab(): void
    {
        $user = User::factory()->create(['username' => 'artist']);
        Playlist::factory()->for(PersonaTest::personaOf($user))->album()->create(['title' => 'Midnight Diaries']);

        $this->actingAs($user)
            ->get('/p/'.PersonaTest::personaOf($user)->slug.'/albums')
            ->assertOk()
            ->assertSee('data-test="profile-albums-add-button"', false);
    }

    public function test_a_guest_sees_no_create_button(): void
    {
        $user = User::factory()->create(['username' => 'artist']);

        $this->get('/p/'.PersonaTest::personaOf($user)->slug.'/sets')
            ->assertOk()
            ->assertDontSee('data-test="profile-playlists-add-button"', false);

        $this->get('/p/'.PersonaTest::personaOf($user)->slug.'/albums')
            ->assertOk()
            ->assertDontSee('data-test="profile-albums-add-button"', false);
    }

    public function test_the_empty_state_has_a_real_button_and_no_text(): void
    {
        $user = User::factory()->create(['username' => 'artist']);

        $html = (string) $this->actingAs($user)
            ->get('/p/'.PersonaTest::personaOf($user)->slug.'/sets')
            ->assertOk()
            ->getContent();

        // A button, not a link to the old create page.
        $this->assertStringContainsString('data-test="profile-playlists-empty-add"', $html);
        $this->assertStringNotContainsString('route(\'playlists.create\')', $html);

        // ONLY the button: an owner with no playlists gets no
        // "you haven't created anything" text either.
        $this->assertStringNotContainsString("You haven't created any playlists yet.", $html);

        $html = (string) $this->actingAs($user)
            ->get('/p/'.PersonaTest::personaOf($user)->slug.'/albums')
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('data-test="profile-albums-empty-add"', $html);
        $this->assertStringNotContainsString('route(\'albums.create\')', $html);
        $this->assertStringNotContainsString("You haven't released any albums yet.", $html);
    }

    public function test_the_empty_tracks_tab_has_only_the_upload_button(): void
    {
        $user = User::factory()->create(['username' => 'artist']);

        $html = (string) $this->actingAs($user)
            ->get('/p/'.PersonaTest::personaOf($user)->slug.'/tracks')
            ->assertOk()
            ->getContent();

        // ONLY the button: an owner with no tracks gets no "you
        // haven't uploaded anything" text either.
        $this->assertStringContainsString('data-test="profile-tracks-empty-add"', $html);
        $this->assertStringNotContainsString("You haven't uploaded anything yet.", $html);
    }

    public function test_a_guest_still_gets_the_quiet_tracks_line(): void
    {
        $user = User::factory()->create(['username' => 'artist']);

        $this->get('/p/'.PersonaTest::personaOf($user)->slug.'/tracks')
            ->assertOk()
            ->assertSee('No public tracks yet.');
    }

    public function test_a_guest_still_gets_an_empty_state_line(): void
    {
        // A visitor has no create button; without the line the tab
        // would be silently blank.
        $user = User::factory()->create(['username' => 'artist']);

        $this->get('/p/'.PersonaTest::personaOf($user)->slug.'/sets')
            ->assertOk()
            ->assertSee('No public playlists yet.');

        $this->get('/p/'.PersonaTest::personaOf($user)->slug.'/albums')
            ->assertOk()
            ->assertSee('No public albums yet.');
    }

    public function test_the_modal_opens_in_the_playlist_flavour(): void
    {
        $user = User::factory()->create(['username' => 'artist']);

        Livewire::actingAs($user)
            ->test(ProfileShow::class, ['persona' => PersonaTest::personaOf($user), 'tab' => 'sets'])
            ->assertSet('showPlaylistModal', false)
            ->call('openPlaylistModal')
            ->assertSet('showPlaylistModal', true)
            ->assertSet('creatingAlbum', false)
            ->assertSet('playlistTitle', '')
            ->assertSet('playlistIsPublic', true);
    }

    public function test_the_modal_opens_in_the_album_flavour(): void
    {
        $user = User::factory()->create(['username' => 'artist']);

        Livewire::actingAs($user)
            ->test(ProfileShow::class, ['persona' => PersonaTest::personaOf($user), 'tab' => 'albums'])
            ->call('openPlaylistModal', true)
            ->assertSet('showPlaylistModal', true)
            ->assertSet('creatingAlbum', true);
    }

    public function test_a_non_owner_cannot_open_the_modal(): void
    {
        $user = User::factory()->create(['username' => 'artist']);
        $other = User::factory()->create(['username' => 'someone-else']);

        Livewire::actingAs($other)
            ->test(ProfileShow::class, ['persona' => PersonaTest::personaOf($user), 'tab' => 'sets'])
            ->call('openPlaylistModal')
            ->assertSet('showPlaylistModal', false);
    }

    public function test_a_guest_cannot_open_the_modal(): void
    {
        $user = User::factory()->create(['username' => 'artist']);

        Livewire::test(ProfileShow::class, ['persona' => PersonaTest::personaOf($user), 'tab' => 'sets'])
            ->call('openPlaylistModal')
            ->assertSet('showPlaylistModal', false);
    }

    public function test_the_modal_creates_a_playlist(): void
    {
        $user = User::factory()->create(['username' => 'artist']);

        Livewire::actingAs($user)
            ->test(ProfileShow::class, ['persona' => PersonaTest::personaOf($user), 'tab' => 'sets'])
            ->call('openPlaylistModal')
            ->set('playlistTitle', 'Late night drives')
            ->set('playlistDescription', 'The 2am ones.')
            ->set('playlistIsPublic', true)
            ->call('savePlaylist')
            ->assertHasNoErrors()
            ->assertSet('showPlaylistModal', false);

        $playlist = Playlist::query()->first();

        $this->assertNotNull($playlist);
        $this->assertSame('Late night drives', $playlist->title);
        $this->assertSame('The 2am ones.', $playlist->description);
        $this->assertTrue($playlist->is_public);
        $this->assertFalse($playlist->is_album);
        $this->assertNull($playlist->release_date);
        $this->assertSame(PersonaTest::personaOf($user)->id, $playlist->persona_id);
    }

    public function test_the_modal_creates_an_album(): void
    {
        $user = User::factory()->create(['username' => 'artist']);

        Livewire::actingAs($user)
            ->test(ProfileShow::class, ['persona' => PersonaTest::personaOf($user), 'tab' => 'albums'])
            ->call('openPlaylistModal', true)
            ->set('playlistTitle', 'Midnight Diaries')
            ->set('playlistReleaseDate', '2026-11-14')
            ->call('savePlaylist')
            ->assertHasNoErrors()
            ->assertSet('showPlaylistModal', false);

        $album = Playlist::query()->first();

        $this->assertNotNull($album);
        $this->assertSame('Midnight Diaries', $album->title);
        $this->assertTrue($album->is_album);
        $this->assertSame('2026-11-14', $album->release_date?->format('Y-m-d'));
    }

    public function test_a_playlist_created_through_the_modal_shows_up_on_the_tab(): void
    {
        $user = User::factory()->create(['username' => 'artist']);

        Livewire::actingAs($user)
            ->test(ProfileShow::class, ['persona' => PersonaTest::personaOf($user), 'tab' => 'sets'])
            ->call('openPlaylistModal')
            ->set('playlistTitle', 'Late night drives')
            ->call('savePlaylist');

        $html = (string) $this->actingAs($user)
            ->get('/p/'.PersonaTest::personaOf($user)->slug.'/sets')
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('Late night drives', $html);
    }

    public function test_the_title_is_required(): void
    {
        $user = User::factory()->create(['username' => 'artist']);

        Livewire::actingAs($user)
            ->test(ProfileShow::class, ['persona' => PersonaTest::personaOf($user), 'tab' => 'sets'])
            ->call('openPlaylistModal')
            ->call('savePlaylist')
            ->assertHasErrors(['playlistTitle']);

        $this->assertSame(0, Playlist::query()->count());
    }

    public function test_a_non_owner_cannot_create_a_playlist(): void
    {
        $user = User::factory()->create(['username' => 'artist']);
        $other = User::factory()->create(['username' => 'someone-else']);

        Livewire::actingAs($other)
            ->test(ProfileShow::class, ['persona' => PersonaTest::personaOf($user), 'tab' => 'sets'])
            ->call('savePlaylist')
            ->assertSet('showPlaylistModal', false);

        $this->assertSame(0, Playlist::query()->count());
    }

    public function test_a_guest_cannot_create_a_playlist(): void
    {
        $user = User::factory()->create(['username' => 'artist']);

        Livewire::test(ProfileShow::class, ['persona' => PersonaTest::personaOf($user), 'tab' => 'sets'])
            ->call('savePlaylist');

        $this->assertSame(0, Playlist::query()->count());
    }
}
