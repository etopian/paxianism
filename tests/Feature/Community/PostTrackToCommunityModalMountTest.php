<?php

declare(strict_types=1);

namespace Tests\Feature\Community;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Pins the contract that the
 * "Post to community" modal is mounted
 * in both the in-app and landing
 * layouts, so a three-dot menu click
 * on any track card (Stream, Profile,
 * Library, Tags, etc.) can open it.
 *
 * The modal is a top-level Livewire
 * component (not nested in any per-
 * page Livewire parent) because the
 * track card is rendered inside many
 * different Livewire parents, and we
 * want a single mount point that
 * works regardless of which page the
 * user is on.
 */
class PostTrackToCommunityModalMountTest extends TestCase
{
    use RefreshDatabase;

    public function test_in_app_layout_mounts_the_modal(): void
    {
        // The in-app header (layouts/app/header.blade.php)
        // is used by the dashboard, library, profile,
        // upload, and similar auth-required pages. Pick
        // the dashboard -- it's behind {current_team} so
        // we need a user with a personal team (User
        // factory auto-creates one).
        $user = User::factory()->create();
        $team = $user->currentTeam;

        $html = $this->actingAs($user)
            ->get(route('dashboard'))
            ->getContent();

        // The modal is a Flux modal with a data-test
        // attribute so the test stays robust to Flux
        // markup changes. We assert the data-test
        // attribute is present (the modal HTML is in
        // the response, even though `open=false` so
        // the body is hidden via x-show).
        $this->assertStringContainsString(
            'data-test="post-track-to-community-modal"',
            $html,
            'The "Post to community" modal should be mounted in the in-app layout so the three-dot menu on any track card can open it.',
        );
    }

    public function test_landing_layout_mounts_the_modal(): void
    {
        // The landing layout is used by the public
        // stream index, profile pages, and the
        // community discover / show pages. A guest
        // visiting / should still see the modal in
        // the DOM (so JS that opens it works
        // immediately if they later sign in).
        $html = $this->get(route('stream.index'))->getContent();

        $this->assertStringContainsString(
            'data-test="post-track-to-community-modal"',
            $html,
            'The "Post to community" modal should be mounted in the landing layout so guests on the public homepage can still find it once they sign in.',
        );
    }
}
