<?php

declare(strict_types=1);

namespace Tests\Feature\Music;

use App\Livewire\Tracks\Show as TracksShow;
use App\Models\Comment;
use App\Models\Like;
use App\Models\Repost;
use App\Models\Track;
use App\Models\User;
use App\Support\NumberFormatter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Tests for the track-page sidebar.
 *
 * The sidebar sits to the right of the
 * comments list on `lg:` viewports and
 * below them on smaller screens. It shows:
 *
 *   1. Track stats -- plays, likes,
 *      reposts, comments, each as a
 *      compact count.
 *
 *   2. An "In numbers" mini-strip with the
 *      artist's followers / following /
 *      tracks counts.
 *
 * No artist header card is rendered
 * (per spec).
 */
class TrackSidebarTest extends TestCase
{
    use RefreshDatabase;

    private function makeTrack(User $user, array $overrides = []): Track
    {
        return Track::factory()->for($user)->create($overrides);
    }

    public function test_sidebar_renders_alongside_the_comments_list(): void
    {
        $owner = User::factory()->create(['username' => 'sami']);
        $track = $this->makeTrack($owner, ['is_public' => true]);

        Livewire::actingAs($owner)
            ->test(TracksShow::class, ['user' => $owner, 'track' => $track])
            ->assertSeeHtml('data-test="track-sidebar"')
            ->assertSeeHtml('data-test="track-sidebar-stats"')
            ->assertSeeHtml('data-test="track-sidebar-artist-stats"');
    }

    public function test_track_stats_uses_a_2x2_grid(): void
    {
        // The track stats card renders
        // its four stats in a CSS grid
        // (not a flex stack). The grid
        // must have exactly two columns
        // (`grid-cols-2`) and the four
        // stat cells must all be present.
        $owner = User::factory()->create(['username' => 'sami']);
        $track = $this->makeTrack($owner, ['is_public' => true]);

        Livewire::actingAs($owner)
            ->test(TracksShow::class, ['user' => $owner, 'track' => $track])
            ->assertSeeHtml('data-test="track-sidebar-stats-grid"')
            ->assertSeeHtml('class="grid grid-cols-2 gap-3 text-sm"', false);
    }

    public function test_artist_stats_uses_a_3_column_grid(): void
    {
        // The "In numbers" mini-strip is
        // a 3-column grid (followers,
        // following, tracks).
        $owner = User::factory()->create(['username' => 'sami']);
        $track = $this->makeTrack($owner, ['is_public' => true]);

        Livewire::actingAs($owner)
            ->test(TracksShow::class, ['user' => $owner, 'track' => $track])
            ->assertSeeHtml('class="grid grid-cols-3 gap-2 text-center"', false);
    }

    public function test_sidebar_is_a_page_level_sidebar_to_the_right_of_the_main_section(): void
    {
        // The user said: "the sidebar
        // needs to be a page sidebar
        // to the right of the current
        // main section". This pins
        // the page-level 2-col grid
        // layout so the sidebar sits
        // alongside the WHOLE article
        // (hero + composer + comments)
        // -- not just next to the
        // comments list.
        $owner = User::factory()->create(['username' => 'sami']);
        $track = $this->makeTrack($owner, ['is_public' => true]);

        Livewire::actingAs($owner)
            ->test(TracksShow::class, ['user' => $owner, 'track' => $track])
            ->assertSeeHtml('data-test="track-page-grid"')
            ->assertSeeHtml('class="grid grid-cols-1 gap-6 lg:grid-cols-12 lg:gap-8"', false)
            ->assertSeeHtml('data-test="track-page-main"')
            ->assertSeeHtml('class="min-w-0 lg:col-span-8"', false)
            ->assertSeeHtml('data-test="track-page-sidebar-cell"')
            ->assertSeeHtml('class="lg:col-span-4"', false);
    }

    public function test_sidebar_applies_cover_color_tint_when_track_has_cover_colors(): void
    {
        // The track's `cover_colors` JSON
        // column holds a 4-color palette
        // extracted at upload time. The
        // sidebar applies the same palette
        // as a subtle gradient + border
        // tint so the whole page reads as
        // one image.
        $owner = User::factory()->create(['username' => 'sami']);
        $track = $this->makeTrack($owner, [
            'is_public' => true,
            'cover_colors' => [
                'color_one_light' => '#ffd6a5',
                'color_one_dark' => '#7b3f00',
                'color_two_light' => '#ffadad',
                'color_two_dark' => '#9b2226',
            ],
        ]);

        Livewire::actingAs($owner)
            ->test(TracksShow::class, ['user' => $owner, 'track' => $track])
            // The `coverColors` Alpine
            // state is populated with the
            // 4-color palette.
            ->assertSeeHtml('data-has-cover-tint', false)
            // The aside's `:style` binding
            // references both pairs of
            // colors so dark/light mode
            // can switch at runtime.
            ->assertSeeHtml('coverColors.color_one_light', false)
            ->assertSeeHtml('coverColors.color_one_dark', false)
            ->assertSeeHtml('coverColors.color_two_light', false)
            ->assertSeeHtml('coverColors.color_two_dark', false);
    }

    public function test_sidebar_cover_color_tint_uses_visible_opacities_not_subtle_ones(): void
    {
        // The user said:
        //
        //   "in dark mode, on the
        //    track page, the gradient
        //    is blended with black,
        //    it's a dark gradient.
        //    make it light. on the
        //    white page it is the
        //    opposite."
        //
        // The earlier alpha bytes
        // were 0x1f (12%) for the
        // top stop, 0x14 (8%) for
        // the mid stop, and 0x33
        // (20%) for the border. On a
        // dark page the *light-
        // variant tint at 12% reads
        // as 'blended with black'
        // (almost no contrast), and
        // on a light page the
        // *dark-variant tint at 8%
        // reads as 'blended with
        // white'. After bumping to
        // 0x4d (30%) / 0x33 (20%) /
        // 0x59 (35%) the gradient
        // was still reading as
        // "blended with black" in
        // dark mode / "blended with
        // white" in light mode --
        // because at 30% on a near-
        // black bg, even a near-
        // white source color blends
        // to a medium gray, not a
        // clearly light gradient.
        // Bumping to 0xa6 (65%) /
        // 0x73 (45%) / 0xbf (75%)
        // fixed the top and middle,
        // but the bottom stop was
        // still `transparent 100%`,
        // which let the page
        // background show through at
        // the bottom of the card --
        // the user described this as
        // "the color on the bottom
        // is black" (dark mode) /
        // "blended with white"
        // (light mode).
        //
        // The current pinned values
        // are therefore:
        //   - top stop   : 0xcc (80%)
        //   - mid stop   : 0xb3 (70%)
        //   - bottom stop: 0xa6 (65%)
        //     -- a SOLID *light-variant
        //     tint (in dark mode) or
        //     *dark-variant tint (in
        //     light mode), NOT
        //     transparent.
        //   - border tint: 0xd9 (85%)
        // so the gradient + border
        // are unambiguously LIGHT-
        // tinted in dark mode and
        // DARK-tinted in light mode
        // all the way through. The
        // user said: "the dark mode
        // gradient should not be
        // blended with black or
        // darkened it should be a
        // light white tinted
        // gradient. the light mode
        // should not be blended with
        // white or lightened it
        // should be a dark black
        // tinted gradient." and
        // then "the gradient color
        // on top is a light color
        // and the color on the
        // bottom is black."
        $owner = User::factory()->create(['username' => 'sami']);
        $track = $this->makeTrack($owner, [
            'is_public' => true,
            'cover_colors' => [
                'color_one_light' => '#ffd6a5',
                'color_one_dark' => '#7b3f00',
                'color_two_light' => '#ffadad',
                'color_two_dark' => '#9b2226',
            ],
        ]);

        $html = Livewire::actingAs($owner)
            ->test(TracksShow::class, ['user' => $owner, 'track' => $track])
            ->html();

        // Sidebar must use the new
        // visible opacities. We
        // assert each byte literally
        // so a future refactor that
        // reverts to the invisible
        // version fails CI.
        $this->assertStringContainsString('}cc 0%', $html, 'Sidebar gradient top stop must use 80% alpha (0xcc) so the *light-variant tint is unambiguously LIGHT-tinted on a dark page');
        $this->assertStringContainsString('}b3 50%', $html, 'Sidebar gradient mid stop must use 70% alpha (0xb3) so the *light-variant tint is unambiguously LIGHT-tinted on a dark page');
        $this->assertStringContainsString('}a6 100%', $html, 'Sidebar gradient bottom stop must be a SOLID *light-variant tint at 65% alpha (0xa6) -- NOT transparent. The user said "the color on the bottom is black" when this stop was transparent 100%, because the dark page background showed through.');
        $this->assertStringContainsString("'d9'", $html, 'Sidebar border must use 85% alpha (0xd9) so the card edge has a clearly visible hue');

        // And the OLD invisible / subtle
        // values must NOT be in the
        // rendered HTML.
        $this->assertStringNotContainsString('}1f 0%', $html, 'Sidebar gradient must NOT use the old 0x1f / 12% top stop alpha -- it was too transparent to see on a dark page');
        $this->assertStringNotContainsString('}14 50%', $html, 'Sidebar gradient must NOT use the old 0x14 / 8% mid stop alpha -- it was too transparent to see on a light page');
        $this->assertStringNotContainsString('}4d 0%', $html, 'Sidebar gradient must NOT use the old 0x4d / 30% top stop alpha -- 30% was still too transparent to read as light-tinted on a dark page');
        $this->assertStringNotContainsString('}33 50%', $html, 'Sidebar gradient must NOT use the old 0x33 / 20% mid stop alpha -- 20% was still too transparent to read as light-tinted on a dark page');
        $this->assertStringNotContainsString("'59'", $html, 'Sidebar border must NOT use the old 0x59 / 35% alpha -- 35% was still too transparent for a clearly visible card edge');
        $this->assertStringNotContainsString("'bf'", $html, 'Sidebar border must NOT use the old 0xbf / 75% alpha -- 75% was visible but the user wanted a clearly visible card edge so we bumped to 85% / 0xd9');
        $this->assertStringNotContainsString('transparent 100%', $html, 'Sidebar gradient bottom stop must NOT be transparent -- the user said "the color on the bottom is black" when it was, because the dark page background showed through. The bottom must be a solid *light-variant tint (in dark mode) or *dark-variant tint (in light mode) at >= 65% alpha.');
    }

    public function test_sidebar_renders_without_cover_color_tint_when_track_has_no_cover_colors(): void
    {
        // No cover image -> no
        // `cover_colors` -> no tint.
        // The aside's `:style` falls
        // through to the empty string
        // and `data-has-cover-tint` is
        // `false` so the gradient
        // doesn't apply.
        $owner = User::factory()->create(['username' => 'sami']);
        $track = $this->makeTrack($owner, [
            'is_public' => true,
            'cover_colors' => null,
        ]);

        Livewire::actingAs($owner)
            ->test(TracksShow::class, ['user' => $owner, 'track' => $track])
            ->assertSeeHtml('data-has-cover-tint', false);

        $html = Livewire::actingAs($owner)
            ->test(TracksShow::class, ['user' => $owner, 'track' => $track])
            ->html();

        $this->assertStringContainsString('coverColors: null', $html);
    }

    public function test_sidebar_does_not_render_an_artist_header_card(): void
    {
        // The user said: "do not add
        // this: Artist header card".
        // Pin the absence so a future
        // refactor can't quietly
        // re-introduce one.
        $owner = User::factory()->create(['username' => 'sami']);
        $track = $this->makeTrack($owner, ['is_public' => true]);

        Livewire::actingAs($owner)
            ->test(TracksShow::class, ['user' => $owner, 'track' => $track])
            ->assertDontSeeHtml('data-test="track-sidebar-artist-header"')
            ->assertDontSeeHtml('data-test="track-sidebar-follow-button"')
            ->assertDontSeeHtml('data-test="track-sidebar-artist-avatar"');
    }

    public function test_sidebar_renders_track_play_count(): void
    {
        $owner = User::factory()->create(['username' => 'sami']);
        $track = $this->makeTrack($owner, ['is_public' => true, 'plays_count' => 19_850]);

        Livewire::actingAs($owner)
            ->test(TracksShow::class, ['user' => $owner, 'track' => $track])
            ->assertSeeHtml('data-test="track-sidebar-plays"')
            ->assertSeeInOrder([
                'Plays',
                '19.9K',
            ], false);
    }

    public function test_sidebar_renders_likes_count_and_links_to_likes_library(): void
    {
        $owner = User::factory()->create(['username' => 'sami']);
        $track = $this->makeTrack($owner, ['is_public' => true, 'likes_count' => 18]);

        Livewire::actingAs($owner)
            ->test(TracksShow::class, ['user' => $owner, 'track' => $track])
            ->assertSeeHtml('data-test="track-sidebar-likes"')
            ->assertSeeInOrder([
                'Likes',
                '18',
            ], false)
            ->assertSeeHtml('href="'.route('library.likes').'#track-'.$track->id.'"', false);
    }

    public function test_sidebar_renders_reposts_count(): void
    {
        $owner = User::factory()->create(['username' => 'sami']);
        $track = $this->makeTrack($owner, ['is_public' => true, 'reposts_count' => 9]);

        Livewire::actingAs($owner)
            ->test(TracksShow::class, ['user' => $owner, 'track' => $track])
            ->assertSeeHtml('data-test="track-sidebar-reposts"')
            ->assertSeeInOrder([
                'Reposts',
                '9',
            ], false);
    }

    public function test_sidebar_renders_comments_count(): void
    {
        $owner = User::factory()->create(['username' => 'sami']);
        $track = $this->makeTrack($owner, ['is_public' => true, 'comments_count' => 15]);

        Livewire::actingAs($owner)
            ->test(TracksShow::class, ['user' => $owner, 'track' => $track])
            ->assertSeeHtml('data-test="track-sidebar-comments"')
            ->assertSeeInOrder([
                'Comments',
                '15',
            ], false);
    }

    public function test_sidebar_renders_artist_followers_following_and_tracks_counts(): void
    {
        $owner = User::factory()->create([
            'username' => 'sami',
            'followers_count' => 1_440,
            'following_count' => 658,
            'tracks_count' => 35,
        ]);
        $track = $this->makeTrack($owner, ['is_public' => true]);
        // The Track model boots
        // a `created` event that
        // bumps the owner's
        // `tracks_count` counter
        // cache from 35 to 36. We
        // don't pin a specific
        // value for "Tracks" in
        // this test -- just assert
        // the label is rendered.
        // The format-rendering
        // and live-counter paths
        // are covered by the
        // `test_number_formatter_short_rounds_compact_counts`
        // and
        // `test_sidebar_shows_real_counts_not_just_zero_when_interactions_exist`
        // tests respectively.

        Livewire::actingAs($owner)
            ->test(TracksShow::class, ['user' => $owner, 'track' => $track])
            ->assertSeeHtml('data-test="track-sidebar-followers"')
            ->assertSeeHtml('data-test="track-sidebar-following"')
            ->assertSeeHtml('data-test="track-sidebar-tracks-count"')
            ->assertSeeInOrder(['Followers', '1.4K'], false)
            ->assertSeeInOrder(['Following', '658'], false)
            ->assertSeeInOrder(['Tracks', '36'], false);
    }

    public function test_sidebar_renders_for_a_track_with_no_likes_or_reposts(): void
    {
        // The sidebar must still
        // render (not error) on a
        // brand new track with no
        // likes, reposts, plays, or
        // comments.
        $owner = User::factory()->create(['username' => 'sami']);
        $track = $this->makeTrack($owner, [
            'is_public' => true,
            'plays_count' => 0,
            'likes_count' => 0,
            'reposts_count' => 0,
            'comments_count' => 0,
        ]);

        Livewire::actingAs($owner)
            ->test(TracksShow::class, ['user' => $owner, 'track' => $track])
            ->assertSeeHtml('data-test="track-sidebar"')
            ->assertSeeInOrder(['Plays', '0'], false)
            ->assertSeeInOrder(['Likes', '0'], false)
            ->assertSeeInOrder(['Reposts', '0'], false)
            ->assertSeeInOrder(['Comments', '0'], false);
    }

    public function test_sidebar_shows_real_counts_not_just_zero_when_interactions_exist(): void
    {
        // The counter caches are
        // maintained by model
        // events. Create real
        // interactions and assert
        // the sidebar shows them.
        $owner = User::factory()->create(['username' => 'sami']);
        $other = User::factory()->create(['username' => 'other']);
        $track = $this->makeTrack($owner, ['is_public' => true]);

        // 2 likes
        Like::factory()->create(['user_id' => $other->id, 'track_id' => $track->id]);
        Like::factory()->create(['user_id' => $owner->id, 'track_id' => $track->id]);

        // 1 repost
        Repost::factory()->create(['user_id' => $other->id, 'track_id' => $track->id]);

        // 3 comments
        Comment::factory()->count(3)->create(['track_id' => $track->id, 'user_id' => $other->id]);

        // The model's `saving` hook
        // bumps the counter caches
        // -- but factories use
        // `create()` so the
        // created-event listeners
        // have already fired. Reload
        // to see the live counts.
        $track->refresh();

        Livewire::actingAs($owner)
            ->test(TracksShow::class, ['user' => $owner, 'track' => $track])
            ->assertSeeInOrder(['Likes', '2'], false)
            ->assertSeeInOrder(['Reposts', '1'], false)
            ->assertSeeInOrder(['Comments', '3'], false);
    }

    public function test_sidebar_visible_to_guests_viewing_a_public_track(): void
    {
        $owner = User::factory()->create(['username' => 'sami']);
        $track = $this->makeTrack($owner, ['is_public' => true]);

        Livewire::test(TracksShow::class, ['user' => $owner, 'track' => $track])
            ->assertSeeHtml('data-test="track-sidebar"');
    }

    public function test_number_formatter_short_rounds_compact_counts(): void
    {
        // Pin the formatting rules so
        // the sidebar's "19.9K" /
        // "1.4K" / "12.3M" output
        // can't drift in a future
        // refactor.
        $this->assertSame('0', NumberFormatter::short(0));
        $this->assertSame('42', NumberFormatter::short(42));
        $this->assertSame('999', NumberFormatter::short(999));
        $this->assertSame('1K', NumberFormatter::short(1_000));
        $this->assertSame('1.5K', NumberFormatter::short(1_500));
        $this->assertSame('19.9K', NumberFormatter::short(19_850));
        $this->assertSame('222K', NumberFormatter::short(221_991));
        $this->assertSame('1.2M', NumberFormatter::short(1_234_567));
        $this->assertSame('71.4K', NumberFormatter::short(71_360));
        $this->assertSame('1M', NumberFormatter::short(1_000_000));
        $this->assertSame('12.3M', NumberFormatter::short(12_345_678));
        $this->assertSame('1B', NumberFormatter::short(1_000_000_000));
    }
}
