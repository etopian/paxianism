<?php

declare(strict_types=1);

namespace Tests\Feature\Music;

use App\Livewire\Profiles\Show as ProfileShow;
use App\Models\Track;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\PersonaTest;
use Tests\TestCase;

/**
 * The track page already has an Edit button
 * in the hero, but track owners browsing
 * their own tracks on listing pages (stream,
 * library, profile) need a shortcut: a quick
 * Edit button on every track card so they
 * don't have to click through to the track
 * page first.
 *
 * The button is owner-only (a viewer who's
 * not the owner sees no edit affordance at
 * all) and links to the track page with
 * `?edit=1` so the Tracks\Show component's
 * mount() method auto-opens the edit modal
 * -- the modal itself only lives on the
 * track page because that's where the
 * track's full state is. A duplicated modal
 * on every listing page would mean a
 * separate Livewire component per page just
 * to host it (wasteful, and they'd all
 * drift over time).
 */
class CardEditButtonTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_sees_edit_button_on_their_own_card(): void
    {
        $owner = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($owner))->create([
            'title' => 'Editable Track',
            'is_public' => true,
        ]);

        Livewire::actingAs($owner)
            ->test(ProfileShow::class, ['persona' => PersonaTest::personaOf($owner), 'tab' => 'tracks'])
            ->assertSee('data-test="track-card-soundcloud-edit"', false);
    }

    public function test_non_owner_does_not_see_edit_button(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($owner))->create([
            'title' => 'Other people\'s track',
            'is_public' => true,
        ]);

        Livewire::actingAs($other)
            ->test(ProfileShow::class, ['persona' => PersonaTest::personaOf($owner), 'tab' => 'tracks'])
            ->assertDontSee('data-test="track-card-soundcloud-edit"', false);
    }

    public function test_guest_does_not_see_edit_button(): void
    {
        $owner = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($owner))->create([
            'title' => 'Public track',
            'is_public' => true,
        ]);

        Livewire::test(ProfileShow::class, ['persona' => PersonaTest::personaOf($owner), 'tab' => 'tracks'])
            ->assertDontSee('data-test="track-card-soundcloud-edit"', false);
    }

    public function test_edit_button_links_to_track_page_with_edit_query_param(): void
    {
        // The button must deep-link to
        // `/track/{slug}?edit=1` so the
        // destination's mount() can
        // auto-open the modal. A button
        // that calls a Livewire method
        // instead would mean every
        // listing page needs its own
        // Livewire method + duplicated
        // edit modal -- this single-
        // destination approach is the
        // SoundCloud pattern.
        $owner = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($owner))->create([
            'title' => 'Editable Track',
            'slug' => 'editable-track',
            'is_public' => true,
        ]);

        $html = Livewire::actingAs($owner)
            ->test(ProfileShow::class, ['persona' => PersonaTest::personaOf($owner), 'tab' => 'tracks'])
            ->html();

        $expected = route('tracks.show', ['persona' => PersonaTest::personaOf($owner), 'track' => $track->slug]).'?edit=1';
        $this->assertStringContainsString(
            $expected,
            $html,
            'The edit button must link to the track page with ?edit=1 so the destination can auto-open the edit modal',
        );
    }

    public function test_edit_button_has_aria_label_for_accessibility(): void
    {
        // The card's action row is icon-
        // heavy; the aria-label is the
        // primary way a screen reader
        // user identifies the button.
        // Without it, the button reads
        // as a bare pencil glyph with
        // no context.
        $owner = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($owner))->create([
            'title' => 'My Track',
            'is_public' => true,
        ]);

        $html = Livewire::actingAs($owner)
            ->test(ProfileShow::class, ['persona' => PersonaTest::personaOf($owner), 'tab' => 'tracks'])
            ->html();

        // The button's aria-label uses
        // the `__()` helper to produce
        // "Edit :title" -- the test
        // pins the contract that the
        // title is interpolated, so a
        // future refactor that drops
        // the title from the label
        // (making every card read just
        // "Edit") fails CI.
        $this->assertStringContainsString(
            'aria-label="Edit My Track"',
            $html,
            'Edit button must have a per-card aria-label that includes the track title for screen reader users',
        );
    }
}
