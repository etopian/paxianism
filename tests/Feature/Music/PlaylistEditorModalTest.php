<?php

declare(strict_types=1);

namespace Tests\Feature\Music;

use App\Livewire\Playlists\Show as PlaylistShow;
use App\Livewire\Profiles\Show as ProfileShow;
use App\Models\Playlist;
use App\Models\Track;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\PersonaTest;
use Tests\TestCase;

/**
 * The playlist editor modal is ONE modal, used twice: to edit an
 * existing playlist on its own page and to create a new one from
 * the profile's "Playlists" / "Albums" tab. The create modal has
 * to offer the same features as the edit one -- the same tabs, the
 * same cover cropper, the same privacy radios -- plus a track
 * picker for the tracks that go into the new playlist.
 */
class PlaylistEditorModalTest extends TestCase
{
    use RefreshDatabase;

    public function test_both_modals_are_the_same_shared_component(): void
    {
        $component = base_path('resources/views/components/playlist-editor-modal.blade.php');

        $this->assertFileExists($component);

        // The playlist page uses it...
        $this->assertStringContainsString(
            '<x-playlist-editor-modal',
            file_get_contents(base_path('resources/views/livewire/playlists/show.blade.php')),
        );

        // ...and so does the profile.
        $this->assertStringContainsString(
            '<x-playlist-editor-modal',
            file_get_contents(base_path('resources/views/livewire/profiles/show.blade.php')),
        );
    }

    public function test_the_create_modal_has_the_same_tabs_as_the_edit_modal(): void
    {
        $owner = User::factory()->create();

        $html = Livewire::actingAs($owner)
            ->test(ProfileShow::class, ['persona' => PersonaTest::personaOf($owner)])
            ->call('openPlaylistModal')
            ->html();

        $this->assertStringContainsString('data-test="profile-playlist-tab-basic"', $html);
        $this->assertStringContainsString('data-test="profile-playlist-tab-tracks"', $html);
        $this->assertStringContainsString('data-test="profile-playlist-tab-metadata"', $html);
    }

    public function test_the_create_modal_has_the_cover_cropper(): void
    {
        $owner = User::factory()->create();

        $html = Livewire::actingAs($owner)
            ->test(ProfileShow::class, ['persona' => PersonaTest::personaOf($owner)])
            ->call('openPlaylistModal')
            ->html();

        // The shared cropper, wired to the `playlistBanner`
        // Livewire property -- exactly like the edit modal and
        // the profile's own banner field.
        $this->assertStringContainsString("property: 'playlistBanner'", $html);
        $this->assertStringContainsString('data-test="playlist-edit-banner"', $html);
        $this->assertStringContainsString('data-test="playlist-edit-banner-cropper"', $html);
    }

    public function test_the_create_modal_has_the_privacy_radios(): void
    {
        $owner = User::factory()->create();

        $html = Livewire::actingAs($owner)
            ->test(ProfileShow::class, ['persona' => PersonaTest::personaOf($owner)])
            ->call('openPlaylistModal')
            ->html();

        $this->assertStringContainsString('data-test="profile-playlist-privacy-public"', $html);
        $this->assertStringContainsString('data-test="profile-playlist-privacy-private"', $html);
    }

    public function test_the_release_date_is_only_offered_for_an_album(): void
    {
        $owner = User::factory()->create();

        $playlistHtml = Livewire::actingAs($owner)
            ->test(ProfileShow::class, ['persona' => PersonaTest::personaOf($owner)])
            ->call('openPlaylistModal')
            ->html();

        $this->assertStringNotContainsString('data-test="profile-playlist-release-date"', $playlistHtml);

        $albumHtml = Livewire::actingAs($owner)
            ->test(ProfileShow::class, ['persona' => PersonaTest::personaOf($owner)])
            ->call('openPlaylistModal', true)
            ->html();

        $this->assertStringContainsString('data-test="profile-playlist-release-date"', $albumHtml);
    }

    public function test_the_metadata_tab_shows_a_permalink_preview(): void
    {
        $owner = User::factory()->create();

        $html = Livewire::actingAs($owner)
            ->test(ProfileShow::class, ['persona' => PersonaTest::personaOf($owner)])
            ->call('openPlaylistModal')
            ->set('playlistTitle', 'Late Night Drives')
            ->html();

        $this->assertStringContainsString('data-test="profile-playlist-permalink"', $html);

        // The preview is built in the browser (the title is still
        // being typed), so it follows the typing without a round
        // trip to the server.
        $this->assertStringContainsString('x-bind:value="previewPermalink()"', $html);
        $this->assertStringContainsString($owner->username, $html);
    }

    public function test_the_create_modal_saves_the_cover(): void
    {
        Storage::fake('public');

        $owner = User::factory()->create();

        Livewire::actingAs($owner)
            ->test(ProfileShow::class, ['persona' => PersonaTest::personaOf($owner)])
            ->call('openPlaylistModal')
            ->set('playlistTitle', 'With A Cover')
            ->set('playlistBanner', UploadedFile::fake()->image('cover.png', 1240, 200))
            ->call('savePlaylist')
            ->assertHasNoErrors();

        $playlist = Playlist::query()->where('title', 'With A Cover')->firstOrFail();

        $this->assertNotNull($playlist->banner_path);
        Storage::disk('public')->assertExists($playlist->banner_path);
    }

    public function test_a_track_can_be_picked_for_the_new_playlist(): void
    {
        $owner = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($owner))->create(['title' => 'Picked Track']);

        Livewire::actingAs($owner)
            ->test(ProfileShow::class, ['persona' => PersonaTest::personaOf($owner)])
            ->call('openPlaylistModal')
            ->call('addPlaylistTrack', $track->id)
            ->assertSet('playlistTrackIds', [$track->id]);

        $html = Livewire::actingAs($owner)
            ->test(ProfileShow::class, ['persona' => PersonaTest::personaOf($owner)])
            ->call('openPlaylistModal')
            ->call('addPlaylistTrack', $track->id)
            ->html();

        $this->assertStringContainsString('data-test="profile-playlist-track-list"', $html);
        $this->assertStringContainsString('Picked Track', $html);
    }

    public function test_a_private_track_cannot_be_picked(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $private = Track::factory()->for(PersonaTest::personaOf($other))->create(['is_public' => false]);

        Livewire::actingAs($owner)
            ->test(ProfileShow::class, ['persona' => PersonaTest::personaOf($owner)])
            ->call('openPlaylistModal')
            ->call('addPlaylistTrack', $private->id)
            ->assertSet('playlistTrackIds', []);
    }

    public function test_a_guest_cannot_pick_a_track(): void
    {
        $owner = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($owner))->create();

        Livewire::test(ProfileShow::class, ['persona' => PersonaTest::personaOf($owner)])
            ->call('openPlaylistModal')
            ->call('addPlaylistTrack', $track->id)
            ->assertSet('playlistTrackIds', []);
    }

    public function test_the_picked_tracks_go_into_the_playlist_in_order(): void
    {
        $owner = User::factory()->create();
        $first = Track::factory()->for(PersonaTest::personaOf($owner))->create();
        $second = Track::factory()->for(PersonaTest::personaOf($owner))->create();

        Livewire::actingAs($owner)
            ->test(ProfileShow::class, ['persona' => PersonaTest::personaOf($owner)])
            ->call('openPlaylistModal')
            ->call('addPlaylistTrack', $first->id)
            ->call('addPlaylistTrack', $second->id)
            ->call('setPlaylistTrackOrder', [$second->id, $first->id])
            ->set('playlistTitle', 'Ordered')
            ->call('savePlaylist')
            ->assertHasNoErrors();

        $playlist = Playlist::query()->where('title', 'Ordered')->firstOrFail();

        $this->assertSame(
            [$second->id, $first->id],
            $playlist->tracks()->orderBy('playlist_track.position')->pluck('tracks.id')->all(),
        );
    }

    public function test_a_track_can_be_taken_out_again(): void
    {
        $owner = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($owner))->create();

        Livewire::actingAs($owner)
            ->test(ProfileShow::class, ['persona' => PersonaTest::personaOf($owner)])
            ->call('openPlaylistModal')
            ->call('addPlaylistTrack', $track->id)
            ->call('removePlaylistTrack', $track->id)
            ->assertSet('playlistTrackIds', []);
    }

    public function test_the_save_button_shows_a_translated_label(): void
    {
        $owner = User::factory()->create();
        $playlist = Playlist::factory()->for(PersonaTest::personaOf($owner))->create(['is_public' => true]);

        // A plain attribute (`saveLabel="__('Save changes')"`) would
        // render the SOURCE of the translation, not the
        // translation itself.
        $html = Livewire::actingAs($owner)
            ->test(PlaylistShow::class, ['persona' => PersonaTest::personaOf($owner), 'playlist' => $playlist])
            ->call('openEditModal')
            ->html();

        $this->assertStringContainsString('data-test="edit-playlist-save"', $html);
        $this->assertStringNotContainsString("__('", $html);
        $this->assertStringContainsString(__('Save changes'), $html);
    }

    public function test_the_edit_modal_still_uses_the_shared_component(): void
    {
        $owner = User::factory()->create();
        $playlist = Playlist::factory()->for(PersonaTest::personaOf($owner))->create(['is_public' => true]);

        $html = Livewire::actingAs($owner)
            ->test(PlaylistShow::class, ['persona' => PersonaTest::personaOf($owner), 'playlist' => $playlist])
            ->call('openEditModal')
            ->html();

        $this->assertStringContainsString('data-test="edit-playlist-modal"', $html);
        $this->assertStringContainsString('data-test="edit-playlist-tab-basic"', $html);
        $this->assertStringContainsString('data-test="edit-playlist-tab-tracks"', $html);
        $this->assertStringContainsString('data-test="edit-playlist-tab-metadata"', $html);
    }
}
