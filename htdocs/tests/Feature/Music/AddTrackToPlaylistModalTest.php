<?php

declare(strict_types=1);

namespace Tests\Feature\Music;

use App\Livewire\Playlists\AddTrackModal;
use App\Livewire\Stream\Index as StreamIndex;
use App\Models\Playlist;
use App\Models\Track;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\PersonaTest;
use Tests\TestCase;

/**
 * Coverage for the "add to playlist" modal:
 *
 *   - the "Add to playlist" item in the kebab menu of a track card
 *   - the layout-level modal: the playlist list, the add action
 *     and the "create a playlist and add the track" action
 */
class AddTrackToPlaylistModalTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_modal_opens_with_the_track_and_the_users_playlists(): void
    {
        $user = PersonaTest::actAs(User::factory()->create());
        $persona = PersonaTest::personaOf($user);

        $track = Track::factory()->for($persona)->create([
            'title' => 'Midnight Drive',
            'is_public' => true,
        ]);

        $playlist = Playlist::factory()->for($persona)->create(['title' => 'Road Trip']);

        $component = Livewire::actingAs($user)
            ->test(AddTrackModal::class)
            ->call('openForTrack', $track->id)
            ->assertSet('open', true)
            ->assertSet('trackTitle', 'Midnight Drive');

        $html = $component->html();

        $this->assertStringContainsString('data-test="add-track-to-playlist-modal"', $html);
        $this->assertStringContainsString('Road Trip', $html);
        $this->assertStringContainsString('data-test="add-track-to-playlist-create"', $html);
    }

    public function test_the_playlist_list_can_be_searched(): void
    {
        $user = PersonaTest::actAs(User::factory()->create());
        $persona = PersonaTest::personaOf($user);

        Playlist::factory()->for($persona)->create(['title' => 'Road trip']);
        Playlist::factory()->for($persona)->create(['title' => 'Late night']);

        $track = Track::factory()->for($persona)->create(['is_public' => true]);

        $component = Livewire::actingAs($user)
            ->test(AddTrackModal::class)
            ->call('openForTrack', $track->id)
            ->set('search', 'Road');

        $html = $component->html();

        $this->assertStringContainsString('Road trip', $html);
        $this->assertStringNotContainsString('Late night', $html);
        $this->assertStringContainsString('data-test="add-track-to-playlist-search"', $html);
    }

    public function test_a_search_that_matches_nothing_says_so(): void
    {
        $user = PersonaTest::actAs(User::factory()->create());
        $persona = PersonaTest::personaOf($user);

        Playlist::factory()->for($persona)->create(['title' => 'Road trip']);

        $track = Track::factory()->for($persona)->create(['is_public' => true]);

        $html = (string) Livewire::actingAs($user)
            ->test(AddTrackModal::class)
            ->call('openForTrack', $track->id)
            ->set('search', 'zzz')
            ->html();

        $this->assertStringContainsString('data-test="add-track-to-playlist-empty"', $html);
        $this->assertStringContainsString('No playlist matches your search', $html);
    }

    public function test_a_playlist_is_added_to_the_picked_playlist(): void
    {
        $user = PersonaTest::actAs(User::factory()->create());
        $persona = PersonaTest::personaOf($user);

        $track = Track::factory()->for($persona)->create(['is_public' => true]);
        $playlist = Playlist::factory()->for($persona)->create();

        Livewire::actingAs($user)
            ->test(AddTrackModal::class)
            ->call('openForTrack', $track->id)
            ->call('addToPlaylist', $playlist->id)
            ->assertHasNoErrors()
            ->assertSet('addedPlaylistIds', [(int) $playlist->id]);

        $playlist->refresh();

        $this->assertTrue($playlist->tracks()->where('tracks.id', $track->id)->exists());
        $this->assertSame(1, (int) $playlist->tracks_count);
    }

    public function test_the_track_is_not_added_twice(): void
    {
        $user = PersonaTest::actAs(User::factory()->create());
        $persona = PersonaTest::personaOf($user);

        $track = Track::factory()->for($persona)->create(['is_public' => true]);
        $playlist = Playlist::factory()->for($persona)->create();

        Livewire::actingAs($user)
            ->test(AddTrackModal::class)
            ->call('openForTrack', $track->id)
            ->call('addToPlaylist', $playlist->id);

        Livewire::actingAs($user)
            ->test(AddTrackModal::class)
            ->call('openForTrack', $track->id)
            ->call('addToPlaylist', $playlist->id)
            ->assertHasErrors('playlistId');

        $playlist->refresh();

        $this->assertSame(1, (int) $playlist->tracks_count);
    }

    public function test_a_new_playlist_is_created_with_the_track_in_it(): void
    {
        $user = PersonaTest::actAs(User::factory()->create());
        $persona = PersonaTest::personaOf($user);

        $track = Track::factory()->for($persona)->create(['is_public' => true]);

        Livewire::actingAs($user)
            ->test(AddTrackModal::class)
            ->call('openForTrack', $track->id)
            ->set('newPlaylistTitle', 'Late night')
            ->call('createPlaylistAndAdd')
            ->assertHasNoErrors()
            ->assertSet('newPlaylistTitle', '');

        $playlist = Playlist::query()->where('title', 'Late night')->firstOrFail();

        $this->assertSame((int) $persona->id, (int) $playlist->persona_id);
        $this->assertTrue($playlist->tracks()->where('tracks.id', $track->id)->exists());
    }

    public function test_a_new_playlist_needs_a_title(): void
    {
        $user = PersonaTest::actAs(User::factory()->create());
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create(['is_public' => true]);

        Livewire::actingAs($user)
            ->test(AddTrackModal::class)
            ->call('openForTrack', $track->id)
            ->set('newPlaylistTitle', '   ')
            ->call('createPlaylistAndAdd')
            ->assertHasErrors('newPlaylistTitle');

        $this->assertSame(0, Playlist::query()->count());
    }

    public function test_an_album_only_holds_the_tracks_of_its_own_persona(): void
    {
        $user = PersonaTest::actAs(User::factory()->create());
        $persona = PersonaTest::personaOf($user);

        // The track belongs to somebody ELSE.
        $otherOwner = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($otherOwner))->create(['is_public' => true]);

        $album = Playlist::factory()->for($persona)->album()->create();

        Livewire::actingAs($user)
            ->test(AddTrackModal::class)
            ->call('openForTrack', $track->id)
            ->call('addToPlaylist', $album->id)
            ->assertHasErrors('playlistId');

        $album->refresh();

        $this->assertSame(0, (int) $album->tracks_count);
    }

    public function test_an_album_takes_the_tracks_of_its_own_persona(): void
    {
        $user = PersonaTest::actAs(User::factory()->create());
        $persona = PersonaTest::personaOf($user);

        $track = Track::factory()->for($persona)->create(['is_public' => true]);
        $album = Playlist::factory()->for($persona)->album()->create();

        Livewire::actingAs($user)
            ->test(AddTrackModal::class)
            ->call('openForTrack', $track->id)
            ->call('addToPlaylist', $album->id)
            ->assertHasNoErrors();

        $album->refresh();

        $this->assertTrue($album->tracks()->where('tracks.id', $track->id)->exists());
    }

    public function test_a_playlist_of_somebody_else_is_refused(): void
    {
        $user = PersonaTest::actAs(User::factory()->create());

        $otherOwner = User::factory()->create();
        $playlist = Playlist::factory()->for(PersonaTest::personaOf($otherOwner))->create();

        $track = Track::factory()->for(PersonaTest::personaOf($otherOwner))->create(['is_public' => true]);

        Livewire::actingAs($user)
            ->test(AddTrackModal::class)
            ->call('openForTrack', $track->id)
            ->call('addToPlaylist', $playlist->id)
            ->assertHasErrors('playlistId');

        $playlist->refresh();

        $this->assertSame(0, (int) $playlist->tracks_count);
    }

    public function test_a_private_track_is_never_added(): void
    {
        $user = PersonaTest::actAs(User::factory()->create());
        $persona = PersonaTest::personaOf($user);

        $track = Track::factory()->for($persona)->create(['is_public' => false]);
        $playlist = Playlist::factory()->for($persona)->create();

        Livewire::actingAs($user)
            ->test(AddTrackModal::class)
            ->call('openForTrack', $track->id)
            ->assertSet('open', false);

        $this->assertSame(0, (int) $playlist->tracks_count);
    }

    public function test_a_guest_cannot_add_a_track(): void
    {
        $owner = User::factory()->create();
        $persona = PersonaTest::personaOf($owner);

        $track = Track::factory()->for($persona)->create(['is_public' => true]);
        $playlist = Playlist::factory()->for($persona)->create();

        Livewire::test(AddTrackModal::class)
            ->call('openForTrack', $track->id)
            ->assertSet('open', false);

        $this->assertSame(0, (int) $playlist->tracks_count);
    }

    public function test_the_modal_is_mounted_on_both_layouts(): void
    {
        $landing = (string) file_get_contents(resource_path('views/layouts/landing.blade.php'));
        $app = (string) file_get_contents(resource_path('views/layouts/app/header.blade.php'));

        $this->assertStringContainsString('<livewire:playlists.add-track-modal />', $landing);
        $this->assertStringContainsString('<livewire:playlists.add-track-modal />', $app);
    }

    public function test_the_track_card_carries_the_add_to_playlist_item(): void
    {
        $user = PersonaTest::actAs(User::factory()->create());
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create(['is_public' => true]);

        $html = (string) Livewire::actingAs($user)
            ->test(StreamIndex::class)
            ->html();

        $this->assertStringContainsString('data-test="track-card-soundcloud-add-to-playlist"', $html);
        $this->assertStringContainsString(__('Add to playlist'), $html);
    }
}
