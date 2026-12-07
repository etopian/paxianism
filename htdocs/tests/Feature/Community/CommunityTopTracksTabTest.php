<?php

declare(strict_types=1);

namespace Tests\Feature\Community;

use App\Livewire\Communities\Show as CommunityShow;
use App\Models\Community;
use App\Models\CommunityPost;
use App\Models\Track;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\PersonaTest;
use Tests\TestCase;

/**
 * Tests for the "Top Tracks" tab on the
 * community show page.
 *
 * The tab is a separate feed surface
 * (not a sort of the post feed): it lists
 * the top-liked tracks that have been
 * shared (pinned) in the community, ranked
 * by `likes_count DESC`. It is activated
 * by the `?view=tracks` query parameter.
 *
 * Contract:
 *   1. The tab is rendered as a sibling
 *      of the existing Hot / New / Top /
 *      Controversial sort tabs.
 *   2. When `?view=tracks` is set, the
 *      main column shows the top tracks
 *      (not the post feed).
 *   3. The tracks are ranked by
 *      `likes_count DESC` (then by
 *      `created_at DESC` as a tie-breaker).
 *   4. A track qualifies only if at least
 *      one post in this community has
 *      `pinned_track_id = tracks.id`.
 *   5. PRIVATE tracks (is_public = false)
 *      are NEVER listed, even if they have
 *      been pinned -- listing them would
 *      leak the existence of a private URL.
 *   6. Posts that are REMOVED by a mod do
 *      not contribute their pinned track
 *      to the list (the `visible()` scope
 *      on the post query filters them).
 *   7. The tab is highlighted when
 *      `view=tracks`, and the post sort
 *      tab is NOT highlighted (the two
 *      states are independent).
 *   8. The cap is 20 tracks.
 */
class CommunityTopTracksTabTest extends TestCase
{
    use RefreshDatabase;

    public function test_top_tracks_tab_is_present_in_the_sort_tabs(): void
    {
        $community = Community::factory()->create();

        $html = $this->get(route('communities.show', ['community' => $community->slug]))
            ->getContent();

        // The "Top Tracks" tab is a sibling
        // of the existing Hot / New / Top /
        // Controversial tabs, sharing the
        // `data-test="community-sort-tabs"`
        // wrapper so a single test marker
        // covers both the post-sort tabs
        // and the new view-switch tab.
        $this->assertStringContainsString('data-test="community-sort-tabs"', $html);
        $this->assertStringContainsString('Top Tracks', $html);
        $this->assertStringContainsString('data-view="tracks"', $html);
    }

    public function test_top_tracks_tab_is_highlighted_when_view_is_tracks(): void
    {
        $community = Community::factory()->create();

        $html = (string) Livewire::test(CommunityShow::class, ['community' => $community])
            ->set('view', 'tracks')
            ->html();

        // The Top Tracks tab has the active
        // (`bg-rose-500 text-white`) class
        // when the view=tracks URL is
        // active, AND none of the post-sort
        // tabs do (the post-sort tabs use
        // their `$view === 'posts' &&
        // $sort === $key` check, which
        // is false because the view is
        // not 'posts').
        $this->assertMatchesRegularExpression(
            '/<a\b[^>]*data-view="tracks"[^>]*>.*?<\/a>/s',
            $html,
            'The Top Tracks tab must be present in the rendered HTML.',
        );
        // Use a helper to find the
        // <a> tag with data-view="tracks"
        // and assert it carries the
        // active class.
        $this->assertTabHasActiveClass($html, 'data-view="tracks"', 'The Top Tracks tab must be highlighted when ?view=tracks is active.');
    }

    public function test_post_sort_tabs_are_not_highlighted_when_view_is_tracks(): void
    {
        // Switching to the Top Tracks
        // surface should NOT leave the
        // "Top" post-sort tab highlighted
        // (they're independent active
        // states).
        $community = Community::factory()->create();

        $html = (string) Livewire::test(CommunityShow::class, ['community' => $community])
            ->set('view', 'tracks')
            ->html();

        // The "Top" sort tab has
        // `data-sort="top"`. Its active
        // state requires `$view === 'posts'
        // && $sort === 'top'`. The first
        // condition fails here, so it
        // should NOT be highlighted.
        $this->assertTabDoesNotHaveActiveClass($html, 'data-sort="top"', 'The "Top" post-sort tab must NOT be highlighted when the view is "tracks".');
    }

    /**
     * Helper: assert that the <a> tag
     * in $html carrying $marker (e.g.
     * 'data-sort="top"' or
     * 'data-view="tracks"') also carries
     * the active tab classes
     * `bg-rose-500 text-white`.
     */
    private function assertTabHasActiveClass(string $html, string $marker, string $message): void
    {
        $tag = $this->extractTabTag($html, $marker);
        $this->assertNotNull($tag, "Could not find <a> tag with {$marker} in rendered HTML.");
        $this->assertStringContainsString('bg-rose-500', $tag, $message);
        $this->assertStringContainsString('text-white', $tag, $message);
    }

    /**
     * Helper: assert that the <a> tag
     * in $html carrying $marker does NOT
     * carry the active tab classes
     * `bg-rose-500 text-white`.
     */
    private function assertTabDoesNotHaveActiveClass(string $html, string $marker, string $message): void
    {
        $tag = $this->extractTabTag($html, $marker);
        $this->assertNotNull($tag, "Could not find <a> tag with {$marker} in rendered HTML.");
        $this->assertStringNotContainsString('bg-rose-500', $tag, $message);
    }

    /**
     * Extract the <a>...</a> element
     * whose attributes include $marker
     * (e.g. 'data-sort="top"').
     *
     * Returns null if no such tag is
     * found.
     */
    private function extractTabTag(string $html, string $marker): ?string
    {
        $pattern = '/<a\b[^>]*'.preg_quote($marker, '/').'[^>]*>.*?<\/a>/s';
        if (preg_match($pattern, $html, $m) === 1) {
            return $m[0];
        }

        return null;
    }

    public function test_top_tracks_view_lists_pinned_tracks_sorted_by_likes(): void
    {
        $community = Community::factory()->create();
        $user = User::factory()->create();

        // Three tracks pinned to a post in
        // the community, with different
        // like counts. The most-liked
        // track should appear first.
        $trackLow = Track::factory()->for(PersonaTest::personaOf($user))->create(['likes_count' => 5]);
        $trackHigh = Track::factory()->for(PersonaTest::personaOf($user))->create(['likes_count' => 100]);
        $trackMid = Track::factory()->for(PersonaTest::personaOf($user))->create(['likes_count' => 20]);

        CommunityPost::factory()
            ->for($community)
            ->for(PersonaTest::personaOf($user))
            ->create(['pinned_track_id' => $trackLow->id]);
        CommunityPost::factory()
            ->for($community)
            ->for(PersonaTest::personaOf($user))
            ->create(['pinned_track_id' => $trackHigh->id]);
        CommunityPost::factory()
            ->for($community)
            ->for(PersonaTest::personaOf($user))
            ->create(['pinned_track_id' => $trackMid->id]);

        $html = (string) Livewire::test(CommunityShow::class, ['community' => $community])
            ->set('view', 'tracks')
            ->html();

        $this->assertStringContainsString('data-test="community-top-tracks"', $html);

        // The high-likes track title should
        // appear BEFORE the mid and low
        // tracks in the rendered HTML.
        $posHigh = strpos($html, $trackHigh->title);
        $posMid = strpos($html, $trackMid->title);
        $posLow = strpos($html, $trackLow->title);

        $this->assertNotFalse($posHigh, 'Top-liked track must be rendered.');
        $this->assertNotFalse($posMid, 'Mid-liked track must be rendered.');
        $this->assertNotFalse($posLow, 'Low-liked track must be rendered.');
        $this->assertLessThan($posMid, $posHigh, 'Top-liked track must appear before mid-liked track.');
        $this->assertLessThan($posLow, $posMid, 'Mid-liked track must appear before low-liked track.');
    }

    public function test_top_tracks_view_omits_private_tracks(): void
    {
        // A private track pinned to a post
        // is NOT listed on the public
        // Top Tracks surface -- that would
        // leak the existence of the private
        // URL to non-owners.
        $community = Community::factory()->create();
        $user = User::factory()->create();

        $publicTrack = Track::factory()->for(PersonaTest::personaOf($user))->create([
            'is_public' => true,
            'likes_count' => 50,
        ]);
        $privateTrack = Track::factory()->for(PersonaTest::personaOf($user))->create([
            'is_public' => false,
            'likes_count' => 200, // more likes, but private
        ]);

        CommunityPost::factory()
            ->for($community)
            ->for(PersonaTest::personaOf($user))
            ->create(['pinned_track_id' => $publicTrack->id]);
        CommunityPost::factory()
            ->for($community)
            ->for(PersonaTest::personaOf($user))
            ->create(['pinned_track_id' => $privateTrack->id]);

        $html = (string) Livewire::test(CommunityShow::class, ['community' => $community])
            ->set('view', 'tracks')
            ->html();

        $this->assertStringContainsString($publicTrack->title, $html);
        $this->assertStringNotContainsString(
            $privateTrack->title,
            $html,
            'A private track must not be rendered on the public Top Tracks surface.',
        );
    }

    public function test_top_tracks_view_omits_removed_posts_pinned_tracks(): void
    {
        // A track pinned to a post that a
        // mod later removed (soft delete)
        // should not appear in the list --
        // the post is invisible
        // (`scopeVisible()`) and its pinned
        // track should not be discoverable
        // through it.
        $community = Community::factory()->create();
        $user = User::factory()->create();

        $trackVisible = Track::factory()->for(PersonaTest::personaOf($user))->create(['likes_count' => 10]);
        $trackRemoved = Track::factory()->for(PersonaTest::personaOf($user))->create(['likes_count' => 20]);

        CommunityPost::factory()
            ->for($community)
            ->for(PersonaTest::personaOf($user))
            ->create(['pinned_track_id' => $trackVisible->id]);
        CommunityPost::factory()
            ->for($community)
            ->for(PersonaTest::personaOf($user))
            ->removed()
            ->create(['pinned_track_id' => $trackRemoved->id]);

        $html = (string) Livewire::test(CommunityShow::class, ['community' => $community])
            ->set('view', 'tracks')
            ->html();

        $this->assertStringContainsString($trackVisible->title, $html);
        $this->assertStringNotContainsString(
            $trackRemoved->title,
            $html,
            'A track pinned to a removed post must not be rendered on Top Tracks.',
        );
    }

    public function test_top_tracks_view_excludes_tracks_from_other_communities(): void
    {
        // A track pinned to a post in a
        // DIFFERENT community should not
        // appear here. The community
        // scoping is the whole point of
        // the tab.
        $thisCommunity = Community::factory()->create();
        $otherCommunity = Community::factory()->create();
        $user = User::factory()->create();

        $trackHere = Track::factory()->for(PersonaTest::personaOf($user))->create(['likes_count' => 10]);
        $trackThere = Track::factory()->for(PersonaTest::personaOf($user))->create(['likes_count' => 50]);

        CommunityPost::factory()
            ->for($thisCommunity)
            ->for(PersonaTest::personaOf($user))
            ->create(['pinned_track_id' => $trackHere->id]);
        CommunityPost::factory()
            ->for($otherCommunity)
            ->for(PersonaTest::personaOf($user))
            ->create(['pinned_track_id' => $trackThere->id]);

        $html = (string) Livewire::test(CommunityShow::class, ['community' => $thisCommunity])
            ->set('view', 'tracks')
            ->html();

        $this->assertStringContainsString($trackHere->title, $html);
        $this->assertStringNotContainsString(
            $trackThere->title,
            $html,
            'A track pinned in a different community must not appear in this community Top Tracks.',
        );
    }

    public function test_top_tracks_view_renders_an_empty_state_when_no_tracks_pinned(): void
    {
        // A community with no posts at all
        // (and therefore no pinned tracks)
        // should render the empty-state
        // message instead of a phantom
        // "1 track" row.
        $community = Community::factory()->create();

        $html = (string) Livewire::test(CommunityShow::class, ['community' => $community])
            ->set('view', 'tracks')
            ->html();

        $this->assertStringContainsString('data-test="community-top-tracks-empty"', $html);
        $this->assertStringContainsString('No tracks have been shared', $html);
    }

    public function test_top_tracks_view_is_capped_at_twenty(): void
    {
        // 25 pinned tracks, only the top
        // 20 (by likes_count) are listed.
        $community = Community::factory()->create();
        $user = User::factory()->create();

        $tracks = collect(range(1, 25))->map(function (int $i): Track {
            // Each track has a unique
            // descending likes_count so
            // the sort is deterministic.
            $trackUser = User::factory()->create();

            return Track::factory()->create([
                'persona_id' => PersonaTest::personaOf($trackUser)->id,
                'likes_count' => 1000 - $i,
            ]);
        });

        foreach ($tracks as $track) {
            CommunityPost::factory()
                ->for($community)
                ->for(PersonaTest::personaOf($user))
                ->create(['pinned_track_id' => $track->id]);
        }

        $html = (string) Livewire::test(CommunityShow::class, ['community' => $community])
            ->set('view', 'tracks')
            ->html();

        // The top 20 tracks (likes_count
        // 1000..981) MUST be in the
        // rendered HTML. The bottom 5
        // (likes_count 980..976) must NOT
        // be rendered.
        $renderedCount = 0;
        foreach ($tracks as $track) {
            if (str_contains($html, $track->title)) {
                $renderedCount++;
            }
        }

        $this->assertSame(
            20,
            $renderedCount,
            'The Top Tracks surface must cap at 20 tracks even when more are available.',
        );
    }

    public function test_top_tracks_view_renders_the_soundcloud_track_card(): void
    {
        // The Top Tracks list uses the
        // SoundCloud-style track card
        // (the same one the stream and
        // profile pages use), so the
        // layout matches the rest of the
        // site's listing pages.
        $community = Community::factory()->create();
        $user = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create();
        CommunityPost::factory()
            ->for($community)
            ->for(PersonaTest::personaOf($user))
            ->create(['pinned_track_id' => $track->id]);

        $html = (string) Livewire::test(CommunityShow::class, ['community' => $community])
            ->set('view', 'tracks')
            ->html();

        // The SoundCloud card has the
        // `data-test="track-card-soundcloud"`
        // marker
        // (see resources/views/components/track-card-soundcloud.blade.php).
        $this->assertStringContainsString('data-test="track-card-soundcloud"', $html);
    }

    public function test_post_sort_tab_highlight_is_independent_of_top_tracks_tab(): void
    {
        // The post-sort tabs and the
        // Top Tracks tab are independent
        // active states. The post-sort
        // tabs are only highlighted when
        // view=posts (regardless of sort),
        // and the Top Tracks tab is only
        // highlighted when view=tracks.
        $community = Community::factory()->create();

        // Case 1: view=posts&sort=top
        // Use Livewire::test() so the
        // `#[Url]` bindings are populated
        // from the request just like a
        // user-driven navigation. (A bare
        // HTTP `get()` does not always
        // propagate the query string into
        // the Livewire component on first
        // mount -- the component is a
        // child of the page-level response,
        // and its initial state is set by
        // the Livewire runtime, not the
        // request itself.)
        $html = (string) Livewire::test(CommunityShow::class, ['community' => $community])
            ->set(['view' => 'posts', 'sort' => 'top'])
            ->html();

        $this->assertTabHasActiveClass($html, 'data-sort="top"', 'The "Top" sort tab must be highlighted when view=posts&sort=top.');
        $this->assertTabDoesNotHaveActiveClass($html, 'data-view="tracks"', 'The "Top Tracks" tab must NOT be highlighted when view=posts.');

        // Case 2: view=tracks
        $html = (string) Livewire::test(CommunityShow::class, ['community' => $community])
            ->set('view', 'tracks')
            ->html();

        $this->assertTabHasActiveClass($html, 'data-view="tracks"', 'The "Top Tracks" tab must be highlighted when view=tracks.');
        $this->assertTabDoesNotHaveActiveClass($html, 'data-sort="top"', 'The "Top" sort tab must NOT be highlighted when view=tracks.');
    }

    public function test_top_tracks_view_is_default_off(): void
    {
        // The default view is "posts"
        // (the historical behavior). The
        // post feed must render, NOT the
        // tracks list, when the URL has
        // no `?view=` parameter.
        $community = Community::factory()->create();
        $user = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create();
        CommunityPost::factory()
            ->for($community)
            ->for(PersonaTest::personaOf($user))
            ->create(['pinned_track_id' => $track->id]);

        $html = (string) Livewire::test(CommunityShow::class, ['community' => $community])
            ->html();

        // The post-list wrapper should
        // be present, the top-tracks
        // wrapper should NOT.
        $this->assertStringContainsString('data-test="community-post-list"', $html);
        $this->assertStringNotContainsString('data-test="community-top-tracks"', $html);
    }
}
