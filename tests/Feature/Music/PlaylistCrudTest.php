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
            ->get(route('playlists.edit', $playlist))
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
            ->get(route('playlists.show', ['playlist' => $playlist->slug]))
            ->assertOk();
    }

    public function test_edit_form_shows_existing_playlist(): void
    {
        $user = User::factory()->create();
        $playlist = Playlist::factory()->for($user)->create(['title' => 'Original']);

        $this->actingAs($user);

        Livewire::test(PlaylistEdit::class, ['playlist' => $playlist])
            ->assertSet('title', 'Original')
            ->assertSee('Edit playlist');
    }

    public function test_edit_form_non_owner_is_forbidden(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $playlist = Playlist::factory()->for($owner)->create();

        $this->actingAs($other);

        $this->get(route('playlists.edit', ['playlist' => $playlist->slug]))
            ->assertForbidden();
    }

    public function test_show_page_renders_public_playlist_for_guests(): void
    {
        $playlist = Playlist::factory()->create(['is_public' => true, 'title' => 'Public Mix']);

        Livewire::test(PlaylistShow::class, ['playlist' => $playlist])
            ->assertOk()
            ->assertSee('Public Mix');
    }

    public function test_show_page_404_for_private_playlist_to_non_owner(): void
    {
        $owner = User::factory()->create();
        $playlist = Playlist::factory()->for($owner)->create(['is_public' => false]);

        Livewire::test(PlaylistShow::class, ['playlist' => $playlist])
            ->assertNotFound();
    }

    public function test_show_page_owner_sees_own_private_playlist(): void
    {
        $owner = User::factory()->create();
        $playlist = Playlist::factory()->for($owner)->create(['is_public' => false, 'title' => 'Secret']);

        $this->actingAs($owner);

        Livewire::test(PlaylistShow::class, ['playlist' => $playlist])
            ->assertOk()
            ->assertSee('Secret');
    }

    public function test_show_page_owner_sees_add_track_button(): void
    {
        $owner = User::factory()->create();
        $playlist = Playlist::factory()->for($owner)->create();

        $this->actingAs($owner);

        Livewire::test(PlaylistShow::class, ['playlist' => $playlist])
            ->assertSee('Add track')
            ->assertSee('Edit details');
    }

    public function test_show_page_non_owner_does_not_see_add_track_button(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $playlist = Playlist::factory()->for($owner)->create();

        $this->actingAs($other);

        Livewire::test(PlaylistShow::class, ['playlist' => $playlist])
            ->assertDontSee('Add track')
            ->assertDontSee('Edit details');
    }

    public function test_show_page_owner_can_add_track_via_modal(): void
    {
        $user = User::factory()->create();
        $playlist = Playlist::factory()->for($user)->create();
        $track = Track::factory()->for($user)->create(['title' => 'House Vibes', 'is_public' => true]);

        $this->actingAs($user);

        $component = Livewire::test(PlaylistShow::class, ['playlist' => $playlist])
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

        $component = Livewire::test(PlaylistShow::class, ['playlist' => $playlist])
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

        Livewire::test(PlaylistShow::class, ['playlist' => $playlist])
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

        Livewire::test(PlaylistShow::class, ['playlist' => $playlist])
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

        Livewire::test(PlaylistShow::class, ['playlist' => $playlist])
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

        Livewire::test(PlaylistShow::class, ['playlist' => $playlist])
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

        Livewire::test(PlaylistShow::class, ['playlist' => $playlist])
            ->set('trackSearch', 'Secret')
            // Private track must not appear in the results.
            ->assertSee('No public tracks match');

        Livewire::test(PlaylistShow::class, ['playlist' => $playlist])
            ->call('addTrack', $private->id)
            ->assertHasNoErrors();

        $this->assertSame(0, $playlist->fresh()->tracks_count);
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
            ->test(PlaylistShow::class, ['playlist' => $playlist]);

        $html = (string) $component->html();

        // The bottom Close button is inside a <ui-close>
        // wrapper. Extract the <button> tag that contains
        // the text "Close" and assert it has the sm size
        // classes (h-8 rounded-md) and NOT the old base size
        // (h-10 rounded-lg).
        $this->assertMatchesRegularExpression(
            '/<ui-close[^>]*>\s*<button[^>]*>\s*Close\s*<\/button>/s',
            $html,
            'playlist show page must render a <flux:modal.close> wrapping a Close button',
        );

        preg_match(
            '/<ui-close[^>]*>\s*<button([^>]*)>\s*Close\s*<\/button>/s',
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
