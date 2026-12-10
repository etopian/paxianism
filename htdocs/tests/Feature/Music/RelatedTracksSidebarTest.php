<?php

declare(strict_types=1);

namespace Tests\Feature\Music;

use App\Livewire\Actions\AddRelatedTrack;
use App\Livewire\Tracks\Show as TracksShow;
use App\Models\Track;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\PersonaTest;
use Tests\TestCase;

/**
 * The "Related tracks" block of the track page's sidebar.
 *
 * The block lists the tracks related to the one being viewed: the
 * cover image and the title of each, and a button that opens the
 * "add to playlist" modal for it.
 *
 * The list is filtered through the policy on the server: a private
 * track of somebody else must never leak its title or its cover.
 */
class RelatedTracksSidebarTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_sidebar_lists_the_related_tracks(): void
    {
        $owner = User::factory()->create();
        $host = Track::factory()->for(PersonaTest::personaOf($owner))->create([
            'title' => 'Host track',
            'is_public' => true,
        ]);
        $related = Track::factory()->for(PersonaTest::personaOf($owner))->create([
            'title' => 'Related track',
            'is_public' => true,
        ]);

        $this->actingAs($owner);
        (new AddRelatedTrack)->add($owner, $host, $related);

        $html = (string) Livewire::actingAs($owner)
            ->test(TracksShow::class, ['persona' => $host->persona, 'track' => $host])
            ->assertOk()
            ->html();

        $this->assertStringContainsString('data-test="track-sidebar-related"', $html);
        $this->assertStringContainsString('data-test="track-sidebar-related-row"', $html);
        $this->assertStringContainsString('data-test="track-sidebar-related-title"', $html);
        $this->assertStringContainsString('Related track', $html);
        $this->assertStringContainsString('data-test="track-sidebar-related-add-to-playlist"', $html);
    }

    public function test_the_block_is_empty_without_related_tracks(): void
    {
        $owner = User::factory()->create();
        $host = Track::factory()->for(PersonaTest::personaOf($owner))->create(['is_public' => true]);

        $html = (string) Livewire::actingAs($owner)
            ->test(TracksShow::class, ['persona' => $host->persona, 'track' => $host])
            ->html();

        $this->assertStringContainsString('data-test="track-sidebar-related"', $html);
        $this->assertStringContainsString('data-test="track-sidebar-related-empty"', $html);
        $this->assertStringNotContainsString('data-test="track-sidebar-related-row"', $html);
    }

    public function test_a_private_related_track_of_somebody_else_is_not_listed(): void
    {
        // The block renders the related track's title and its
        // cover -- a private track of a stranger must not leak.
        $owner = User::factory()->create();
        $host = Track::factory()->for(PersonaTest::personaOf($owner))->create(['is_public' => true]);

        $stranger = User::factory()->create();
        $private = Track::factory()
            ->for(PersonaTest::personaOf($stranger))
            ->create(['title' => 'Secret track', 'is_public' => false]);

        // The pair is written directly: the ACTION refuses a track
        // the actor may not see, but the row can exist (a former
        // public track that went private).
        $host->relatedTracks()->attach($private->id, ['position' => 1]);

        $html = (string) Livewire::actingAs($owner)
            ->test(TracksShow::class, ['persona' => $host->persona, 'track' => $host])
            ->html();

        $this->assertStringContainsString('data-test="track-sidebar-related-empty"', $html);
        $this->assertStringNotContainsString('Secret track', $html);
    }

    public function test_the_add_to_playlist_button_dispatches_the_window_event(): void
    {
        // The dispatch lives in a bundled module: the CSP-safe
        // build of Alpine cannot parse a function body in an
        // inline expression, and `window` is not part of the
        // Alpine scope.
        $module = (string) file_get_contents(base_path('resources/js/related-tracks.js'));

        $this->assertStringContainsString('export function registerRelatedTracks(Alpine)', $module);
        $this->assertStringContainsString("Alpine.data('relatedTracks'", $module);
        $this->assertStringContainsString("new CustomEvent('show-track-playlist'", $module);

        $appJs = (string) file_get_contents(base_path('resources/js/app.js'));
        $this->assertStringContainsString(
            "import { registerRelatedTracks } from './related-tracks.js'",
            $appJs,
        );
        $this->assertStringContainsString('registerRelatedTracks(window.Alpine)', $appJs);
    }
}
