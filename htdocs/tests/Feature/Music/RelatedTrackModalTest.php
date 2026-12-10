<?php

declare(strict_types=1);

namespace Tests\Feature\Music;

use App\Livewire\Stream\Index as StreamIndex;
use App\Livewire\Tracks\RelatedTrackModal;
use App\Models\Track;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\PersonaTest;
use Tests\TestCase;

/**
 * Coverage for the "add as related track" modal:
 *
 *   - the "Add as related track" item in the kebab menu of a track
 *     card (and its absence for a guest);
 *   - the layout-level modal: the list of the active persona's own
 *     tracks, the search over them and the add action.
 */
class RelatedTrackModalTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_modal_opens_with_the_track_and_the_users_own_tracks(): void
    {
        $user = PersonaTest::actAs(User::factory()->create());
        $persona = PersonaTest::personaOf($user);

        $track = Track::factory()->for($persona)->create([
            'title' => 'Midnight Drive',
            'is_public' => true,
        ]);

        $host = Track::factory()->for($persona)->create(['title' => 'Sunset Run']);

        $component = Livewire::actingAs($user)
            ->test(RelatedTrackModal::class)
            ->call('openForTrack', $track->id)
            ->assertSet('open', true)
            ->assertSet('trackTitle', 'Midnight Drive');

        $html = $component->html();

        $this->assertStringContainsString('data-test="related-track-modal"', $html);
        $this->assertStringContainsString('data-test="related-track-list"', $html);
        $this->assertStringContainsString('Sunset Run', $html);
    }

    public function test_the_track_list_can_be_searched(): void
    {
        $user = PersonaTest::actAs(User::factory()->create());
        $persona = PersonaTest::personaOf($user);

        Track::factory()->for($persona)->create(['title' => 'Sunset run']);
        Track::factory()->for($persona)->create(['title' => 'Late night']);

        $track = Track::factory()->for($persona)->create(['is_public' => true]);

        $html = (string) Livewire::actingAs($user)
            ->test(RelatedTrackModal::class)
            ->call('openForTrack', $track->id)
            ->set('search', 'Sunset')
            ->html();

        $this->assertStringContainsString('Sunset run', $html);
        $this->assertStringNotContainsString('Late night', $html);
        $this->assertStringContainsString('data-test="related-track-search"', $html);
    }

    public function test_a_search_that_matches_nothing_says_so(): void
    {
        $user = PersonaTest::actAs(User::factory()->create());
        $persona = PersonaTest::personaOf($user);

        Track::factory()->for($persona)->create(['title' => 'Sunset run']);

        $track = Track::factory()->for($persona)->create(['is_public' => true]);

        $html = (string) Livewire::actingAs($user)
            ->test(RelatedTrackModal::class)
            ->call('openForTrack', $track->id)
            ->set('search', 'zzz')
            ->html();

        $this->assertStringContainsString('data-test="related-track-empty"', $html);
        $this->assertStringContainsString('No track matches your search', $html);
    }

    public function test_the_track_becomes_a_related_track_of_the_picked_one(): void
    {
        $user = PersonaTest::actAs(User::factory()->create());
        $persona = PersonaTest::personaOf($user);

        $track = Track::factory()->for($persona)->create(['is_public' => true]);
        $host = Track::factory()->for($persona)->create();

        Livewire::actingAs($user)
            ->test(RelatedTrackModal::class)
            ->call('openForTrack', $track->id)
            ->call('addAsRelated', $host->id)
            ->assertHasNoErrors()
            ->assertSet('addedTrackIds', [(int) $host->id]);

        $this->assertDatabaseHas('related_tracks', [
            'track_id' => $host->id,
            'related_track_id' => $track->id,
        ]);
    }

    public function test_the_same_pair_twice_is_refused(): void
    {
        $user = PersonaTest::actAs(User::factory()->create());
        $persona = PersonaTest::personaOf($user);

        $track = Track::factory()->for($persona)->create(['is_public' => true]);
        $host = Track::factory()->for($persona)->create();

        Livewire::actingAs($user)
            ->test(RelatedTrackModal::class)
            ->call('openForTrack', $track->id)
            ->call('addAsRelated', $host->id);

        Livewire::actingAs($user)
            ->test(RelatedTrackModal::class)
            ->call('openForTrack', $track->id)
            ->call('addAsRelated', $host->id)
            ->assertHasErrors('trackId');

        $this->assertSame(1, $host->relatedTracks()->count());
    }

    public function test_a_track_of_somebody_else_cannot_be_the_host(): void
    {
        // The relation belongs to the artist: nobody may attach a
        // track to a track of somebody else.
        $user = PersonaTest::actAs(User::factory()->create());
        $persona = PersonaTest::personaOf($user);

        $otherOwner = User::factory()->create();
        $otherHost = Track::factory()->for(PersonaTest::personaOf($otherOwner))->create();
        $track = Track::factory()->for($persona)->create(['is_public' => true]);

        Livewire::actingAs($user)
            ->test(RelatedTrackModal::class)
            ->call('openForTrack', $track->id)
            ->call('addAsRelated', $otherHost->id)
            ->assertHasErrors('trackId');

        $this->assertDatabaseCount('related_tracks', 0);
    }

    public function test_a_private_track_of_somebody_else_is_never_related(): void
    {
        // The host's sidebar block renders the related track's
        // title and its cover -- a private track of a stranger must
        // not leak through it.
        $user = PersonaTest::actAs(User::factory()->create());
        $persona = PersonaTest::personaOf($user);

        $otherOwner = User::factory()->create();
        $private = Track::factory()
            ->for(PersonaTest::personaOf($otherOwner))
            ->create(['is_public' => false]);

        $host = Track::factory()->for($persona)->create();

        Livewire::actingAs($user)
            ->test(RelatedTrackModal::class)
            ->call('openForTrack', $private->id)
            ->assertSet('open', false);

        $this->assertDatabaseCount('related_tracks', 0);
    }

    public function test_a_guest_cannot_related_a_track(): void
    {
        $owner = User::factory()->create();
        $persona = PersonaTest::personaOf($owner);

        $track = Track::factory()->for($persona)->create(['is_public' => true]);
        $host = Track::factory()->for($persona)->create();

        Livewire::test(RelatedTrackModal::class)
            ->call('openForTrack', $track->id)
            ->assertSet('open', false);

        $this->assertDatabaseCount('related_tracks', 0);
    }

    public function test_the_modal_is_mounted_on_both_layouts(): void
    {
        $landing = (string) file_get_contents(resource_path('views/layouts/landing.blade.php'));
        $app = (string) file_get_contents(resource_path('views/layouts/app/header.blade.php'));

        $this->assertStringContainsString('<livewire:tracks.related-track-modal />', $landing);
        $this->assertStringContainsString('<livewire:tracks.related-track-modal />', $app);
    }

    public function test_the_modal_listens_for_the_window_event(): void
    {
        // The opener is a WINDOW event, and the modal listens for it
        // with ALPINE -- not with a Livewire `#[On]` handler: Livewire
        // v4 only catches the events that carry its own marker, so a
        // plain `window.dispatchEvent(new CustomEvent(...))` would
        // never reach a `#[On]`.
        $user = PersonaTest::actAs(User::factory()->create());
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create(['is_public' => true]);

        $html = (string) Livewire::actingAs($user)
            ->test(RelatedTrackModal::class)
            ->call('openForTrack', $track->id)
            ->html();

        $this->assertStringContainsString(
            'x-on:show-track-related.window="$wire.openForTrack($event.detail.id)"',
            $html,
        );
    }

    public function test_the_card_item_dispatches_the_window_event(): void
    {
        // The dispatch lives in the bundled module (the CSP-safe
        // build of Alpine cannot parse a function body in an inline
        // expression), and the card's item calls it.
        $module = (string) file_get_contents(base_path('resources/js/track-card.js'));

        $this->assertStringContainsString('addAsRelatedTrack()', $module);
        $this->assertStringContainsString("new CustomEvent('show-track-related'", $module);

        $user = PersonaTest::actAs(User::factory()->create());
        Track::factory()->for(PersonaTest::personaOf($user))->create(['is_public' => true]);

        $html = (string) Livewire::actingAs($user)
            ->test(StreamIndex::class)
            ->html();

        $this->assertStringContainsString('x-on:click="addAsRelatedTrack()"', $html);
    }

    public function test_the_track_card_carries_the_add_as_related_track_item(): void
    {
        $user = PersonaTest::actAs(User::factory()->create());
        Track::factory()->for(PersonaTest::personaOf($user))->create(['is_public' => true]);

        $html = (string) Livewire::actingAs($user)
            ->test(StreamIndex::class)
            ->html();

        $this->assertStringContainsString('data-test="track-card-soundcloud-add-as-related"', $html);
        $this->assertStringContainsString(__('Add as related track'), $html);
    }

    public function test_a_guest_does_not_see_the_add_as_related_track_item(): void
    {
        // A guest has no persona to relate the track to.
        $owner = User::factory()->create();
        Track::factory()->for(PersonaTest::personaOf($owner))->create(['is_public' => true]);

        $html = (string) Livewire::test(StreamIndex::class)
            ->html();

        $this->assertStringNotContainsString('data-test="track-card-soundcloud-add-as-related"', $html);
    }
}
