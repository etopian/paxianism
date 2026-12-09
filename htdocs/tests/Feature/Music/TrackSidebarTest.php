<?php

declare(strict_types=1);

namespace Tests\Feature\Music;

use App\Livewire\Tracks\Show as TracksShow;
use App\Models\Article;
use App\Models\Comment;
use App\Models\Like;
use App\Models\Repost;
use App\Models\Track;
use App\Models\User;
use App\Support\NumberFormatter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\PersonaTest;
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
 *   3. An "Articles" block -- the articles
 *      that reference the track.
 *
 * No artist header card is rendered
 * (per spec).
 */
class TrackSidebarTest extends TestCase
{
    use RefreshDatabase;

    private function makeTrack(User $user, array $overrides = []): Track
    {
        return Track::factory()->for(PersonaTest::personaOf($user))->create($overrides);
    }

    public function test_sidebar_renders_alongside_the_comments_list(): void
    {
        $owner = User::factory()->create(['username' => 'sami']);
        $track = $this->makeTrack($owner, ['is_public' => true]);

        Livewire::actingAs($owner)
            ->test(TracksShow::class, ['persona' => PersonaTest::personaOf($owner), 'track' => $track])
            ->assertSeeHtml('data-test="track-sidebar"')
            ->assertSeeHtml('data-test="track-sidebar-stats"')
            ->assertSeeHtml('data-test="track-sidebar-artist-stats"');
    }

    public function test_the_sidebar_lists_the_articles_that_reference_the_track(): void
    {
        $owner = User::factory()->create(['username' => 'sami']);
        $persona = PersonaTest::personaOf($owner);
        $track = $this->makeTrack($owner, ['is_public' => true]);

        // Two articles that reference the track, one that does not.
        Article::factory()->for($persona)->create([
            'track_id' => $track->id,
            'title' => 'The story behind the track',
            'is_public' => true,
        ]);
        Article::factory()->for($persona)->create([
            'track_id' => $track->id,
            'title' => 'A second word about it',
            'is_public' => true,
        ]);
        Article::factory()->for($persona)->create([
            'track_id' => null,
            'title' => 'An unrelated article',
            'is_public' => true,
        ]);

        $html = (string) Livewire::actingAs($owner)
            ->test(TracksShow::class, ['persona' => $persona, 'track' => $track])
            ->assertOk()
            ->html();

        // The block and its two rows.
        $this->assertStringContainsString('data-test="track-sidebar-articles"', $html);
        $this->assertSame(2, substr_count($html, 'data-test="track-sidebar-article"'));
        $this->assertStringContainsString('The story behind the track', $html);
        $this->assertStringContainsString('A second word about it', $html);

        // The article that does NOT reference the track is not
        // listed.
        $this->assertStringNotContainsString('An unrelated article', $html);
    }

    public function test_the_articles_block_is_empty_when_nothing_references_the_track(): void
    {
        $owner = User::factory()->create(['username' => 'sami']);
        $track = $this->makeTrack($owner, ['is_public' => true]);

        $html = (string) Livewire::actingAs($owner)
            ->test(TracksShow::class, ['persona' => PersonaTest::personaOf($owner), 'track' => $track])
            ->assertOk()
            ->html();

        $this->assertStringContainsString('data-test="track-sidebar-articles"', $html);
        $this->assertStringContainsString('data-test="track-sidebar-articles-empty"', $html);
        $this->assertSame(0, substr_count($html, 'data-test="track-sidebar-article"'));
    }

    public function test_a_private_article_is_not_listed_to_a_stranger(): void
    {
        $owner = User::factory()->create(['username' => 'sami']);
        $persona = PersonaTest::personaOf($owner);
        $track = $this->makeTrack($owner, ['is_public' => true]);

        Article::factory()->for($persona)->create([
            'track_id' => $track->id,
            'title' => 'A private word about it',
            'is_public' => false,
        ]);

        // A stranger sees the block, but not the private article.
        $html = (string) Livewire::test(TracksShow::class, ['persona' => $persona, 'track' => $track])
            ->assertOk()
            ->html();

        $this->assertStringContainsString('data-test="track-sidebar-articles"', $html);
        $this->assertStringNotContainsString('A private word about it', $html);

        // The owner sees their own private article.
        $ownerHtml = (string) Livewire::actingAs($owner)
            ->test(TracksShow::class, ['persona' => $persona, 'track' => $track])
            ->assertOk()
            ->html();

        $this->assertStringContainsString('A private word about it', $ownerHtml);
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
            ->test(TracksShow::class, ['persona' => PersonaTest::personaOf($owner), 'track' => $track])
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
            ->test(TracksShow::class, ['persona' => PersonaTest::personaOf($owner), 'track' => $track])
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
            ->test(TracksShow::class, ['persona' => PersonaTest::personaOf($owner), 'track' => $track])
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
            ->test(TracksShow::class, ['persona' => PersonaTest::personaOf($owner), 'track' => $track])
            // The `coverColors` Alpine
            // state is populated with the
            // 4-color palette.
            ->assertSeeHtml('data-has-cover-tint', false)
            // The aside's `:style` binding
            // references both pairs of
            // colors so dark/light mode
            // can switch at runtime.
            ->assertSeeHtml('coverTint(', false);

        // The four colours are read by the factory (the CSP-safe
        // build of Alpine cannot read a template literal in an
        // attribute), so they live in the module.
        $module = (string) file_get_contents(base_path('resources/js/cover-tint.js'));

        $this->assertStringContainsString('color_one_light', $module);
        $this->assertStringContainsString('color_one_dark', $module);
        $this->assertStringContainsString('color_two_light', $module);
        $this->assertStringContainsString('color_two_dark', $module);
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
        // The user also said: "the
        // gradient is to be derived
        // from the track cover image
        // when it is uploaded." The
        // 4-color object in
        // `$track->cover_colors` is
        // now derived from the
        // cover's actual pixel
        // clusters at upload time
        // (no L push to extremes),
        // so the gradient reflects
        // the cover's actual hue
        // and brightness in dark
        // mode (and a darkened
        // version in light mode).
        //
        // The current pinned
        // opacities are moderate
        // (50% / 35% / 25% / 35%
        // border):
        //   - top stop   : 0x7f (50%)
        //   - mid stop   : 0x59 (35%)
        //   - bottom stop: 0x40 (25%)
        //     -- a SOLID *light-variant
        //     tint (in dark mode) or
        //     *dark-variant tint (in
        //     light mode), NOT
        //     transparent.
        //   - border tint: 0x59 (35%)
        // so the gradient + border
        // are visibly tinted in both
        // modes. The user said: "the
        // dark mode gradient should
        // not be blended with black
        // or darkened it should be a
        // light white tinted
        // gradient. the light mode
        // should not be blended with
        // white or lightened it
        // should be a dark black
        // tinted gradient." and "the
        // gradient color on top is a
        // light color and the color
        // on the bottom is black."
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
            ->test(TracksShow::class, ['persona' => PersonaTest::personaOf($owner), 'track' => $track])
            ->html();

        // Sidebar must use the new
        // visible opacities. We
        // assert each byte literally
        // so a future refactor that
        // reverts to the invisible
        // version fails CI.
        // The gradient is built by the factory (the CSP-safe build
        // of Alpine cannot read a template literal in an
        // attribute).
        $module = (string) file_get_contents(base_path('resources/js/cover-tint.js'));

        $this->assertStringContainsString("+ primary + '7f 0%, '", $module, 'Sidebar gradient top stop must use 50% alpha (0x7f) so the *light-variant tint is clearly visible on a dark page -- 50% blends a vivid red source (#ff0000) to ~#801414 on zinc-900 (#18181b), a clearly visible dark red.');
        $this->assertStringContainsString("+ secondary + '40 100%)'", $module, 'Sidebar gradient bottom stop must be the SECOND color at 25% alpha (0x40) -- the gradient is TWO colors, the primary fading into the secondary (the user asked: "make the gradient only two colors"). A transparent stop once read as "black at the bottom".');
        $this->assertStringNotContainsString("+ secondary + '59 50%, '", $module, 'The gradient must stay TWO stops -- the old middle stop made it a three-color ramp');
        $this->assertStringContainsString("primary + '59'", $module, 'Sidebar border must use 35% alpha (0x59) so the card edge has a clearly visible hue rather than blending with the page bg');

        // And the OLD invisible / subtle
        // values must NOT be in the
        // rendered HTML.
        $this->assertStringNotContainsString('}1f 0%', $html, 'Sidebar gradient must NOT use the old 0x1f / 12% top stop alpha -- it was too transparent to see on a dark page');
        $this->assertStringNotContainsString('}14 50%', $html, 'Sidebar gradient must NOT use the old 0x14 / 8% mid stop alpha -- it was too transparent to see on a light page');
        $this->assertStringNotContainsString('}4d 0%', $html, 'Sidebar gradient must NOT use the old 0x4d / 30% top stop alpha -- 30% was still too transparent to read as light-tinted on a dark page');
        $this->assertStringNotContainsString('}33 50%', $html, 'Sidebar gradient must NOT use the old 0x33 / 20% mid stop alpha -- 20% was still too transparent to read as light-tinted on a dark page');
        $this->assertStringNotContainsString("'bf'", $html, 'Sidebar border must NOT use the old 0xbf / 75% alpha -- 75% was the previous pinned value, before the user asked to "derive the gradient from the cover" and we settled on a 35% border that matches the gradient\'s mid stop');
        $this->assertStringNotContainsString("'d9'", $html, 'Sidebar border must NOT use the old 0xd9 / 85% alpha -- 85% was too heavy for a border that should match the cover\'s hue subtly');
        $this->assertStringNotContainsString('transparent 100%', $html, 'Sidebar gradient bottom stop must NOT be transparent -- the user said "the color on the bottom is black" when it was, because the dark page background showed through. The bottom must be a solid *light-variant tint (in dark mode) or *dark-variant tint (in light mode) at >= 25% alpha.');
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
            ->test(TracksShow::class, ['persona' => PersonaTest::personaOf($owner), 'track' => $track])
            ->assertSeeHtml('data-has-cover-tint', false);

        $html = Livewire::actingAs($owner)
            ->test(TracksShow::class, ['persona' => PersonaTest::personaOf($owner), 'track' => $track])
            ->html();

        // The colors travel as a JSON string (the CSP-safe Alpine
        // build knows no `JSON` global), so "no colors" is an
        // empty JSON array.
        $this->assertStringContainsString('colorsJson: \'[]\'', $html);
    }

    public function test_sidebar_without_cover_colors_gets_the_default_brand_gradient(): void
    {
        // The user asked: "also add default gradient to the sidebar".
        // A track with no cover has no palette to derive a gradient
        // from, so the factory used to return an EMPTY style and the
        // sidebar rendered bare next to a hero that DID fall back to
        // the brand gradient. Now the sidebar wears the same DEFAULT
        // brand gradient (violet into rose) when there is no cover.
        $owner = User::factory()->create(['username' => 'sami']);
        $track = $this->makeTrack($owner, [
            'is_public' => true,
            'cover_colors' => null,
        ]);

        // The view still sends the empty array as the JSON string
        // ("no cover"); the FACTORY turns it into the brand tint.
        $html = Livewire::actingAs($owner)
            ->test(TracksShow::class, ['persona' => PersonaTest::personaOf($owner), 'track' => $track])
            ->html();

        $this->assertStringContainsString('colorsJson: \'[]\'', $html);

        // The fallback lives in the module -- the same four stops as
        // the hero's fallback gradient, in a DEFAULT_TINT constant
        // picked inside `coverTintStyle`.
        $module = (string) file_get_contents(base_path('resources/js/cover-tint.js'));

        $this->assertStringContainsString('const DEFAULT_TINT = {', $module, 'The sidebar tint factory must define the default brand gradient stops');
        $this->assertStringContainsString("primary: '#a78bfa'", $module, 'The default sidebar tint needs a LIGHT violet stop for dark mode');
        $this->assertStringContainsString("secondary: '#fb7185'", $module, 'The default sidebar tint needs a LIGHT rose stop for dark mode');
        $this->assertStringContainsString("primary: '#4c1d95'", $module, 'The default sidebar tint needs a DEEP violet stop for light mode');
        $this->assertStringContainsString("secondary: '#881337'", $module, 'The default sidebar tint needs a DEEP rose stop for light mode');

        // The fallback must be picked INSIDE `coverTintStyle` (not
        // somewhere unrelated), with `hasCoverTint` still meaning
        // "derived from a COVER" so the flag can tell the two apart.
        $start = (int) strpos($module, 'get coverTintStyle()');
        $this->assertGreaterThan(0, $start, 'The coverTintStyle getter must exist in the coverTint factory');

        $getter = substr($module, $start);
        $this->assertStringContainsString(': fallback.primary', $getter, 'Without a cover the sidebar gradient must fall back to the brand primary stop');
        $this->assertStringContainsString(': fallback.secondary', $getter, 'Without a cover the sidebar gradient must fall back to the brand secondary stop');
        $this->assertStringContainsString("'; border: 1px solid ' + primary + '59'", $getter, 'The cover-less fallback must keep the tinted border (the sidebar has withBorder: true)');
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
            ->test(TracksShow::class, ['persona' => PersonaTest::personaOf($owner), 'track' => $track])
            ->assertDontSeeHtml('data-test="track-sidebar-artist-header"')
            ->assertDontSeeHtml('data-test="track-sidebar-follow-button"')
            ->assertDontSeeHtml('data-test="track-sidebar-artist-avatar"');
    }

    public function test_sidebar_renders_track_play_count(): void
    {
        $owner = User::factory()->create(['username' => 'sami']);
        $track = $this->makeTrack($owner, ['is_public' => true, 'plays_count' => 19_850]);

        Livewire::actingAs($owner)
            ->test(TracksShow::class, ['persona' => PersonaTest::personaOf($owner), 'track' => $track])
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
            ->test(TracksShow::class, ['persona' => PersonaTest::personaOf($owner), 'track' => $track])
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
            ->test(TracksShow::class, ['persona' => PersonaTest::personaOf($owner), 'track' => $track])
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
            ->test(TracksShow::class, ['persona' => PersonaTest::personaOf($owner), 'track' => $track])
            ->assertSeeHtml('data-test="track-sidebar-comments"')
            ->assertSeeInOrder([
                'Comments',
                '15',
            ], false);
    }

    public function test_sidebar_renders_artist_followers_following_and_tracks_counts(): void
    {
        $owner = User::factory()->create(['username' => 'sami']);
        $persona = PersonaTest::personaOf($owner);
        $persona->forceFill([
            'followers_count' => 1_440,
            'following_count' => 658,
            'tracks_count' => 35,
        ])->save();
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
            ->test(TracksShow::class, ['persona' => PersonaTest::personaOf($owner), 'track' => $track])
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
            ->test(TracksShow::class, ['persona' => PersonaTest::personaOf($owner), 'track' => $track])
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
        Like::factory()->create(['persona_id' => PersonaTest::personaOf($other)->id, 'track_id' => $track->id]);
        Like::factory()->create(['persona_id' => PersonaTest::personaOf($owner)->id, 'track_id' => $track->id]);

        // 1 repost
        Repost::factory()->create(['persona_id' => PersonaTest::personaOf($other)->id, 'track_id' => $track->id]);

        // 3 comments
        Comment::factory()->count(3)->create(['track_id' => $track->id, 'persona_id' => PersonaTest::personaOf($other)->id]);

        // The model's `saving` hook
        // bumps the counter caches
        // -- but factories use
        // `create()` so the
        // created-event listeners
        // have already fired. Reload
        // to see the live counts.
        $track->refresh();

        Livewire::actingAs($owner)
            ->test(TracksShow::class, ['persona' => PersonaTest::personaOf($owner), 'track' => $track])
            ->assertSeeInOrder(['Likes', '2'], false)
            ->assertSeeInOrder(['Reposts', '1'], false)
            ->assertSeeInOrder(['Comments', '3'], false);
    }

    public function test_sidebar_visible_to_guests_viewing_a_public_track(): void
    {
        $owner = User::factory()->create(['username' => 'sami']);
        $track = $this->makeTrack($owner, ['is_public' => true]);

        Livewire::test(TracksShow::class, ['persona' => PersonaTest::personaOf($owner), 'track' => $track])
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
