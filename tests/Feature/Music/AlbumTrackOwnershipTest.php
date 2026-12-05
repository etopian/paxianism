<?php

declare(strict_types=1);

namespace Tests\Feature\Music;

use App\Livewire\Actions\ManagePlaylistTracks;
use App\Livewire\Playlists\Show as PlaylistShow;
use App\Livewire\Profiles\Show as ProfileShow;
use App\Models\Playlist;
use App\Models\Track;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\PersonaTest;
use Tests\TestCase;

/**
 * An ALBUM is a release by ONE persona: the tracks it holds belong
 * to that persona -- the owner of the album, the persona whose
 * profile the album was added or edited from.
 *
 * The rule is enforced in three places:
 *
 *  - the pickers only SUGGEST the owner's tracks (the profile's
 *    "New album" modal and the album page's "Add track" modal),
 *  - the components refuse a track that belongs to another persona
 *    (the ids arrive from the browser, so the check is on the
 *    server),
 *  - the action layer (`ManagePlaylistTracks`) refuses it too, so
 *    every path into an album's tracklist obeys the rule.
 *
 * A PLAYLIST is a curation and may still hold anybody's public
 * track -- that is the contrast the last test pins.
 */
class AlbumTrackOwnershipTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_album_modal_only_suggests_the_owner_personas_tracks(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();

        $own = Track::factory()->for(PersonaTest::personaOf($owner))->create(['title' => 'Night Drive']);
        $foreign = Track::factory()->for(PersonaTest::personaOf($other))->create(['title' => 'Night Drive']);

        $component = Livewire::actingAs($owner)
            ->test(ProfileShow::class, ['persona' => PersonaTest::personaOf($owner)])
            ->call('openPlaylistModal', true)
            ->set('playlistTrackSearch', 'Night Drive');

        $suggested = $component->instance()->playlistTrackResults();

        $this->assertTrue($suggested->contains('id', $own->id), 'The owner\'s own track is suggested.');
        $this->assertFalse($suggested->contains('id', $foreign->id), 'Another persona\'s track is NOT suggested.');
    }

    public function test_a_playlist_modal_still_suggests_any_public_track(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();

        $foreign = Track::factory()->for(PersonaTest::personaOf($other))->create(['title' => 'Night Drive']);

        $component = Livewire::actingAs($owner)
            ->test(ProfileShow::class, ['persona' => PersonaTest::personaOf($owner)])
            ->call('openPlaylistModal')
            ->set('playlistTrackSearch', 'Night Drive');

        $suggested = $component->instance()->playlistTrackResults();

        $this->assertTrue($suggested->contains('id', $foreign->id), 'A playlist is a curation: any public track is suggested.');
    }

    public function test_the_album_modal_refuses_a_track_of_another_persona(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();

        $own = Track::factory()->for(PersonaTest::personaOf($owner))->create();
        $foreign = Track::factory()->for(PersonaTest::personaOf($other))->create();

        Livewire::actingAs($owner)
            ->test(ProfileShow::class, ['persona' => PersonaTest::personaOf($owner)])
            ->call('openPlaylistModal', true)
            ->call('addPlaylistTrack', $own->id)
            ->assertSet('playlistTrackIds', [$own->id])
            ->call('addPlaylistTrack', $foreign->id)
            ->assertSet('playlistTrackIds', [$own->id]);
    }

    public function test_a_tampered_track_id_never_reaches_the_saved_album(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();

        $own = Track::factory()->for(PersonaTest::personaOf($owner))->create();
        $foreign = Track::factory()->for(PersonaTest::personaOf($other))->create();

        // The picked ids are a PUBLIC property -- the browser can
        // put anything in it.
        Livewire::actingAs($owner)
            ->test(ProfileShow::class, ['persona' => PersonaTest::personaOf($owner)])
            ->call('openPlaylistModal', true)
            ->set('playlistTitle', 'Night Signals')
            ->set('playlistTrackIds', [$own->id, $foreign->id])
            ->call('savePlaylist')
            ->assertHasNoErrors();

        $album = Playlist::query()->where('title', 'Night Signals')->where('is_album', true)->firstOrFail();

        $this->assertSame(
            [$own->id],
            $album->tracks()->pluck('tracks.id')->all(),
            'The album holds the owner persona\'s track only.',
        );
    }

    public function test_the_album_page_add_track_modal_only_suggests_the_owner_personas_tracks(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();

        $album = Playlist::factory()->for(PersonaTest::personaOf($owner))->album()->create();
        $own = Track::factory()->for(PersonaTest::personaOf($owner))->create(['title' => 'Night Drive']);
        $foreign = Track::factory()->for(PersonaTest::personaOf($other))->create(['title' => 'Night Drive']);

        $component = Livewire::actingAs($owner)
            ->test(PlaylistShow::class, ['persona' => $album->persona, 'playlist' => $album, 'album' => true])
            ->set('trackSearch', 'Night Drive');

        $suggested = $component->instance()->trackResults();

        $this->assertTrue($suggested->contains('id', $own->id), 'The owner\'s own track is suggested.');
        $this->assertFalse($suggested->contains('id', $foreign->id), 'Another persona\'s track is NOT suggested.');
    }

    public function test_the_album_page_refuses_a_track_of_another_persona(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();

        $album = Playlist::factory()->for(PersonaTest::personaOf($owner))->album()->create();
        $own = Track::factory()->for(PersonaTest::personaOf($owner))->create(['is_public' => true]);
        $foreign = Track::factory()->for(PersonaTest::personaOf($other))->create(['is_public' => true]);

        $component = Livewire::actingAs($owner)
            ->test(PlaylistShow::class, ['persona' => $album->persona, 'playlist' => $album, 'album' => true]);

        $component->call('addTrack', $own->id)->assertHasNoErrors();

        $this->assertSame(1, $album->fresh()->tracks_count);

        $component->call('addTrack', $foreign->id);

        $this->assertSame(1, $album->fresh()->tracks_count, 'The foreign track was refused.');
    }

    public function test_the_action_layer_refuses_a_foreign_track_for_an_album(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();

        $album = Playlist::factory()->for(PersonaTest::personaOf($owner))->album()->create();
        $playlist = Playlist::factory()->for(PersonaTest::personaOf($owner))->create();

        $own = Track::factory()->for(PersonaTest::personaOf($owner))->create();
        $foreign = Track::factory()->for(PersonaTest::personaOf($other))->create();

        $action = new ManagePlaylistTracks;

        // The album refuses it ...
        $this->assertFalse($action->add($album, $foreign));
        $this->assertSame(0, $album->fresh()->tracks_count);

        // ... the playlist takes it (a curation).
        $this->assertTrue($action->add($playlist, $foreign));
        $this->assertSame(1, $playlist->fresh()->tracks_count);

        // The owner's own track goes into the album.
        $this->assertTrue($action->add($album, $own));
        $this->assertSame(1, $album->fresh()->tracks_count);
    }

    public function test_the_action_layer_refuses_a_foreign_track_in_a_batch(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();

        $album = Playlist::factory()->for(PersonaTest::personaOf($owner))->album()->create();

        $own = Track::factory()->for(PersonaTest::personaOf($owner))->create();
        $foreign = Track::factory()->for(PersonaTest::personaOf($other))->create();

        $added = (new ManagePlaylistTracks)->addMany($album, [$own, $foreign]);

        $this->assertSame(1, $added, 'Only the owner persona\'s track was added.');
        $this->assertSame([$own->id], $album->fresh()->tracks()->pluck('tracks.id')->all());
    }

    public function test_the_page_has_no_add_track_button_and_no_standalone_modal(): void
    {
        // The tracklist of a playlist or an album is managed in ONE
        // place -- the edit modal's Tracks tab. The toolbar's "Add
        // track" button and its standalone modal were a second way
        // into the same list, so they are gone.
        $user = User::factory()->create();
        $playlist = Playlist::factory()->for(PersonaTest::personaOf($user))->create();
        $album = Playlist::factory()->for(PersonaTest::personaOf($user))->album()->create();

        $pages = [
            [$playlist, ['persona' => $playlist->persona, 'playlist' => $playlist]],
            [$album, ['persona' => $album->persona, 'playlist' => $album, 'album' => true]],
        ];

        foreach ($pages as [$row, $params]) {
            $html = (string) Livewire::actingAs($user)
                ->test(PlaylistShow::class, $params)
                ->html();

            $this->assertStringNotContainsString('data-test="playlist-add-track"', $html);
            $this->assertStringNotContainsString('data-test="add-track-modal"', $html);
            $this->assertStringNotContainsString('name="add-track"', $html);
        }
    }

    public function test_the_edit_modal_carries_the_picker(): void
    {
        $user = User::factory()->create();
        $playlist = Playlist::factory()->for(PersonaTest::personaOf($user))->create();
        $album = Playlist::factory()->for(PersonaTest::personaOf($user))->album()->create();
        Track::factory()->for(PersonaTest::personaOf($user))->create(['title' => 'Night Drive']);

        $pages = [
            [$playlist, 'edit-playlist-track', ['persona' => $playlist->persona, 'playlist' => $playlist]],
            [$album, 'edit-album-track', ['persona' => $album->persona, 'playlist' => $album, 'album' => true]],
        ];

        foreach ($pages as [$row, $prefix, $params]) {
            $component = Livewire::actingAs($user)->test(PlaylistShow::class, $params);

            // The search field is always there.
            $this->assertStringContainsString(
                'data-test="'.$prefix.'-search"',
                (string) $component->html(),
            );

            // The results (and their "Add" buttons) show up once
            // the owner types something.
            $html = (string) $component->set('trackSearch', 'Night Drive')->html();

            $this->assertStringContainsString('data-test="'.$prefix.'-results"', $html);
            $this->assertStringContainsString('data-test="'.$prefix.'-add"', $html);
            $this->assertStringContainsString('Night Drive', $html);
        }
    }

    public function test_the_picker_adds_a_track_to_the_album(): void
    {
        $user = User::factory()->create();
        $album = Playlist::factory()->for(PersonaTest::personaOf($user))->album()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create(['is_public' => true]);

        Livewire::actingAs($user)
            ->test(PlaylistShow::class, ['persona' => $album->persona, 'playlist' => $album, 'album' => true])
            ->set('trackSearch', $track->title)
            ->call('addTrack', $track->id)
            ->assertHasNoErrors();

        $this->assertSame([$track->id], $album->fresh()->tracks()->pluck('tracks.id')->all());
    }
}
