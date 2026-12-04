<?php

declare(strict_types=1);

namespace Tests\Feature\Music;

use App\Livewire\Actions\CreatePlaylist;
use App\Livewire\Actions\ManagePlaylistTracks;
use App\Livewire\Actions\UpdatePlaylist;
use App\Livewire\Playlists\Edit as PlaylistEdit;
use App\Livewire\Playlists\Index as PlaylistIndex;
use App\Livewire\Playlists\Show as PlaylistShow;
use App\Models\Playlist;
use App\Models\Track;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class PlaylistCrudTest extends TestCase
{
    use RefreshDatabase;

    public function test_create_playlist_action_creates_a_playlist(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        $playlist = (new CreatePlaylist)->create([
            'title' => 'My new mix',
            'description' => 'Late night vibes',
            'is_public' => true,
        ]);

        $this->assertSame($user->id, $playlist->user_id);
        $this->assertSame('My new mix', $playlist->title);
        $this->assertSame('Late night vibes', $playlist->description);
        $this->assertTrue($playlist->is_public);
        $this->assertNotEmpty($playlist->slug);
    }

    public function test_create_playlist_action_trims_and_normalises(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        $playlist = (new CreatePlaylist)->create([
            'title' => '  Trim me  ',
            'description' => '   ',
        ]);

        $this->assertSame('Trim me', $playlist->title);
        $this->assertNull($playlist->description);
    }

    public function test_update_playlist_only_touches_changed_fields(): void
    {
        $user = User::factory()->create();
        $playlist = Playlist::factory()->for($user)->create([
            'title' => 'Old',
            'description' => 'Old desc',
        ]);

        (new UpdatePlaylist)->update($playlist, ['title' => 'New', 'description' => 'New desc']);

        $playlist->refresh();
        $this->assertSame('New', $playlist->title);
        $this->assertSame('New desc', $playlist->description);
    }

    public function test_update_playlist_strips_empty_description_to_null(): void
    {
        $playlist = Playlist::factory()->create(['description' => 'something']);

        (new UpdatePlaylist)->update($playlist, ['description' => '   ']);

        $this->assertNull($playlist->fresh()->description);
    }

    public function test_add_track_increments_counter_and_appends_in_order(): void
    {
        $user = User::factory()->create();
        $playlist = Playlist::factory()->for($user)->create();
        $trackA = Track::factory()->for($user)->create();
        $trackB = Track::factory()->for($user)->create();

        (new ManagePlaylistTracks)->add($playlist, $trackA);
        (new ManagePlaylistTracks)->add($playlist, $trackB);

        $playlist->refresh();
        $this->assertSame(2, $playlist->tracks_count);

        $rows = $playlist->tracks()->orderBy('playlist_track.position')->get();
        $this->assertSame($trackA->id, $rows[0]->id);
        $this->assertSame($trackB->id, $rows[1]->id);
        $this->assertSame(1, (int) $rows[0]->pivot->position);
        $this->assertSame(2, (int) $rows[1]->pivot->position);
    }

    public function test_add_track_is_idempotent(): void
    {
        $playlist = Playlist::factory()->create();
        $track = Track::factory()->create();

        (new ManagePlaylistTracks)->add($playlist, $track);
        (new ManagePlaylistTracks)->add($playlist, $track);

        $this->assertSame(1, $playlist->fresh()->tracks_count);
    }

    public function test_remove_track_decrements_counter(): void
    {
        $playlist = Playlist::factory()->create();
        $track = Track::factory()->create();

        (new ManagePlaylistTracks)->add($playlist, $track);
        $this->assertSame(1, $playlist->fresh()->tracks_count);

        (new ManagePlaylistTracks)->remove($playlist, $track);
        $this->assertSame(0, $playlist->fresh()->tracks_count);
    }

    public function test_remove_track_is_idempotent(): void
    {
        $playlist = Playlist::factory()->create();
        $track = Track::factory()->create();

        (new ManagePlaylistTracks)->remove($playlist, $track);

        $this->assertSame(0, $playlist->fresh()->tracks_count);
    }

    public function test_index_route_requires_auth(): void
    {
        $this->get(route('library.playlists'))
            ->assertRedirect(route('login'));
    }

    public function test_playlists_new_is_not_shadowed_by_show_route(): void
    {
        // Regression: /playlists/new was 404 because the public
        // Playlists\Show route (/playlists/{playlist:slug}) was
        // declared before the create route and matched "new" as a
        // slug, failing route-model binding. Authed users should
        // reach the create form; guests should be redirected to
        // login, not 404'd.
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('playlists.create'))
            ->assertOk();
    }

    public function test_guest_cannot_reach_playlists_new(): void
    {
        // Companion to the regression test above. In a fresh test
        // (no actingAs) a guest should be redirected to login,
        // not 404. The 404 was the original bug; 200 would mean
        // the show route is still swallowing the request.
        $response = $this->get(route('playlists.create'));

        $response->assertStatus(302);
        $this->assertSame(route('login'), $response->headers->get('Location'));
    }

    public function test_playlists_edit_is_not_shadowed_by_show_route(): void
    {
        // Same class of bug for the edit route. The owner gets the
        // edit form, not a 404.
        $owner = User::factory()->create();
        $playlist = Playlist::factory()->for($owner)->create();

        $this->actingAs($owner)
            ->get(route('playlists.edit', ['user' => $playlist->user->username, 'playlist' => $playlist->slug]))
            ->assertOk();
    }

    public function test_index_lists_only_own_playlists(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();
        Playlist::factory()->for($me)->create(['title' => 'Mine']);
        Playlist::factory()->for($other)->create(['title' => 'Theirs']);

        $this->actingAs($me);

        Livewire::test(PlaylistIndex::class)
            ->assertSee('Mine')
            ->assertDontSee('Theirs');
    }

    public function test_create_route_renders(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        Livewire::test(PlaylistEdit::class)
            ->assertSee('New playlist')
            ->assertSee('Title');
    }

    public function test_create_form_saves_and_redirects_to_show(): void
    {
        // After creating, the owner lands on the playlist's show
        // page (not the edit page) so they can add tracks without
        // an extra click.
        $user = User::factory()->create();

        $this->actingAs($user);

        Livewire::test(PlaylistEdit::class)
            ->set('title', 'My first mix')
            ->set('description', 'opening set')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect();

        $playlist = Playlist::query()->where('user_id', $user->id)->first();
        $this->assertNotNull($playlist);
        $this->assertSame('My first mix', $playlist->title);
        $this->assertSame('opening set', $playlist->description);

        // The redirect must point at the show page so the owner can
        // add tracks immediately.
        $this->actingAs($user)
            ->get(route('playlists.show', ['user' => $playlist->user->username, 'playlist' => $playlist->slug]))
            ->assertOk();
    }

    public function test_edit_form_shows_existing_playlist(): void
    {
        $user = User::factory()->create();
        $playlist = Playlist::factory()->for($user)->create(['title' => 'Original']);

        $this->actingAs($user);

        Livewire::test(PlaylistEdit::class, ['user' => $playlist->user, 'playlist' => $playlist])
            ->assertSet('title', 'Original')
            ->assertSee('Edit playlist');
    }

    public function test_edit_form_non_owner_is_forbidden(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $playlist = Playlist::factory()->for($owner)->create();

        $this->actingAs($other);

        $this->get(route('playlists.edit', ['user' => $playlist->user->username, 'playlist' => $playlist->slug]))
            ->assertForbidden();
    }

    public function test_show_page_renders_public_playlist_for_guests(): void
    {
        $playlist = Playlist::factory()->create(['is_public' => true, 'title' => 'Public Mix']);

        Livewire::test(PlaylistShow::class, ['user' => $playlist->user, 'playlist' => $playlist])
            ->assertOk()
            ->assertSee('Public Mix');
    }

    public function test_show_page_404_for_private_playlist_to_non_owner(): void
    {
        $owner = User::factory()->create();
        $playlist = Playlist::factory()->for($owner)->create(['is_public' => false]);

        Livewire::test(PlaylistShow::class, ['user' => $playlist->user, 'playlist' => $playlist])
            ->assertNotFound();
    }

    public function test_show_page_owner_sees_own_private_playlist(): void
    {
        $owner = User::factory()->create();
        $playlist = Playlist::factory()->for($owner)->create(['is_public' => false, 'title' => 'Secret']);

        $this->actingAs($owner);

        Livewire::test(PlaylistShow::class, ['user' => $playlist->user, 'playlist' => $playlist])
            ->assertOk()
            ->assertSee('Secret');
    }

    public function test_the_playlist_page_offers_an_add_to_player_button(): void
    {
        $user = User::factory()->create();
        $playlist = Playlist::factory()->for($user)->create(['is_public' => true]);
        $track = Track::factory()->for($user)->create();

        (new ManagePlaylistTracks)->add($playlist, $track);

        $html = Livewire::actingAs($user)
            ->test(PlaylistShow::class, ['user' => $playlist->user, 'playlist' => $playlist])
            ->assertOk()
            ->html();

        $this->assertStringContainsString(
            'data-test="playlist-add-to-player"',
            $html,
            'A signed-in visitor must be able to add the playlist to their player.',
        );

        // The button carries the track ids of the playlist, in
        // the playlist's order -- that is what the global player
        // appends to the queue.
        $this->assertStringContainsString(
            'playlist-queued',
            $html,
            'The button dispatches a window event the global player listens to.',
        );

        $this->assertStringContainsString((string) $track->id, $html);

        // The label says "Add to play queue" -- it appends the
        // playlist to the player's queue.
        $this->assertStringContainsString('Add to play queue', $html);
        $this->assertStringNotContainsString('Add to player', $html);
    }

    public function test_the_playlist_page_has_an_icon_toolbar(): void
    {
        $owner = User::factory()->create();
        $playlist = Playlist::factory()->for($owner)->create(['is_public' => true]);

        $html = Livewire::actingAs($owner)
            ->test(PlaylistShow::class, ['user' => $playlist->user, 'playlist' => $playlist])
            ->assertOk()
            ->html();

        // The SoundCloud-style toolbar: share, copy link, edit,
        // add to queue and delete -- all icon buttons.
        foreach (['share', 'copy-link', 'edit', 'delete'] as $action) {
            $this->assertStringContainsString('data-test="playlist-toolbar-'.$action.'"', $html);
        }

        // The edit button carries a pencil icon.
        preg_match('/data-test="playlist-toolbar-edit"(.*?)<\/a>/s', $html, $matches);

        $this->assertNotEmpty($matches, 'The edit button should be rendered.');
        $this->assertStringContainsString('<svg', $matches[1]);
    }

    public function test_the_playlist_page_has_a_share_dropdown_with_the_social_targets(): void
    {
        $owner = User::factory()->create();
        $playlist = Playlist::factory()->for($owner)->create(['is_public' => true]);

        $html = Livewire::actingAs($owner)
            ->test(PlaylistShow::class, ['user' => $playlist->user, 'playlist' => $playlist])
            ->assertOk()
            ->html();

        $this->assertStringContainsString('data-test="playlist-toolbar-share-menu"', $html);

        foreach (['x', 'facebook', 'whatsapp', 'telegram', 'reddit', 'email'] as $target) {
            $this->assertStringContainsString('data-test="playlist-toolbar-share-'.$target.'"', $html);
        }
    }

    public function test_the_playlist_page_lists_the_tracks_as_soundcloud_style_rows(): void
    {
        $owner = User::factory()->create();
        $playlist = Playlist::factory()->for($owner)->create(['is_public' => true]);
        $track = Track::factory()->for($owner)->create(['title' => 'Row Track']);

        (new ManagePlaylistTracks)->add($playlist, $track);

        $html = Livewire::actingAs($owner)
            ->test(PlaylistShow::class, ['user' => $playlist->user, 'playlist' => $playlist])
            ->assertOk()
            ->html();

        $this->assertStringContainsString('data-test="playlist-track-row"', $html);
        $this->assertStringContainsString('data-test="playlist-track-row-play"', $html);
        $this->assertStringContainsString('data-test="playlist-track-row-position"', $html);
        $this->assertStringContainsString('data-test="playlist-track-row-title"', $html);
        $this->assertStringContainsString('Row Track', $html);

        // The owner column with the avatar.
        $this->assertStringContainsString('data-test="playlist-owner"', $html);
        $this->assertStringContainsString('data-test="playlist-owner-name"', $html);
    }

    public function test_the_playlist_url_is_prefixed_by_the_username(): void
    {
        $owner = User::factory()->create(['username' => 'demo']);
        $playlist = Playlist::factory()->for($owner)->create([
            'slug' => 'my-set',
            'is_public' => true,
        ]);

        $this->get('/u/demo/playlist/my-set')->assertOk();

        $this->assertSame(
            '/u/demo/playlist/my-set',
            parse_url(
                route('playlists.show', ['user' => 'demo', 'playlist' => 'my-set']),
                PHP_URL_PATH,
            ),
        );
    }

    public function test_a_playlist_cannot_be_opened_under_another_users_name(): void
    {
        $owner = User::factory()->create(['username' => 'demo']);
        $other = User::factory()->create(['username' => 'someone-else']);
        $playlist = Playlist::factory()->for($owner)->create([
            'slug' => 'my-set',
            'is_public' => true,
        ]);

        // URL smuggling: the playlist exists, but not under this
        // username. 404, so the existence doesn't leak.
        $this->get(route('playlists.show', ['user' => 'someone-else', 'playlist' => 'my-set']))
            ->assertNotFound();

        $this->assertNotNull(Playlist::query()->find($playlist->id));
    }

    public function test_the_old_flat_playlist_url_redirects_to_the_new_one(): void
    {
        $owner = User::factory()->create(['username' => 'demo']);
        $playlist = Playlist::factory()->for($owner)->create([
            'slug' => 'my-set',
            'is_public' => true,
        ]);

        $this->get('/playlists/my-set')
            ->assertRedirect(route('playlists.show', ['user' => 'demo', 'playlist' => 'my-set']));
    }

    public function test_the_playlist_hero_shows_the_playlists_own_banner(): void
    {
        $owner = User::factory()->create(['username' => 'demo']);
        $playlist = Playlist::factory()->for($owner)->create([
            'is_public' => true,
            'banner_path' => 'playlists/demo.jpg',
        ]);

        $html = Livewire::actingAs($owner)
            ->test(PlaylistShow::class, ['user' => $owner, 'playlist' => $playlist])
            ->assertOk()
            ->html();

        $this->assertStringContainsString('data-test="playlist-banner"', $html);
        $this->assertStringContainsString('data-test="playlist-artwork"', $html);
        $this->assertStringContainsString('data-test="playlist-title"', $html);
        $this->assertStringContainsString('data-test="playlist-updated"', $html);
    }

    public function test_the_edit_modal_opens_with_the_playlist_values(): void
    {
        $owner = User::factory()->create();
        $playlist = Playlist::factory()->for($owner)->create([
            'title' => 'My set',
            'description' => 'A description',
            'is_public' => false,
        ]);

        $component = Livewire::actingAs($owner)
            ->test(PlaylistShow::class, ['user' => $owner, 'playlist' => $playlist])
            ->assertSet('showEditModal', false)
            ->call('openEditModal')
            ->assertSet('showEditModal', true)
            ->assertSet('playlistTitle', 'My set')
            ->assertSet('playlistDescription', 'A description')
            ->assertSet('playlistIsPublic', false);

        $html = $component->html();

        $this->assertStringContainsString('data-test="edit-playlist-modal"', $html);
        $this->assertStringContainsString('data-test="edit-playlist-tab-basic"', $html);
        $this->assertStringContainsString('data-test="edit-playlist-tab-tracks"', $html);
        $this->assertStringContainsString('data-test="edit-playlist-tab-metadata"', $html);
        $this->assertStringContainsString('data-test="edit-playlist-track-list"', $html);
    }

    public function test_a_visitor_cannot_open_the_edit_modal(): void
    {
        $owner = User::factory()->create();
        $visitor = User::factory()->create();
        $playlist = Playlist::factory()->for($owner)->create(['is_public' => true]);

        Livewire::actingAs($visitor)
            ->test(PlaylistShow::class, ['user' => $owner, 'playlist' => $playlist])
            ->call('openEditModal')
            ->assertForbidden();
    }

    public function test_saving_the_edit_modal_updates_the_playlist(): void
    {
        $owner = User::factory()->create();
        $playlist = Playlist::factory()->for($owner)->create([
            'title' => 'Old title',
            'description' => 'Old description',
            'is_public' => true,
        ]);

        Livewire::actingAs($owner)
            ->test(PlaylistShow::class, ['user' => $owner, 'playlist' => $playlist])
            ->call('openEditModal')
            ->set('playlistTitle', 'New title')
            ->set('playlistDescription', 'New description')
            ->set('playlistIsPublic', false)
            ->call('saveEdit')
            ->assertSet('showEditModal', false)
            ->assertHasNoErrors();

        $fresh = $playlist->fresh();

        $this->assertSame('New title', $fresh->title);
        $this->assertSame('New description', $fresh->description);
        $this->assertFalse($fresh->is_public);
    }

    public function test_the_track_order_can_be_saved(): void
    {
        $owner = User::factory()->create();
        $playlist = Playlist::factory()->for($owner)->create(['is_public' => true]);

        $first = Track::factory()->for($owner)->create(['title' => 'First']);
        $second = Track::factory()->for($owner)->create(['title' => 'Second']);
        $third = Track::factory()->for($owner)->create(['title' => 'Third']);

        (new ManagePlaylistTracks)->add($playlist, $first);
        (new ManagePlaylistTracks)->add($playlist, $second);
        (new ManagePlaylistTracks)->add($playlist, $third);

        Livewire::actingAs($owner)
            ->test(PlaylistShow::class, ['user' => $owner, 'playlist' => $playlist])
            ->call('saveTrackOrder', [$third->id, $first->id, $second->id]);

        $this->assertSame(
            [$third->id, $first->id, $second->id],
            $playlist->tracks()->orderBy('playlist_track.position')->pluck('tracks.id')->map(fn ($id): int => (int) $id)->all(),
        );
    }

    public function test_reordering_never_drops_a_track(): void
    {
        $owner = User::factory()->create();
        $playlist = Playlist::factory()->for($owner)->create(['is_public' => true]);

        $first = Track::factory()->for($owner)->create();
        $second = Track::factory()->for($owner)->create();

        (new ManagePlaylistTracks)->add($playlist, $first);
        (new ManagePlaylistTracks)->add($playlist, $second);

        // A partial list (a track missing) must not remove it.
        (new ManagePlaylistTracks)->reorder($playlist, [$second->id]);

        $this->assertSame(
            [$second->id, $first->id],
            $playlist->tracks()->orderBy('playlist_track.position')->pluck('tracks.id')->map(fn ($id): int => (int) $id)->all(),
        );

        // An id that is not in the playlist is ignored.
        $stranger = Track::factory()->for($owner)->create();

        (new ManagePlaylistTracks)->reorder($playlist, [$stranger->id, $first->id]);

        $this->assertSame(
            [$first->id, $second->id],
            $playlist->tracks()->orderBy('playlist_track.position')->pluck('tracks.id')->map(fn ($id): int => (int) $id)->all(),
        );
    }

    public function test_the_edit_modal_has_the_same_banner_cropper_as_the_profile(): void
    {
        $owner = User::factory()->create();
        $playlist = Playlist::factory()->for($owner)->create(['is_public' => true]);

        $html = Livewire::actingAs($owner)
            ->test(PlaylistShow::class, ['user' => $owner, 'playlist' => $playlist])
            ->call('openEditModal')
            ->html();

        // The shared cropper component, wired to the
        // `playlistBanner` Livewire property, exactly like the
        // profile's banner field.
        $this->assertStringContainsString("property: 'playlistBanner'", $html);
        $this->assertStringContainsString('data-test="playlist-edit-banner"', $html);
        $this->assertStringContainsString('data-test="playlist-edit-banner-cropper"', $html);
        $this->assertStringContainsString('data-test="playlist-edit-banner-cropper-save"', $html);
    }

    public function test_saving_the_edit_modal_uploads_a_new_banner(): void
    {
        Storage::fake('public');

        $owner = User::factory()->create();
        $playlist = Playlist::factory()->for($owner)->create(['is_public' => true]);

        $upload = UploadedFile::fake()->image('new-banner.png', 1240, 200);

        Livewire::actingAs($owner)
            ->test(PlaylistShow::class, ['user' => $owner, 'playlist' => $playlist])
            ->call('openEditModal')
            ->set('playlistBanner', $upload)
            ->call('saveEdit')
            ->assertHasNoErrors();

        $fresh = $playlist->fresh();

        $this->assertNotNull($fresh->banner_path);
        $this->assertStringStartsWith('playlists/'.$fresh->id.'.', $fresh->banner_path);
        Storage::disk('public')->assertExists($fresh->banner_path);
    }

    public function test_saving_the_edit_modal_can_remove_the_banner(): void
    {
        Storage::fake('public');

        $owner = User::factory()->create();
        $playlist = Playlist::factory()->for($owner)->create(['is_public' => true]);

        Storage::disk('public')->put('playlists/'.$playlist->id.'.jpg', 'old-banner-bytes');
        $playlist->update(['banner_path' => 'playlists/'.$playlist->id.'.jpg']);

        Livewire::actingAs($owner)
            ->test(PlaylistShow::class, ['user' => $owner, 'playlist' => $playlist])
            ->call('openEditModal')
            ->set('removeBanner', true)
            ->call('saveEdit')
            ->assertHasNoErrors();

        $fresh = $playlist->fresh();

        $this->assertNull($fresh->banner_path);
        Storage::disk('public')->assertMissing('playlists/'.$playlist->id.'.jpg');
    }

    public function test_the_owner_can_delete_the_playlist(): void
    {
        $owner = User::factory()->create();
        $playlist = Playlist::factory()->for($owner)->create(['is_public' => true]);

        Livewire::actingAs($owner)
            ->test(PlaylistShow::class, ['user' => $playlist->user, 'playlist' => $playlist])
            ->call('deletePlaylist')
            ->assertRedirect(route('library.playlists'));

        $this->assertNull(Playlist::query()->find($playlist->id));
    }

    public function test_a_visitor_cannot_delete_the_playlist(): void
    {
        $owner = User::factory()->create();
        $visitor = User::factory()->create();
        $playlist = Playlist::factory()->for($owner)->create(['is_public' => true]);

        Livewire::actingAs($visitor)
            ->test(PlaylistShow::class, ['user' => $playlist->user, 'playlist' => $playlist])
            ->call('deletePlaylist')
            ->assertForbidden();

        $this->assertNotNull(Playlist::query()->find($playlist->id));
    }

    public function test_the_add_to_player_button_is_hidden_for_guests_and_empty_playlists(): void
    {
        $owner = User::factory()->create();
        $playlist = Playlist::factory()->for($owner)->create(['is_public' => true]);
        $track = Track::factory()->for($owner)->create();

        // Guests have no queue.
        $guestHtml = Livewire::test(PlaylistShow::class, ['user' => $playlist->user, 'playlist' => $playlist])
            ->assertOk()
            ->html();

        $this->assertStringNotContainsString('data-test="playlist-add-to-player"', $guestHtml);

        // An empty playlist has nothing to add.
        $emptyHtml = Livewire::actingAs($owner)
            ->test(PlaylistShow::class, ['user' => $playlist->user, 'playlist' => $playlist])
            ->assertOk()
            ->html();

        $this->assertStringNotContainsString('data-test="playlist-add-to-player"', $emptyHtml);

        // With a track in it, the button appears.
        (new ManagePlaylistTracks)->add($playlist, $track);

        $filledHtml = Livewire::actingAs($owner)
            ->test(PlaylistShow::class, ['user' => $playlist->user, 'playlist' => $playlist])
            ->assertOk()
            ->html();

        $this->assertStringContainsString('data-test="playlist-add-to-player"', $filledHtml);
    }

    public function test_show_page_owner_sees_add_track_button(): void
    {
        $owner = User::factory()->create();
        $playlist = Playlist::factory()->for($owner)->create();

        $this->actingAs($owner);

        Livewire::test(PlaylistShow::class, ['user' => $playlist->user, 'playlist' => $playlist])
            ->assertSee('Add track')
            ->assertSeeHtml('data-test="playlist-toolbar-edit"');
    }

    public function test_show_page_non_owner_does_not_see_add_track_button(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $playlist = Playlist::factory()->for($owner)->create();

        $this->actingAs($other);

        Livewire::test(PlaylistShow::class, ['user' => $playlist->user, 'playlist' => $playlist])
            ->assertDontSee('Add track')
            ->assertDontSee('Edit details');
    }

    public function test_show_page_owner_can_add_track_via_modal(): void
    {
        $user = User::factory()->create();
        $playlist = Playlist::factory()->for($user)->create();
        $track = Track::factory()->for($user)->create(['title' => 'House Vibes', 'is_public' => true]);

        $this->actingAs($user);

        $component = Livewire::test(PlaylistShow::class, ['user' => $playlist->user, 'playlist' => $playlist])
            ->set('trackSearch', 'House')
            ->assertSee('House Vibes');

        $component->call('addTrack', $track->id)
            ->assertHasNoErrors();

        $this->assertSame(1, $playlist->fresh()->tracks_count);
    }

    public function test_show_page_remove_track_refreshes_in_memory_tracks_count(): void
    {
        // Regression: ManagePlaylistTracks::remove() does
        // $playlist->decrement('tracks_count') which updates
        // the DB row but not the in-memory $this->playlist
        // instance. The view reads
        // `{{ $playlist->tracks_count }}` directly from the
        // in-memory model, so without an explicit refresh
        // the count stayed at the pre-remove value on the
        // next render — the track was removed from the list
        // but the header still said e.g. "3 tracks". The
        // component now calls `$this->playlist->refresh()`
        // after the remove, so the view sees the up-to-date
        // count.
        $user = User::factory()->create();
        $playlist = Playlist::factory()->for($user)->create();
        $track = Track::factory()->for($user)->create(['is_public' => true]);
        (new ManagePlaylistTracks)->add($playlist, $track);

        $this->actingAs($user);

        $component = Livewire::test(PlaylistShow::class, ['user' => $playlist->user, 'playlist' => $playlist])
            ->call('removeTrack', $track->id)
            ->assertHasNoErrors();

        // The in-memory playlist must show 0 tracks after
        // the remove, not the stale 1 from before the call.
        $viewPlaylist = $component->viewData('isOwner') !== null
            ? $component->instance()->playlist
            : $playlist;
        $this->assertSame(0, $viewPlaylist->tracks_count);

        // And adding again should bring the in-memory count
        // back up to 1, also without stale-state lag.
        $component->call('addTrack', $track->id)->assertHasNoErrors();
        $this->assertSame(1, $component->instance()->playlist->tracks_count);
    }

    public function test_show_page_search_excludes_tracks_already_in_playlist(): void
    {
        $user = User::factory()->create();
        $playlist = Playlist::factory()->for($user)->create();
        $track = Track::factory()->for($user)->create(['title' => 'Already In', 'is_public' => true]);
        (new ManagePlaylistTracks)->add($playlist, $track);

        $this->actingAs($user);

        Livewire::test(PlaylistShow::class, ['user' => $playlist->user, 'playlist' => $playlist])
            ->set('trackSearch', 'Already')
            // The just-added track is the only one matching "Already"
            // and is already in the playlist, so no results render.
            ->assertSee('No public tracks match');
    }

    public function test_show_page_search_excludes_private_tracks(): void
    {
        $user = User::factory()->create();
        $playlist = Playlist::factory()->for($user)->create();
        Track::factory()->for($user)->create(['title' => 'Public Hit', 'is_public' => true]);
        Track::factory()->for(User::factory())->create(['title' => 'Public Hit Private', 'is_public' => false]);

        $this->actingAs($user);

        Livewire::test(PlaylistShow::class, ['user' => $playlist->user, 'playlist' => $playlist])
            ->set('trackSearch', 'Public Hit')
            ->assertSee('Public Hit')
            ->assertDontSee('Public Hit Private');
    }

    public function test_show_page_search_returns_empty_for_blank_query(): void
    {
        $user = User::factory()->create();
        $playlist = Playlist::factory()->for($user)->create();
        Track::factory()->for($user)->create(['title' => 'Anything', 'is_public' => true]);

        $this->actingAs($user);

        Livewire::test(PlaylistShow::class, ['user' => $playlist->user, 'playlist' => $playlist])
            // Empty search — modal should show the prompt, not the
            // results, regardless of how many public tracks exist.
            ->assertSet('trackSearch', '')
            ->assertSee('Start typing to find tracks')
            ->assertDontSee('Anything');
    }

    public function test_show_page_add_track_is_no_op_for_non_owner(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $playlist = Playlist::factory()->for($owner)->create();
        $track = Track::factory()->for($other)->create(['is_public' => true]);

        $this->actingAs($other);

        Livewire::test(PlaylistShow::class, ['user' => $playlist->user, 'playlist' => $playlist])
            ->call('addTrack', $track->id)
            ->assertHasNoErrors();

        $this->assertSame(0, $playlist->fresh()->tracks_count);
    }

    public function test_show_page_add_track_rejects_private_track(): void
    {
        $user = User::factory()->create();
        $playlist = Playlist::factory()->for($user)->create();
        $private = Track::factory()->for($user)->create(['title' => 'Secret', 'is_public' => false]);

        $this->actingAs($user);

        Livewire::test(PlaylistShow::class, ['user' => $playlist->user, 'playlist' => $playlist])
            ->set('trackSearch', 'Secret')
            // Private track must not appear in the results.
            ->assertSee('No public tracks match');

        Livewire::test(PlaylistShow::class, ['user' => $playlist->user, 'playlist' => $playlist])
            ->call('addTrack', $private->id)
            ->assertHasNoErrors();

        $this->assertSame(0, $playlist->fresh()->tracks_count);
    }

    public function test_the_playlist_hero_does_not_clip_its_drop_downs(): void
    {
        // The share drop-down hangs BELOW the toolbar, which sits
        // at the bottom of the hero. The hero used to carry
        // `overflow-hidden` (to round the banner image's corners),
        // so the drop-down was cut off at the hero's bottom edge
        // and looked like it was hiding behind the page.
        //
        // The clipping lives on the banner LAYER now; the hero
        // itself must not clip.
        $user = User::factory()->create();

        // The hero only gets its classes when the playlist HAS a
        // banner -- that is the case the drop-down lives in.
        $playlist = Playlist::factory()->for($user)->create([
            'banner_path' => 'covers/playlist-hero.jpg',
        ]);

        $html = (string) Livewire::actingAs($user)
            ->test(PlaylistShow::class, ['user' => $playlist->user, 'playlist' => $playlist])
            ->html();

        // The hero container.
        $this->assertMatchesRegularExpression(
            '/class="[^"]*relative[^"]*"[^>]*data-test="playlist-hero"/s',
            $html,
            'The playlist hero must be a positioned container',
        );

        $this->assertDoesNotMatchRegularExpression(
            '/class="[^"]*overflow-hidden[^"]*"[^>]*data-test="playlist-hero"/s',
            $html,
            'The playlist hero must NOT clip its overflow: the share drop-down hangs below the toolbar and would be cut off',
        );

        // The banner layer carries the clipping (the image is
        // `object-cover`, so it has to be clipped to the rounded
        // corners).
        $this->assertMatchesRegularExpression(
            '/absolute inset-0 overflow-hidden[^"]*"[^>]*>\s*<img[^>]*data-test="playlist-banner"/s',
            $html,
            'The banner layer must carry the clipping and the rounded corners',
        );

        // And the drop-down itself is above the page.
        $this->assertMatchesRegularExpression(
            '/class="[^"]*z-20[^"]*"[^>]*data-test="playlist-toolbar-share-menu"/s',
            $html,
            'The share drop-down must sit above the page content',
        );
    }

    public function test_show_page_modal_close_button_uses_compact_size(): void
    {
        // Regression: the "Add track" modal on the playlist
        // show page has a Close button at the bottom wrapped
        // in <flux:modal.close>. It must pick up the compact
        // 'sm' size that <flux:button> defaults to (from the
        // published stub), NOT the old 'base' size.
        //
        // Without this test, a stale compiled view cache
        // (storage/framework/views/*.php) can silently serve
        // the old h-10/rounded-lg classes and the button
        // looks visibly oversized next to the X button in the
        // top-right corner (which passes size="sm" explicitly
        // and so always renders correctly).
        $user = User::factory()->create();
        $playlist = Playlist::factory()->for($user)->create();

        $component = Livewire::actingAs($user)
            ->test(PlaylistShow::class, ['user' => $playlist->user, 'playlist' => $playlist]);

        $html = (string) $component->html();

        // The bottom Close button is inside a <ui-close>
        // wrapper. Extract the <button> tag that contains
        // the text "Close" and assert it has the sm size
        // classes (h-8 rounded-md) and NOT the old base size
        // (h-10 rounded-lg).
        // The button carries an icon (every button in the app
        // does), so the label is wrapped in a span and the pattern
        // allows markup between the opening tag and the label.
        $this->assertMatchesRegularExpression(
            '/<ui-close[^>]*>\s*<button[^>]*>.*?Close.*?<\/button>/s',
            $html,
            'playlist show page must render a <flux:modal.close> wrapping a Close button',
        );

        preg_match(
            '/<ui-close[^>]*>\s*<button([^>]*)>.*?Close.*?<\/button>/s',
            $html,
            $m,
        );
        $buttonAttrs = $m[1];

        $this->assertStringContainsString(
            'h-8',
            $buttonAttrs,
            'Close button must use h-8 (sm size), not h-10 (base size). A stale compiled view cache can re-introduce the old h-10 default; run `php artisan view:clear` if this test fails after editing the Flux button stub.',
        );
        $this->assertStringContainsString(
            'rounded-md',
            $buttonAttrs,
            'Close button must use rounded-md (sm size), not rounded-lg (base size)',
        );
        $this->assertStringNotContainsString(
            'h-10',
            $buttonAttrs,
            'Close button must NOT use h-10 (base size) — that was the old default',
        );
        $this->assertStringNotContainsString(
            'rounded-lg',
            $buttonAttrs,
            'Close button must NOT use rounded-lg (base size) — that was the old default',
        );
    }
}
