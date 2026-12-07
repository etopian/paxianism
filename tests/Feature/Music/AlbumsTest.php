<?php

declare(strict_types=1);

namespace Tests\Feature\Music;

use App\Livewire\Playlists\Edit as PlaylistEdit;
use App\Livewire\Playlists\Show as PlaylistShow;
use App\Models\Playlist;
use App\Models\Track;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\PersonaTest;
use Tests\TestCase;

/**
 * The albums: a release is a playlist row with the `is_album`
 * flag, so it reuses the whole playlist machinery.
 */
class AlbumsTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_profile_tab_lists_the_albums(): void
    {
        $user = User::factory()->create(['username' => 'artist']);
        $persona = PersonaTest::personaOf($user);
        $album = Playlist::factory()->for(PersonaTest::personaOf($user))->album()->create([
            'title' => 'Night Drive',
            'release_date' => '2024-03-01',
        ]);

        $html = (string) $this->get('/p/'.PersonaTest::personaOf($user)->slug.'/albums')
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('Night Drive', $html);
        $this->assertStringContainsString('data-test="profile-album-row"', $html);
        $this->assertStringContainsString('2024', $html);
        $this->assertStringContainsString(
            route('albums.show', ['persona' => $persona, 'playlist' => $album->slug]),
            $html,
        );
    }

    public function test_the_playlists_tab_does_not_list_the_albums(): void
    {
        $user = User::factory()->create(['username' => 'artist']);
        $persona = PersonaTest::personaOf($user);
        Playlist::factory()->for(PersonaTest::personaOf($user))->album()->create(['title' => 'Night Drive']);
        Playlist::factory()->for(PersonaTest::personaOf($user))->create(['title' => 'Road Trip']);

        $html = (string) $this->get('/p/'.PersonaTest::personaOf($user)->slug.'/sets')
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('Road Trip', $html);
        $this->assertStringNotContainsString('Night Drive', $html);
    }

    public function test_the_album_page_renders(): void
    {
        $user = User::factory()->create(['username' => 'artist']);
        $persona = PersonaTest::personaOf($user);
        $album = Playlist::factory()->for(PersonaTest::personaOf($user))->album()->create([
            'title' => 'Night Drive',
            'release_date' => '2024-03-01',
        ]);
        $track = Track::factory()->create(['title' => 'Midnight Run']);

        $album->tracks()->attach($track->id, ['position' => 1]);

        $this->get(route('albums.show', ['persona' => $persona, 'playlist' => $album->slug]))
            ->assertOk()
            ->assertSee('Night Drive')
            ->assertSee('Midnight Run')
            ->assertSee('2024');
    }

    public function test_the_album_page_404s_for_a_playlist(): void
    {
        $user = User::factory()->create(['username' => 'artist']);
        $persona = PersonaTest::personaOf($user);
        $playlist = Playlist::factory()->for(PersonaTest::personaOf($user))->create(['title' => 'Road Trip']);

        $this->get(route('albums.show', ['persona' => $persona, 'playlist' => $playlist->slug]))
            ->assertNotFound();
    }

    public function test_a_private_album_is_hidden_from_other_people(): void
    {
        $user = User::factory()->create(['username' => 'artist']);
        $persona = PersonaTest::personaOf($user);
        $album = Playlist::factory()->for(PersonaTest::personaOf($user))->album()->private()->create(['title' => 'Secret']);

        $this->get(route('albums.show', ['persona' => $persona, 'playlist' => $album->slug]))
            ->assertNotFound();

        $this->actingAs($user)
            ->get(route('albums.show', ['persona' => $persona, 'playlist' => $album->slug]))
            ->assertOk();
    }

    public function test_the_owner_can_create_an_album(): void
    {
        $user = User::factory()->create(['username' => 'artist']);
        $persona = PersonaTest::personaOf($user);

        Livewire::actingAs($user)
            ->test(PlaylistEdit::class, ['album' => true])
            ->assertSet('isAlbum', true)
            ->set('title', 'Night Drive')
            ->set('description', 'The second record.')
            ->set('releaseDate', '2024-03-01')
            ->call('save')
            ->assertHasNoErrors();

        $album = Playlist::query()->where('is_album', true)->first();

        $this->assertNotNull($album);
        $this->assertSame('Night Drive', $album->title);
        $this->assertSame('2024-03-01', $album->release_date?->format('Y-m-d'));
        $this->assertTrue($album->persona->isManagedBy($user));
    }

    public function test_the_create_page_is_the_album_flavour(): void
    {
        $user = User::factory()->create(['username' => 'artist']);
        $persona = PersonaTest::personaOf($user);

        Livewire::actingAs($user)
            ->test(PlaylistEdit::class)
            ->assertSet('isAlbum', false); // the plain playlist page

        $this->actingAs($user)
            ->get(route('albums.create'))
            ->assertOk()
            ->assertSee('Release date');
    }

    public function test_the_owner_can_edit_an_album(): void
    {
        $user = User::factory()->create(['username' => 'artist']);
        $persona = PersonaTest::personaOf($user);
        $album = Playlist::factory()->for(PersonaTest::personaOf($user))->album()->create([
            'title' => 'Night Drive',
            'release_date' => '2024-03-01',
        ]);

        Livewire::actingAs($user)
            ->test(PlaylistEdit::class, ['playlist' => $album, 'persona' => PersonaTest::personaOf($user), 'album' => true])
            ->assertSet('isAlbum', true)
            ->assertSet('title', 'Night Drive')
            ->set('title', 'Night Drive II')
            ->set('releaseDate', '2025-09-12')
            ->call('save')
            ->assertHasNoErrors();

        $album->refresh();

        $this->assertSame('Night Drive II', $album->title);
        $this->assertSame('2025-09-12', $album->release_date?->format('Y-m-d'));
    }

    public function test_an_album_cannot_be_edited_through_the_playlist_url(): void
    {
        $user = User::factory()->create(['username' => 'artist']);
        $persona = PersonaTest::personaOf($user);
        $album = Playlist::factory()->for(PersonaTest::personaOf($user))->album()->create(['title' => 'Night Drive']);

        $this->actingAs($user)
            ->get(route('playlists.edit', ['persona' => $persona, 'playlist' => $album->slug]))
            ->assertNotFound();
    }

    public function test_somebody_elses_album_cannot_be_edited(): void
    {
        $user = User::factory()->create(['username' => 'artist']);
        $persona = PersonaTest::personaOf($user);
        $other = User::factory()->create(['username' => 'someone-else']);
        $album = Playlist::factory()->for(PersonaTest::personaOf($other))->album()->create(['title' => 'Not yours']);

        $this->actingAs($user)
            ->get(route('albums.edit', ['persona' => PersonaTest::personaOf($other), 'playlist' => $album->slug]))
            ->assertForbidden();
    }

    public function test_the_album_page_uses_the_album_wording(): void
    {
        $user = User::factory()->create(['username' => 'artist']);
        $persona = PersonaTest::personaOf($user);
        $album = Playlist::factory()->for(PersonaTest::personaOf($user))->album()->create(['title' => 'Night Drive']);

        $html = (string) $this->actingAs($user)
            ->get(route('albums.show', ['persona' => $persona, 'playlist' => $album->slug]))
            ->assertOk()
            ->getContent();

        // The share / edit / delete labels speak about the album.
        $this->assertStringContainsString('Share album', $html);
        $this->assertStringContainsString('Edit album', $html);
        $this->assertStringContainsString('Delete album', $html);
    }

    public function test_the_album_page_shares_the_album_url(): void
    {
        $user = User::factory()->create(['username' => 'artist']);
        $persona = PersonaTest::personaOf($user);
        $album = Playlist::factory()->for(PersonaTest::personaOf($user))->album()->create(['title' => 'Night Drive']);

        $html = (string) $this->actingAs($user)
            ->get(route('albums.show', ['persona' => $persona, 'playlist' => $album->slug]))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString(
            route('albums.show', ['persona' => $persona, 'playlist' => $album->slug]),
            $html,
        );
        $this->assertStringNotContainsString(
            route('playlists.show', ['persona' => $persona, 'playlist' => $album->slug]),
            $html,
        );
    }

    public function test_the_album_page_title_says_album(): void
    {
        $user = User::factory()->create(['username' => 'artist']);
        $persona = PersonaTest::personaOf($user);
        $album = Playlist::factory()->for(PersonaTest::personaOf($user))->album()->create(['title' => 'Night Drive']);

        $component = Livewire::test(PlaylistShow::class, ['persona' => PersonaTest::personaOf($user), 'playlist' => $album, 'album' => true]);

        $this->assertSame('Album', $component->instance()->title());

        // A playlist keeps its own title.
        $playlist = Playlist::factory()->for(PersonaTest::personaOf($user))->create(['title' => 'Road Trip']);

        $component = Livewire::test(PlaylistShow::class, ['persona' => PersonaTest::personaOf($user), 'playlist' => $playlist]);

        $this->assertSame('Playlist', $component->instance()->title());

        // The rendered page carries the title too. The page's
        // `<title>` is the SEO one: the name of the release, the
        // word that says whether it is an album or a playlist, and
        // the artist.
        $this->get(route('albums.show', ['persona' => $persona, 'playlist' => $album->slug]))
            ->assertSee('Night Drive (Album) by', false);

        $this->get(route('playlists.show', ['persona' => $persona, 'playlist' => $playlist->slug]))
            ->assertSee('Road Trip (Playlist) by', false);
    }
}
