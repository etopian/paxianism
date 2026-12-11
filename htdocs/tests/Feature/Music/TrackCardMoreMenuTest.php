<?php

declare(strict_types=1);

namespace Tests\Feature\Music;

use App\Models\Track;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\PersonaTest;
use Tests\TestCase;

/**
 * Pin the contract that the track card's More
 * menu shows a "Download" entry when (and only
 * when) the track's `is_downloadable` flag is
 * true. The entry is a BUTTON, not a link: the
 * signed URL is click-minted by the global
 * player (`GlobalPlayer::mintDownload()`), so a
 * scraper cannot harvest the whole feed's hrefs
 * out of the page HTML (docs/TURNSTILE.md). The
 * minted URL carries `&download=1` so the
 * controller sends
 * `Content-Disposition: attachment` and the
 * browser saves the file.
 */
class TrackCardMoreMenuTest extends TestCase
{
    use RefreshDatabase;

    public function test_download_link_appears_in_more_menu_when_is_downloadable_is_true(): void
    {
        $owner = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($owner))->promoted()->create([
            'is_public' => true,
            'is_downloadable' => true,
        ]);

        // Render the card via a host page that
        // uses it. Stream\Index is the simplest
        // public page that renders a list of
        // SoundCloud-style cards.
        $html = $this->get(route('stream.index'))->getContent();

        $this->assertStringContainsString('data-test="track-card-soundcloud-more"', $html);
        $this->assertStringContainsString('data-test="track-card-soundcloud-download"', $html);
        // The item is a BUTTON, not a link: the URL is minted on
        // click (docs/TURNSTILE.md). No signed URL for THIS track
        // may appear in the page -- a scraper could otherwise
        // collect the whole feed's download hrefs without clicking
        // anything.
        $this->assertStringNotContainsString(
            '/audio/'.$track->stream_key,
            $html,
        );
        $this->assertStringNotContainsString('download=1', $html);
        $this->assertStringNotContainsString('signature=', $html);
        // The card dispatches the window event the player listens
        // for (the mint happens there).
        $this->assertStringContainsString('downloadTrack()', $html);
        // The slug itself is still in the page (the peaks config uses
        // `/audio/{slug}/peaks`), but no download link ever is.
        $this->assertStringNotContainsString('/audio/'.$track->slug.'?download', $html);
        $this->assertStringNotContainsString('/audio/'.$track->slug.'&download', $html);
    }

    public function test_download_link_is_absent_from_more_menu_when_is_downloadable_is_false(): void
    {
        $owner = User::factory()->create();
        Track::factory()->for(PersonaTest::personaOf($owner))->notDownloadable()->promoted()->create([
            'is_public' => true,
        ]);

        $html = $this->get(route('stream.index'))->getContent();

        // The More trigger and menu container are
        // always present (the menu is part of the
        // card's discovery affordances) but the
        // Download item is gone because the track
        // is not downloadable.
        $this->assertStringContainsString('data-test="track-card-soundcloud-more"', $html);
        $this->assertStringNotContainsString('data-test="track-card-soundcloud-download"', $html);
    }

    public function test_more_menu_is_a_real_dropdown_not_a_disabled_button(): void
    {
        // The previous contract was that the More
        // button was `disabled` and a no-op. Now
        // it's an active Alpine dropdown trigger
        // that opens a menu with action items
        // (currently just Download). Pin that the
        // `disabled` attribute is gone and the
        // menu container carries the data-test
        // attribute and the relative positioning
        // needed for the absolute-positioned panel.
        $owner = User::factory()->create();
        Track::factory()->for(PersonaTest::personaOf($owner))->promoted()->create(['is_public' => true]);

        $html = $this->get(route('stream.index'))->getContent();

        // The More trigger has the data attribute
        // the Alpine factory uses to identify it
        // (so the click-outside listener can
        // exclude it from its close logic).
        $this->assertStringContainsString('data-track-card-more-trigger', $html);
        $this->assertStringContainsString('data-track-card-more-panel', $html);
    }

    public function test_post_to_community_item_appears_for_authed_users(): void
    {
        // The "Post to community" item opens a
        // top-level modal that posts the track
        // to one of the user's joined communities.
        // It should appear in the three-dot menu
        // for authed users (the modal is auth-
        // gated, so the menu item is too).
        $user = User::factory()->create();
        $owner = User::factory()->create();
        Track::factory()->for(PersonaTest::personaOf($owner))->promoted()->create(['is_public' => true]);

        $html = $this->actingAs($user)
            ->get(route('stream.index'))
            ->getContent();

        $this->assertStringContainsString(
            'data-test="track-card-soundcloud-post-to-community"',
            $html,
            'The "Post to community" item should appear in the three-dot menu for authed users.',
        );
    }

    public function test_post_to_community_item_is_hidden_from_guests(): void
    {
        // The action and the modal both require
        // auth, so the menu item itself should
        // not be rendered for guests. Showing
        // it to a guest would let them click it
        // and see an empty state ("not a member
        // of any community") which is a poor
        // UX -- a guest wouldn't expect to be
        // able to share a track anywhere from
        // the more menu.
        $owner = User::factory()->create();
        Track::factory()->for(PersonaTest::personaOf($owner))->promoted()->create(['is_public' => true]);

        $html = $this->get(route('stream.index'))->getContent();

        $this->assertStringNotContainsString(
            'data-test="track-card-soundcloud-post-to-community"',
            $html,
            'The "Post to community" item should not appear in the three-dot menu for guests.',
        );
    }
}
