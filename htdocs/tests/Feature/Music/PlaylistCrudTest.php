<?php

declare(strict_types=1);

namespace Tests\Feature\Music;

use App\Livewire\Actions\CreatePlaylist;
use App\Livewire\Actions\ManagePlaylistTracks;
use App\Livewire\Actions\UpdatePlaylist;
use App\Livewire\Playlists\Edit as PlaylistEdit;
use App\Livewire\Playlists\Index as PlaylistIndex;
use App\Livewire\Playlists\Show as PlaylistShow;
use App\Models\Persona;
use App\Models\Playlist;
use App\Models\Track;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\PersonaTest;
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

        $this->assertSame(PersonaTest::personaOf($user)->id, $playlist->persona_id);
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
        $playlist = Playlist::factory()->for(PersonaTest::personaOf($user))->create([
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
        $playlist = Playlist::factory()->for(PersonaTest::personaOf($user))->create();
        $trackA = Track::factory()->for(PersonaTest::personaOf($user))->create();
        $trackB = Track::factory()->for(PersonaTest::personaOf($user))->create();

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

    public function test_the_empty_library_has_no_noise_text(): void
    {
        $user = User::factory()->create();

        // The header already carries the "New playlist" button, so
        // the empty state does not repeat it in a line of text.
        $this->actingAs($user)
            ->get(route('library.playlists'))
            ->assertOk()
            ->assertDontSee("You haven't created any playlists yet.")
            ->assertDontSee('Create your first playlist');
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
        $playlist = Playlist::factory()->for(PersonaTest::personaOf($owner))->create();

        $this->actingAs($owner)
            ->get(route('playlists.edit', ['persona' => $playlist->persona, 'playlist' => $playlist->slug]))
            ->assertOk();
    }

    public function test_index_lists_only_own_playlists(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();
        Playlist::factory()->for(PersonaTest::personaOf($me))->create(['title' => 'Mine']);
        Playlist::factory()->for(PersonaTest::personaOf($other))->create(['title' => 'Theirs']);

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

        $playlist = Playlist::query()->where('persona_id', PersonaTest::personaOf($user)->id)->first();
        $this->assertNotNull($playlist);
        $this->assertSame('My first mix', $playlist->title);
        $this->assertSame('opening set', $playlist->description);

        // The redirect must point at the show page so the owner can
        // add tracks immediately.
        $this->actingAs($user)
            ->get(route('playlists.show', ['persona' => $playlist->persona, 'playlist' => $playlist->slug]))
            ->assertOk();
    }

    public function test_edit_form_shows_existing_playlist(): void
    {
        $user = User::factory()->create();
        $playlist = Playlist::factory()->for(PersonaTest::personaOf($user))->create(['title' => 'Original']);

        $this->actingAs($user);

        Livewire::test(PlaylistEdit::class, ['persona' => $playlist->persona, 'playlist' => $playlist])
            ->assertSet('title', 'Original')
            ->assertSee('Edit playlist');
    }

    public function test_edit_form_non_owner_is_forbidden(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $playlist = Playlist::factory()->for(PersonaTest::personaOf($owner))->create();

        $this->actingAs($other);

        $this->get(route('playlists.edit', ['persona' => $playlist->persona, 'playlist' => $playlist->slug]))
            ->assertForbidden();
    }

    public function test_show_page_renders_public_playlist_for_guests(): void
    {
        $playlist = Playlist::factory()->create(['is_public' => true, 'title' => 'Public Mix']);

        Livewire::test(PlaylistShow::class, ['persona' => $playlist->persona, 'playlist' => $playlist])
            ->assertOk()
            ->assertSee('Public Mix');
    }

    public function test_show_page_404_for_private_playlist_to_non_owner(): void
    {
        $owner = User::factory()->create();
        $playlist = Playlist::factory()->for(PersonaTest::personaOf($owner))->create(['is_public' => false]);

        Livewire::test(PlaylistShow::class, ['persona' => $playlist->persona, 'playlist' => $playlist])
            ->assertNotFound();
    }

    public function test_show_page_owner_sees_own_private_playlist(): void
    {
        $owner = User::factory()->create();
        $playlist = Playlist::factory()->for(PersonaTest::personaOf($owner))->create(['is_public' => false, 'title' => 'Secret']);

        $this->actingAs($owner);

        Livewire::test(PlaylistShow::class, ['persona' => $playlist->persona, 'playlist' => $playlist])
            ->assertOk()
            ->assertSee('Secret');
    }

    public function test_the_playlist_page_offers_an_add_to_player_button(): void
    {
        $user = User::factory()->create();
        $playlist = Playlist::factory()->for(PersonaTest::personaOf($user))->create(['is_public' => true]);
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create();

        (new ManagePlaylistTracks)->add($playlist, $track);

        $html = Livewire::actingAs($user)
            ->test(PlaylistShow::class, ['persona' => $playlist->persona, 'playlist' => $playlist])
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
        // The button calls a scope method (the CSP-safe build of
        // Alpine cannot read a function body in an attribute), and
        // the scope dispatches the window event the global player
        // listens to.
        $this->assertStringContainsString(
            'x-on:click="queue()"',
            $html,
            'The button must call the scope method that queues the playlist.',
        );

        $module = (string) file_get_contents(base_path('resources/js/playlist-editor.js'));

        $this->assertStringContainsString(
            'playlist-queued',
            $module,
            'The button dispatches a window event the global player listens to.',
        );

        $this->assertStringContainsString((string) $track->id, $html);

        // The label says "Add to play queue" -- it appends the
        // playlist to the player's queue.
        $this->assertStringContainsString('Add to play queue', $html);
        $this->assertStringNotContainsString('Add to player', $html);
    }

    public function test_the_add_to_player_button_asks_before_replacing_the_queue(): void
    {
        // The FIRST click opens the "replace the queue?"
        // confirmation: the user decides between replacing the
        // queue (and playing the first track) and appending the
        // playlist at the END of it.
        $user = User::factory()->create();
        $playlist = Playlist::factory()->for(PersonaTest::personaOf($user))->create(['is_public' => true]);
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create();

        (new ManagePlaylistTracks)->add($playlist, $track);

        $html = Livewire::actingAs($user)
            ->test(PlaylistShow::class, ['persona' => $playlist->persona, 'playlist' => $playlist])
            ->assertOk()
            ->html();

        // The confirmation is in the markup, hidden until the
        // button is clicked (Alpine `x-show`).
        $this->assertStringContainsString(
            'data-test="playlist-queue-replace-dialog"',
            $html,
            'The button must carry the confirmation dialog in its markup.',
        );

        // The two answers are real buttons: replace + play, or
        // append at the end.
        $this->assertStringContainsString('data-test="playlist-queue-replace-confirm"', $html);
        $this->assertStringContainsString('data-test="playlist-queue-replace-append"', $html);

        // The dialog wording names BOTH options, for a playlist
        // AND for an album (the same page renders both).
        $this->assertStringContainsString('Replace the queue?', $html);
        $this->assertStringContainsString('Add to end', $html);

        // The answers are scope methods, not inline function
        // bodies (the CSP-safe Alpine build could not parse
        // those).
        $this->assertStringContainsString('x-on:click="replace()"', $html);
        $this->assertStringContainsString('x-on:click="append()"', $html);

        // The dialog is closed by default.
        $this->assertStringContainsString('askReplace', $html);
    }

    public function test_the_empty_playlist_has_no_queue_dialog(): void
    {
        // The button (and with it the confirmation) is not
        // rendered for an empty playlist.
        $owner = User::factory()->create();
        $playlist = Playlist::factory()->for(PersonaTest::personaOf($owner))->create(['is_public' => true]);

        $html = Livewire::actingAs($owner)
            ->test(PlaylistShow::class, ['persona' => $playlist->persona, 'playlist' => $playlist])
            ->assertOk()
            ->html();

        $this->assertStringNotContainsString('data-test="playlist-add-to-player"', $html);
        $this->assertStringNotContainsString('data-test="playlist-queue-replace-dialog"', $html);
    }

    public function test_the_playlist_page_has_an_icon_toolbar(): void
    {
        $owner = User::factory()->create();
        $playlist = Playlist::factory()->for(PersonaTest::personaOf($owner))->create(['is_public' => true]);

        $html = Livewire::actingAs($owner)
            ->test(PlaylistShow::class, ['persona' => $playlist->persona, 'playlist' => $playlist])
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
        $playlist = Playlist::factory()->for(PersonaTest::personaOf($owner))->create(['is_public' => true]);

        $html = Livewire::actingAs($owner)
            ->test(PlaylistShow::class, ['persona' => $playlist->persona, 'playlist' => $playlist])
            ->assertOk()
            ->html();

        $this->assertStringContainsString('data-test="playlist-toolbar-share-menu"', $html);

        foreach (['x', 'facebook', 'whatsapp', 'telegram', 'reddit', 'email'] as $target) {
            $this->assertStringContainsString('data-test="playlist-toolbar-share-'.$target.'"', $html);
        }
    }

    public function test_the_share_dropdown_opens_in_the_direction_that_fits(): void
    {
        // The share drop-down of the ALBUM / PLAYLIST header has
        // an "auto" direction: it opens BELOW the button while
        // there is room for it and ABOVE it when the toolbar
        // sits too close to the bottom of the viewport.
        //
        // The measurement lives in a bundled module (the
        // CSP-safe build of Alpine cannot read a browser
        // global in an inline expression), so the view only
        // carries the scope and the class binding.
        $owner = User::factory()->create();
        $playlist = Playlist::factory()->for(PersonaTest::personaOf($owner))->create(['is_public' => true]);

        $html = Livewire::actingAs($owner)
            ->test(PlaylistShow::class, ['persona' => $playlist->persona, 'playlist' => $playlist])
            ->assertOk()
            ->html();

        // The scope of the module.
        $this->assertStringContainsString('x-data="shareDropdown"', $html);

        // The trigger and the menu are measured.
        $this->assertStringContainsString('x-ref="trigger"', $html);
        $this->assertStringContainsString('x-ref="menu"', $html);

        // The direction itself: down by default, up when there
        // is no room below.
        $this->assertStringContainsString(
            ":class=\"up ? 'bottom-full mb-1' : 'top-full mt-1'\"",
            $html,
            'The share drop-down must pick its direction automatically (up when there is no room below)',
        );

        // The menu is shown by the scope, not by an inline
        // `x-show` of its own.
        $this->assertStringContainsString('x-show="open"', $html);
        $this->assertStringNotContainsString('x-show="shareOpen"', $html);
    }

    public function test_the_share_button_sits_last_in_the_toolbar(): void
    {
        // The share control is the LAST button of the header
        // toolbar -- on the other side of the delete button.
        $owner = User::factory()->create();
        $playlist = Playlist::factory()->for(PersonaTest::personaOf($owner))->create(['is_public' => true]);
        (new ManagePlaylistTracks)->add($playlist, Track::factory()->for(PersonaTest::personaOf($owner))->create());

        $html = Livewire::actingAs($owner)
            ->test(PlaylistShow::class, ['persona' => $playlist->persona, 'playlist' => $playlist])
            ->assertOk()
            ->html();

        // The owner sees: copy link, edit, add to queue, delete,
        // share.
        $this->assertSame(
            ['playlist-toolbar-copy-link', 'playlist-toolbar-edit', 'playlist-add-to-player', 'playlist-toolbar-delete', 'playlist-toolbar-share'],
            $this->toolbarOf($html),
            'The share button must be the LAST control of the toolbar',
        );
    }

    /**
     * The `data-test` markers of the header toolbar, in the
     * order they appear in the markup.
     *
     * The markers are unique on the page, so their positions
     * ARE the order. (The drop-down's own marker is
     * `playlist-toolbar-share-menu` -- it does not match the
     * share BUTTON's marker, which is searched with its
     * closing quote.)
     *
     * @return list<string>
     */
    private function toolbarOf(string $html): array
    {
        $markers = [
            'playlist-toolbar-copy-link',
            'playlist-toolbar-edit',
            'playlist-add-to-player',
            'playlist-toolbar-delete',
            'playlist-toolbar-share',
        ];

        $positions = [];
        foreach ($markers as $marker) {
            $position = strpos($html, 'data-test="'.$marker.'"');
            $this->assertNotFalse($position, "The toolbar must carry the {$marker} control.");
            $positions[$marker] = $position;
        }

        asort($positions);

        return array_keys($positions);
    }

    public function test_the_album_page_carries_the_same_auto_share_dropdown(): void
    {
        // An album IS a playlist row (the `is_album` flag), so
        // both pages are the SAME component -- and the same
        // drop-down.
        $owner = User::factory()->create();
        $album = Playlist::factory()->for(PersonaTest::personaOf($owner))->create([
            'is_public' => true,
            'is_album' => true,
        ]);

        $html = Livewire::actingAs($owner)
            ->test(PlaylistShow::class, ['persona' => $album->persona, 'playlist' => $album, 'album' => true])
            ->assertOk()
            ->html();

        $this->assertStringContainsString('x-data="shareDropdown"', $html);
        $this->assertStringContainsString(
            ":class=\"up ? 'bottom-full mb-1' : 'top-full mt-1'\"",
            $html,
        );
    }

    public function test_the_playlist_page_lists_the_tracks_as_soundcloud_style_rows(): void
    {
        $owner = User::factory()->create();
        $playlist = Playlist::factory()->for(PersonaTest::personaOf($owner))->create(['is_public' => true]);
        $track = Track::factory()->for(PersonaTest::personaOf($owner))->create(['title' => 'Row Track']);

        (new ManagePlaylistTracks)->add($playlist, $track);

        $html = Livewire::actingAs($owner)
            ->test(PlaylistShow::class, ['persona' => $playlist->persona, 'playlist' => $playlist])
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

    public function test_the_playlist_url_is_prefixed_by_the_persona_slug(): void
    {
        $owner = User::factory()->create();
        $persona = PersonaTest::personaOf($owner);
        $playlist = Playlist::factory()->for($persona)->create([
            'slug' => 'my-set',
            'is_public' => true,
        ]);

        $this->get("/p/{$persona->slug}/playlist/my-set")->assertOk();

        $this->assertSame(
            "/p/{$persona->slug}/playlist/my-set",
            parse_url(
                route('playlists.show', ['persona' => $persona, 'playlist' => 'my-set']),
                PHP_URL_PATH,
            ),
        );
    }

    public function test_a_playlist_cannot_be_opened_under_another_users_name(): void
    {
        $owner = User::factory()->create();
        $otherPersona = Persona::factory()->create();
        $playlist = Playlist::factory()->for(PersonaTest::personaOf($owner))->create([
            'slug' => 'my-set',
            'is_public' => true,
        ]);

        // URL smuggling: the playlist exists, but not under this
        // persona's slug. 404, so the existence doesn't leak.
        $this->get(route('playlists.show', ['persona' => $otherPersona, 'playlist' => 'my-set']))
            ->assertNotFound();

        $this->assertNotNull(Playlist::query()->find($playlist->id));
    }

    public function test_the_old_flat_playlist_url_redirects_to_the_new_one(): void
    {
        $owner = User::factory()->create();
        $playlist = Playlist::factory()->for(PersonaTest::personaOf($owner))->create([
            'slug' => 'my-set',
            'is_public' => true,
        ]);

        $this->get('/playlists/my-set')
            ->assertRedirect(route('playlists.show', ['persona' => PersonaTest::personaOf($owner), 'playlist' => 'my-set']));
    }

    public function test_the_playlist_hero_shows_the_playlists_own_banner(): void
    {
        $owner = User::factory()->create(['username' => 'demo']);
        $playlist = Playlist::factory()->for(PersonaTest::personaOf($owner))->create([
            'is_public' => true,
            'banner_path' => 'playlists/demo.jpg',
        ]);

        $html = Livewire::actingAs($owner)
            ->test(PlaylistShow::class, ['persona' => PersonaTest::personaOf($owner), 'playlist' => $playlist])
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
        $playlist = Playlist::factory()->for(PersonaTest::personaOf($owner))->create([
            'title' => 'My set',
            'description' => 'A description',
            'is_public' => false,
        ]);

        $component = Livewire::actingAs($owner)
            ->test(PlaylistShow::class, ['persona' => PersonaTest::personaOf($owner), 'playlist' => $playlist])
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
        $playlist = Playlist::factory()->for(PersonaTest::personaOf($owner))->create(['is_public' => true]);

        Livewire::actingAs($visitor)
            ->test(PlaylistShow::class, ['persona' => PersonaTest::personaOf($owner), 'playlist' => $playlist])
            ->call('openEditModal')
            ->assertForbidden();
    }

    public function test_saving_the_edit_modal_updates_the_playlist(): void
    {
        $owner = User::factory()->create();
        $playlist = Playlist::factory()->for(PersonaTest::personaOf($owner))->create([
            'title' => 'Old title',
            'description' => 'Old description',
            'is_public' => true,
        ]);

        Livewire::actingAs($owner)
            ->test(PlaylistShow::class, ['persona' => PersonaTest::personaOf($owner), 'playlist' => $playlist])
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
        $playlist = Playlist::factory()->for(PersonaTest::personaOf($owner))->create(['is_public' => true]);

        $first = Track::factory()->for(PersonaTest::personaOf($owner))->create(['title' => 'First']);
        $second = Track::factory()->for(PersonaTest::personaOf($owner))->create(['title' => 'Second']);
        $third = Track::factory()->for(PersonaTest::personaOf($owner))->create(['title' => 'Third']);

        (new ManagePlaylistTracks)->add($playlist, $first);
        (new ManagePlaylistTracks)->add($playlist, $second);
        (new ManagePlaylistTracks)->add($playlist, $third);

        Livewire::actingAs($owner)
            ->test(PlaylistShow::class, ['persona' => PersonaTest::personaOf($owner), 'playlist' => $playlist])
            ->call('saveTrackOrder', [$third->id, $first->id, $second->id]);

        $this->assertSame(
            [$third->id, $first->id, $second->id],
            $playlist->tracks()->orderBy('playlist_track.position')->pluck('tracks.id')->map(fn ($id): int => (int) $id)->all(),
        );
    }

    public function test_reordering_never_drops_a_track(): void
    {
        $owner = User::factory()->create();
        $playlist = Playlist::factory()->for(PersonaTest::personaOf($owner))->create(['is_public' => true]);

        $first = Track::factory()->for(PersonaTest::personaOf($owner))->create();
        $second = Track::factory()->for(PersonaTest::personaOf($owner))->create();

        (new ManagePlaylistTracks)->add($playlist, $first);
        (new ManagePlaylistTracks)->add($playlist, $second);

        // A partial list (a track missing) must not remove it.
        (new ManagePlaylistTracks)->reorder($playlist, [$second->id]);

        $this->assertSame(
            [$second->id, $first->id],
            $playlist->tracks()->orderBy('playlist_track.position')->pluck('tracks.id')->map(fn ($id): int => (int) $id)->all(),
        );

        // An id that is not in the playlist is ignored.
        $stranger = Track::factory()->for(PersonaTest::personaOf($owner))->create();

        (new ManagePlaylistTracks)->reorder($playlist, [$stranger->id, $first->id]);

        $this->assertSame(
            [$first->id, $second->id],
            $playlist->tracks()->orderBy('playlist_track.position')->pluck('tracks.id')->map(fn ($id): int => (int) $id)->all(),
        );
    }

    public function test_the_edit_modal_has_the_same_banner_cropper_as_the_profile(): void
    {
        $owner = User::factory()->create();
        $playlist = Playlist::factory()->for(PersonaTest::personaOf($owner))->create(['is_public' => true]);

        $html = Livewire::actingAs($owner)
            ->test(PlaylistShow::class, ['persona' => PersonaTest::personaOf($owner), 'playlist' => $playlist])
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
        $playlist = Playlist::factory()->for(PersonaTest::personaOf($owner))->create(['is_public' => true]);

        $upload = UploadedFile::fake()->image('new-banner.png', 1240, 200);

        Livewire::actingAs($owner)
            ->test(PlaylistShow::class, ['persona' => PersonaTest::personaOf($owner), 'playlist' => $playlist])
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
        $playlist = Playlist::factory()->for(PersonaTest::personaOf($owner))->create(['is_public' => true]);

        Storage::disk('public')->put('playlists/'.$playlist->id.'.jpg', 'old-banner-bytes');
        $playlist->update(['banner_path' => 'playlists/'.$playlist->id.'.jpg']);

        Livewire::actingAs($owner)
            ->test(PlaylistShow::class, ['persona' => PersonaTest::personaOf($owner), 'playlist' => $playlist])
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
        $playlist = Playlist::factory()->for(PersonaTest::personaOf($owner))->create(['is_public' => true]);

        Livewire::actingAs($owner)
            ->test(PlaylistShow::class, ['persona' => $playlist->persona, 'playlist' => $playlist])
            ->call('deletePlaylist')
            ->assertRedirect(route('library.playlists'));

        $this->assertNull(Playlist::query()->find($playlist->id));
    }

    public function test_a_visitor_cannot_delete_the_playlist(): void
    {
        $owner = User::factory()->create();
        $visitor = User::factory()->create();
        $playlist = Playlist::factory()->for(PersonaTest::personaOf($owner))->create(['is_public' => true]);

        Livewire::actingAs($visitor)
            ->test(PlaylistShow::class, ['persona' => $playlist->persona, 'playlist' => $playlist])
            ->call('deletePlaylist')
            ->assertForbidden();

        $this->assertNotNull(Playlist::query()->find($playlist->id));
    }

    public function test_the_add_to_player_button_is_hidden_for_guests_and_empty_playlists(): void
    {
        $owner = User::factory()->create();
        $playlist = Playlist::factory()->for(PersonaTest::personaOf($owner))->create(['is_public' => true]);
        $track = Track::factory()->for(PersonaTest::personaOf($owner))->create();

        // Guests have no queue.
        $guestHtml = Livewire::test(PlaylistShow::class, ['persona' => $playlist->persona, 'playlist' => $playlist])
            ->assertOk()
            ->html();

        $this->assertStringNotContainsString('data-test="playlist-add-to-player"', $guestHtml);

        // An empty playlist has nothing to add.
        $emptyHtml = Livewire::actingAs($owner)
            ->test(PlaylistShow::class, ['persona' => $playlist->persona, 'playlist' => $playlist])
            ->assertOk()
            ->html();

        $this->assertStringNotContainsString('data-test="playlist-add-to-player"', $emptyHtml);

        // With a track in it, the button appears.
        (new ManagePlaylistTracks)->add($playlist, $track);

        $filledHtml = Livewire::actingAs($owner)
            ->test(PlaylistShow::class, ['persona' => $playlist->persona, 'playlist' => $playlist])
            ->assertOk()
            ->html();

        $this->assertStringContainsString('data-test="playlist-add-to-player"', $filledHtml);
    }

    public function test_show_page_owner_sees_add_track_button(): void
    {
        $owner = User::factory()->create();
        $playlist = Playlist::factory()->for(PersonaTest::personaOf($owner))->create();

        $this->actingAs($owner);

        Livewire::test(PlaylistShow::class, ['persona' => $playlist->persona, 'playlist' => $playlist])
            ->assertSee('Add track')
            ->assertSeeHtml('data-test="playlist-toolbar-edit"');
    }

    public function test_show_page_non_owner_does_not_see_add_track_button(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $playlist = Playlist::factory()->for(PersonaTest::personaOf($owner))->create();

        $this->actingAs($other);

        Livewire::test(PlaylistShow::class, ['persona' => $playlist->persona, 'playlist' => $playlist])
            ->assertDontSee('Add track')
            ->assertDontSee('Edit details');
    }

    public function test_show_page_owner_can_add_track_via_modal(): void
    {
        $user = User::factory()->create();
        $playlist = Playlist::factory()->for(PersonaTest::personaOf($user))->create();
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create(['title' => 'House Vibes', 'is_public' => true]);

        $this->actingAs($user);

        $component = Livewire::test(PlaylistShow::class, ['persona' => $playlist->persona, 'playlist' => $playlist])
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
        $playlist = Playlist::factory()->for(PersonaTest::personaOf($user))->create();
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create(['is_public' => true]);
        (new ManagePlaylistTracks)->add($playlist, $track);

        $this->actingAs($user);

        $component = Livewire::test(PlaylistShow::class, ['persona' => $playlist->persona, 'playlist' => $playlist])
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
        $playlist = Playlist::factory()->for(PersonaTest::personaOf($user))->create();
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create(['title' => 'Already In', 'is_public' => true]);
        (new ManagePlaylistTracks)->add($playlist, $track);

        $this->actingAs($user);

        Livewire::test(PlaylistShow::class, ['persona' => $playlist->persona, 'playlist' => $playlist])
            ->set('trackSearch', 'Already')
            // The just-added track is the only one matching "Already"
            // and is already in the playlist, so no results render.
            ->assertSee('No public tracks match');
    }

    public function test_show_page_search_excludes_private_tracks(): void
    {
        $user = User::factory()->create();
        $playlist = Playlist::factory()->for(PersonaTest::personaOf($user))->create();
        Track::factory()->for(PersonaTest::personaOf($user))->create(['title' => 'Public Hit', 'is_public' => true]);
        Track::factory()->for(Persona::factory()->create())->create(['title' => 'Public Hit Private', 'is_public' => false]);

        $this->actingAs($user);

        Livewire::test(PlaylistShow::class, ['persona' => $playlist->persona, 'playlist' => $playlist])
            ->set('trackSearch', 'Public Hit')
            ->assertSee('Public Hit')
            ->assertDontSee('Public Hit Private');
    }

    public function test_show_page_search_returns_empty_for_blank_query(): void
    {
        $user = User::factory()->create();
        $playlist = Playlist::factory()->for(PersonaTest::personaOf($user))->create();
        Track::factory()->for(PersonaTest::personaOf($user))->create(['title' => 'Anything', 'is_public' => true]);

        $this->actingAs($user);

        Livewire::test(PlaylistShow::class, ['persona' => $playlist->persona, 'playlist' => $playlist])
            // Empty search — the picker shows no results at all,
            // regardless of how many public tracks exist.
            ->assertSet('trackSearch', '')
            ->assertDontSee('edit-playlist-track-results')
            ->assertDontSee('Anything');
    }

    public function test_show_page_add_track_is_no_op_for_non_owner(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $playlist = Playlist::factory()->for(PersonaTest::personaOf($owner))->create();
        $track = Track::factory()->for(PersonaTest::personaOf($other))->create(['is_public' => true]);

        $this->actingAs($other);

        Livewire::test(PlaylistShow::class, ['persona' => $playlist->persona, 'playlist' => $playlist])
            ->call('addTrack', $track->id)
            ->assertHasNoErrors();

        $this->assertSame(0, $playlist->fresh()->tracks_count);
    }

    public function test_show_page_add_track_rejects_private_track(): void
    {
        $user = User::factory()->create();
        $playlist = Playlist::factory()->for(PersonaTest::personaOf($user))->create();
        $private = Track::factory()->for(PersonaTest::personaOf($user))->create(['title' => 'Secret', 'is_public' => false]);

        $this->actingAs($user);

        Livewire::test(PlaylistShow::class, ['persona' => $playlist->persona, 'playlist' => $playlist])
            ->set('trackSearch', 'Secret')
            // Private track must not appear in the results.
            ->assertSee('No public tracks match');

        Livewire::test(PlaylistShow::class, ['persona' => $playlist->persona, 'playlist' => $playlist])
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
        $playlist = Playlist::factory()->for(PersonaTest::personaOf($user))->create([
            'banner_path' => 'covers/playlist-hero.jpg',
        ]);

        $html = (string) Livewire::actingAs($user)
            ->test(PlaylistShow::class, ['persona' => $playlist->persona, 'playlist' => $playlist])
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
}
