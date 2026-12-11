<?php

declare(strict_types=1);

namespace Tests\Feature\Music;

use App\Livewire\Tracks\Show as TracksShow;
use App\Models\Track;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\PersonaTest;
use Tests\TestCase;

class TrackPageHeroTest extends TestCase
{
    use RefreshDatabase;

    public function test_track_page_passes_extracted_cover_colors_to_waveform(): void
    {
        // The track-page hero waveform accepts
        // a `coverColors` config (object with
        // FOUR hex strings) so the
        // `cardWaveform` factory can re-tint
        // the bars to match the cover AND
        // the Blade view can tint the hero
        // gradient. The colors are extracted
        // SERVER-SIDE at upload time by
        // `Track::extractAndSaveCoverColors()`
        // (using the ksubileau/color-thief-php
        // package's `getPalette($image, 2)`
        // to pull the two most prominent
        // pixel clusters from the cover) and
        // saved to the four
        // `cover_color_one_light` /
        // `cover_color_one_dark` /
        // `cover_color_two_light` /
        // `cover_color_two_dark` columns.
        // Each BASE color is stored as both
        // a LIGHT derivative (mixed 60%
        // toward white) and a DARK
        // derivative (darkened 20% toward
        // black), and the consumers pick
        // the right pair at render time
        // based on the current page mode.
        // The Blade view serialises those
        // four columns into the Alpine
        // factory's config.
        //
        // (Previously this was a 2-color
        // shape: `color_one` / `color_two`.
        // The user asked: "now switch to
        // 4 colors. 2 light colors for the
        // dark mode. 2 dark versions of
        // colors for light mode. also add
        // a dark and light mode." The
        // gradient now has enough contrast
        // against BOTH white and dark
        // backgrounds because it picks the
        // appropriate pair for the current
        // mode.)
        $user = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create([
            'title' => 'Test Track',
            'slug' => 'test-track',
            'is_public' => true,
            'cover_image_path' => 'covers/test.jpg',
            'cover_colors' => [
                'color_one_light' => '#3366ff',
                'color_one_dark' => '#1f3fb2',
                'color_two_light' => '#88ddff',
                'color_two_dark' => '#3f5e88',
            ],
        ]);

        $html = Livewire::test(TracksShow::class, ['persona' => PersonaTest::personaOf($user), 'track' => $track])
            ->html();

        // The factory must receive the
        // four hex strings (serialised via
        // @js() so the object literal is in
        // the HTML). All four are real
        // pixels from the cover image --
        // the gradient is between two
        // colors "found in the image" (the
        // most prominent + second most
        // prominent), and the light / dark
        // derivatives exist for both modes
        // so the gradient has contrast on
        // either background.
        $this->assertStringContainsString('coverColors', $html);
        $this->assertStringContainsString('#3366ff', $html, 'color_one_light (most prominent in the image, light variant for dark mode) must be passed to the factory');
        $this->assertStringContainsString('#1f3fb2', $html, 'color_one_dark (most prominent in the image, dark variant for light mode) must be passed to the factory');
        $this->assertStringContainsString('#88ddff', $html, 'color_two_light (second most prominent, light variant) must be passed to the factory');
        $this->assertStringContainsString('#3f5e88', $html, 'color_two_dark (second most prominent, dark variant) must be passed to the factory');
    }

    public function test_track_page_passes_null_cover_colors_when_no_colors(): void
    {
        // When the track has no extracted
        // cover colors (no cover image, or
        // extraction failed at upload time),
        // the waveform's `coverColors` is
        // null and the factory uses the
        // default zinc / rose colors (no
        // color re-tint is applied).
        $user = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create([
            'title' => 'Test Track',
            'slug' => 'test-track',
            'is_public' => true,
            'cover_image_path' => null,
            'cover_colors' => null,
        ]);

        $html = Livewire::test(TracksShow::class, ['persona' => PersonaTest::personaOf($user), 'track' => $track])
            ->html();

        // The colors travel as a JSON string (the CSP-safe Alpine
        // build knows no `JSON` global), so "no colors" is an
        // empty JSON array.
        $this->assertStringContainsString('coverColorsJson: \'[]\'', $html);
    }

    public function test_track_page_passes_show_cursor_and_waveform_height(): void
    {
        // The track-page hero passes
        // `showCursor: true` (the 1 px
        // vertical playhead line) and a
        // larger `waveformHeight` so the
        // bars read as a hero on desktop.
        $user = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create([
            'title' => 'Test Track',
            'slug' => 'test-track',
            'is_public' => true,
        ]);

        $html = Livewire::test(TracksShow::class, ['persona' => PersonaTest::personaOf($user), 'track' => $track])
            ->html();

        $this->assertStringContainsString('showCursor: true', $html);
        $this->assertStringContainsString('waveformHeight: 128', $html);
    }

    public function test_track_page_renders_time_display(): void
    {
        // The track-page hero shows the
        // elapsed time (from the global
        // player's `playerPosition` store)
        // and the total time (the track's
        // duration in m:ss format) to the
        // right of the waveform.
        $user = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create([
            'title' => 'Test Track',
            'slug' => 'test-track',
            'is_public' => true,
            'duration_ms' => 312000, // 5:12
        ]);

        $html = Livewire::test(TracksShow::class, ['persona' => PersonaTest::personaOf($user), 'track' => $track])
            ->html();

        $this->assertStringContainsString('data-test="track-page-time-display"', $html);
        $this->assertStringContainsString('data-test="track-page-elapsed-time"', $html);
        $this->assertStringContainsString('data-test="track-page-total-time"', $html);
        $this->assertStringContainsString('5:12', $html);
    }

    public function test_track_page_renders_single_hero_containing_all_top_elements(): void
    {
        // The user asked: "the whole top
        // section should be in a hero
        // including the profile image, the
        // waveform, the play, like, edit,
        // delete button, the title for the
        // song, etc."
        //
        // This test pins that contract by
        // asserting every one of those
        // elements is present in the SAME
        // `data-test="track-page-hero"`
        // wrapper (which is rendered as a
        // single visual block on the page).
        //
        // The previous layout had the
        // cover on the left of the
        // content; the current layout
        // has it on the right (in an
        // 8/4 12-col grid) and a future
        // refactor that splits them back
        // out into separate sections, or
        // that moves the cover outside
        // the hero, would fail this
        // test.
        //
        // NOTE: The edit and delete buttons
        // only render when the viewer is
        // the track owner (`$isOwner` is
        // computed from `auth()->id() ===
        // $track->user_id`). We act as the
        // owner here so all the user-facing
        // affordances are present.
        $user = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create([
            'title' => 'Test Track',
            'slug' => 'test-track',
            'is_public' => true,
            'cover_image_path' => 'covers/test.jpg',
        ]);

        $html = $this->actingAs($user)
            ->get(route('tracks.show', ['persona' => PersonaTest::personaOf($user), 'track' => $track->slug]))
            ->assertOk()
            ->getContent();

        // The hero wrapper is the outermost
        // element grouping all the top
        // elements. The `data-test` attribute
        // is the stable handle.
        $this->assertStringContainsString('data-test="track-page-hero"', $html);

        // Strip everything outside the hero
        // block so we can assert that the
        // remaining elements are all inside
        // it. (If a future refactor moves an
        // element out, this assertion will
        // fail.)
        //
        // The `data-test` attribute is
        // INSIDE the hero's opening `<section>`
        // tag, so we have to walk backwards
        // from there to find the actual
        // `<section` start (otherwise the
        // depth tracking misses the hero's
        // opening tag and reports the wrong
        // close).
        $dataTestPos = strpos($html, 'data-test="track-page-hero"');
        $this->assertNotFalse($dataTestPos, 'Hero wrapper must be present');

        // Walk backwards from the data-test
        // attribute to find the `<section`
        // opening tag of the hero. The
        // attribute is on its own line in
        // the rendered HTML, so the nearest
        // `<section` before it is the
        // hero's opening tag.
        $heroStart = strrpos(substr($html, 0, $dataTestPos), '<section');
        $this->assertNotFalse($heroStart, 'Hero opening <section> tag must be present');

        // Find the matching closing `</section>`
        // for the hero. Walk the string from
        // $heroStart and balance opening /
        // closing section tags until we've
        // found the matching close. A naive
        // `strrpos('</section>')` would work
        // here because the hero is the only
        // top-level <section> with the
        // `track-page-hero` data-test, but
        // a balanced walk is the robust
        // choice.
        $depth = 0;
        $cursor = $heroStart;
        $heroEnd = null;
        while ($cursor < strlen($html)) {
            $nextOpen = strpos($html, '<section', $cursor);
            $nextClose = strpos($html, '</section>', $cursor);
            if ($nextClose === false) {
                break;
            }
            if ($nextOpen !== false && $nextOpen < $nextClose) {
                // Make sure this `<section` is
                // really a section tag (not
                // `<sectional>` or similar);
                // the char after `<section` must
                // be whitespace or `>`.
                $after = $html[$nextOpen + 8] ?? '';
                if ($after === ' ' || $after === "\t" || $after === "\n" || $after === '>') {
                    $depth++;
                }
                $cursor = $nextOpen + 9;
            } else {
                $depth--;
                $cursor = $nextClose + 10;
                if ($depth === 0) {
                    $heroEnd = $cursor;
                    break;
                }
            }
        }
        $this->assertNotNull($heroEnd, 'Hero section must have a closing tag');

        $heroHtml = substr($html, $heroStart, $heroEnd - $heroStart);

        // All of these elements MUST be
        // inside the hero block.
        $this->assertStringContainsString('data-test="track-cover"', $heroHtml, 'Cover image must be inside the hero');
        $this->assertStringContainsString('data-test="header-play-button"', $heroHtml, 'Play button must be inside the hero');
        $this->assertStringContainsString('data-test="like-button"', $heroHtml, 'Like button must be inside the hero');
        $this->assertStringContainsString('data-test="edit-track-button"', $heroHtml, 'Edit button must be inside the hero');
        $this->assertStringContainsString('data-test="delete-track-button"', $heroHtml, 'Delete button must be inside the hero');
        $this->assertStringContainsString('data-test="track-page-waveform"', $heroHtml, 'Waveform must be inside the hero');
        $this->assertStringContainsString('data-test="track-page-time-display"', $heroHtml, 'Time display must be inside the hero');
        $this->assertStringContainsString('Test Track', $heroHtml, 'Title must be inside the hero');
        $this->assertStringContainsString('data-test="comment-composer"', $heroHtml, 'Comment composer must be inside the hero');
    }

    public function test_track_page_hero_shows_artist_avatar_profile_image(): void
    {
        // The user asked for the "profile
        // image" to be in the hero. On a
        // track page that's the artist's
        // avatar (the cover is the track's
        // visual identity, but the user
        // wants the artist's profile image
        // visible too).
        //
        // The hero shows the artist's
        // avatar (or initials) next to the
        // artist name in ROW 1. Three
        // variants are pinned:
        //   - track-artist-avatar-link: the
        //     <a> wrapping the avatar (or
        //     initials), navigating to the
        //     artist's profile;
        //   - track-artist-avatar-image: an
        //     <img> when the user has an
        //     uploaded avatar;
        //   - track-artist-avatar-initials:
        //     a rose-colored initials chip
        //     when the user does NOT have an
        //     uploaded avatar.
        $user = User::factory()->create();
        PersonaTest::personaOf($user)->forceFill(['avatar_path' => 'avatars/test.jpg'])->save();
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create([
            'title' => 'Test Track',
            'slug' => 'test-track',
            'is_public' => true,
        ]);

        $html = Livewire::test(TracksShow::class, ['persona' => PersonaTest::personaOf($user), 'track' => $track])
            ->html();

        $this->assertStringContainsString('data-test="track-artist-avatar-link"', $html);
        $this->assertStringContainsString('data-test="track-artist-avatar-image"', $html);
        $this->assertStringContainsString('avatars/test.jpg', $html);

        // The artist's NAME is a link, and the little chain
        // glyph IN FRONT of it says so (the same marker the
        // track card carries).
        $this->assertStringContainsString('data-test="track-artist-link"', $html);
        $this->assertStringContainsString('data-test="track-artist-icon"', $html);

        // Now also pin the initials path
        // (user without an avatar).
        $userWithoutAvatar = User::factory()->create();
        $track2 = Track::factory()->for(PersonaTest::personaOf($userWithoutAvatar))->create([
            'title' => 'Test Track 2',
            'slug' => 'test-track-2',
            'is_public' => true,
        ]);

        $html2 = Livewire::test(TracksShow::class, ['persona' => PersonaTest::personaOf($userWithoutAvatar), 'track' => $track2])
            ->html();

        $this->assertStringContainsString('data-test="track-artist-avatar-initials"', $html2);
    }

    public function test_track_page_hero_shows_cover_in_right_column(): void
    {
        // The user asked: "move the cover
        // image to the right side, it
        // should use a tailwind grid
        // probably 8-4 grid."
        //
        // The hero's ROW 1 is a 12-column
        // grid on `sm:` and up: the
        // play / title / artist content
        // block lives in `sm:col-span-8`
        // on the LEFT, and the cover
        // image lives in `sm:col-span-4`
        // on the RIGHT. The cover's
        // source URL must be the track's
        // cover image (or a placeholder
        // when the track has no cover),
        // and the cover cell must be
        // after the content cell in the
        // DOM (so a future refactor that
        // reorders them or puts the
        // cover back on the left fails
        // this test).
        //
        // The DOM order matters for
        // accessibility: content first
        // (title / artist) is read
        // before the visual decoration
        // (cover). The 8/4 grid
        // placement puts the content
        // on the left and the cover on
        // the right without needing CSS
        // `order` utilities.
        $user = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create([
            'title' => 'Test Track',
            'slug' => 'test-track',
            'is_public' => true,
            'cover_image_path' => 'covers/hero-test.jpg',
        ]);

        $html = Livewire::test(TracksShow::class, ['persona' => PersonaTest::personaOf($user), 'track' => $track])
            ->html();

        // The cover image and its
        // cell must be present in the
        // hero.
        $this->assertStringContainsString('data-test="track-cover"', $html);
        $this->assertStringContainsString('data-test="track-cover-cell"', $html);
        $this->assertStringContainsString('covers/hero-test.jpg', $html);

        // The cover cell MUST use
        // `sm:col-span-4` so it takes
        // 4 of 12 columns on the
        // right side of the hero.
        $this->assertStringContainsString('sm:col-span-4', $html, 'Cover cell must use sm:col-span-4 to live in the right 4/12 of the 8/4 grid');

        // The content cell MUST use
        // `sm:col-span-8` so the
        // play / title / artist block
        // takes 8 of 12 columns on the
        // left. Pinned so a future
        // refactor that drops the 8/4
        // split (e.g. reverting to a
        // 2-col flex) fails this test.
        $this->assertStringContainsString('sm:col-span-8', $html, 'Content cell must use sm:col-span-8 to live in the left 8/12 of the 8/4 grid');

        // The grid must use Tailwind's
        // 12-col grid utility (not flex)
        // so the col-span rules above
        // actually have an effect.
        $this->assertStringContainsString('sm:grid-cols-12', $html, 'Hero ROW 1 must use a 12-col Tailwind grid (not 2-col flex) so the 8/4 split is honored');

        // The cover cell must come
        // AFTER the title in the DOM.
        // (The test below walks the
        // string to confirm the order;
        // a reordering to put the cover
        // back on the left would invert
        // these positions and fail the
        // test.)
        $titlePos = strpos($html, 'Test Track');
        $coverPos = strpos($html, 'data-test="track-cover-cell"');
        $this->assertNotFalse($titlePos, 'Title must be in the rendered HTML');
        $this->assertNotFalse($coverPos, 'Cover cell must be in the rendered HTML');
        $this->assertLessThan(
            $coverPos,
            $titlePos,
            'Title must come BEFORE the cover cell in the DOM (so screen readers announce the title first, then the visual decoration)',
        );

        // The cover image must be
        // inside the hero block (not
        // in a sidebar).
        $this->assertStringContainsString('data-test="track-page-hero"', $html);
    }

    /**
     * The cover is FULL WIDTH on a phone.
     *
     * The artwork is the page's anchor: a 192px square in the
     * corner of a phone screen looked lost. On desktop it fills
     * its 4-column cell, on mobile the single column.
     */
    public function test_the_cover_is_full_width_on_mobile(): void
    {
        $owner = User::factory()->create();
        $persona = PersonaTest::personaOf($owner);
        $track = Track::factory()->for($persona)->create([
            'cover_image_path' => 'covers/full-width.jpg',
        ]);

        $html = (string) Livewire::actingAs($owner)
            ->test(TracksShow::class, ['persona' => $persona, 'track' => $track])
            ->assertOk()
            ->html();

        $this->assertStringNotContainsString(
            'max-w-[12rem]',
            $html,
            'the cover must not be capped on a phone -- it is full width there',
        );

        $this->assertMatchesRegularExpression(
            '/<button[^>]*class="[^"]*w-full[^"]*"[^>]*data-test="track-cover-lightbox"/',
            $html,
            'the cover button fills the width of its cell',
        );
    }

    public function test_track_page_hero_keeps_waveform_in_left_column(): void
    {
        // The user asked: "the cover
        // image should be on the right
        // side, everything else
        // including the wave should be
        // on the left in a grid."
        //
        // The current hero is a 12-col
        // Tailwind grid split 8/4: the
        // LEFT cell (sm:col-span-8)
        // contains the play / title /
        // artist / description / tags
        // / action buttons / waveform
        // / audio banner / comment
        // composer (everything that
        // isn't the cover), and the
        // RIGHT cell (sm:col-span-4)
        // contains ONLY the cover
        // image.
        //
        // This test pins that the
        // waveform (and the rest of
        // the content) lives in the
        // LEFT cell by checking that
        // the waveform's `data-test`
        // selector comes BEFORE the
        // cover cell's `data-test`
        // selector in the rendered
        // HTML. A future refactor that
        // moves the waveform below
        // the cover, or that puts the
        // waveform in the right
        // column, would invert these
        // positions and fail this
        // test.
        $user = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create([
            'title' => 'Test Track',
            'slug' => 'test-track',
            'is_public' => true,
            'cover_image_path' => 'covers/wave-left.jpg',
        ]);

        $html = Livewire::test(TracksShow::class, ['persona' => PersonaTest::personaOf($user), 'track' => $track])
            ->html();

        // The waveform and the cover
        // cell must both be present.
        $this->assertStringContainsString('data-test="track-page-waveform"', $html, 'Waveform must be present in the hero');
        $this->assertStringContainsString('data-test="track-cover-cell"', $html, 'Cover cell must be present in the hero');

        // The waveform must come
        // BEFORE the cover cell in
        // the DOM. This is the
        // structural proof that the
        // waveform is in the LEFT
        // cell and the cover is in
        // the RIGHT cell: in a
        // 12-col grid with
        // `sm:items-start`, the first
        // cell auto-flows to columns
        // 1-8 (left) and the second
        // cell auto-flows to columns
        // 9-12 (right). DOM order =
        // visual order.
        $waveformPos = strpos($html, 'data-test="track-page-waveform"');
        $coverPos = strpos($html, 'data-test="track-cover-cell"');
        $this->assertNotFalse($waveformPos, 'Waveform must be in the rendered HTML');
        $this->assertNotFalse($coverPos, 'Cover cell must be in the rendered HTML');
        $this->assertLessThan(
            $coverPos,
            $waveformPos,
            'Waveform must come BEFORE the cover cell in the DOM -- the waveform is in the LEFT cell (cols 1-8) and the cover is in the RIGHT cell (cols 9-12), so the waveform\'s data-test must appear earlier in the rendered HTML',
        );

        // The waveform wrapper must
        // also be present (the
        // outer section that
        // contains the wave canvas
        // + the time display). The
        // waveform is INSIDE the
        // hero, not below it.
        $this->assertStringContainsString('data-test="track-page-waveform-section"', $html, 'Waveform section must be present in the hero');
    }

    public function test_track_page_hero_binds_cover_tint_to_extracted_colors(): void
    {
        // The user asked: "tint the hero
        // with a gradient using the color
        // thief extracted color", and
        // then "the gradient on the track
        // should be between two colors
        // found in the image, both should
        // be storeed", and finally "now
        // switch to 4 colors. 2 light
        // colors for the dark mode. 2 dark
        // versions of colors for light
        // mode. also add a dark and light
        // mode."
        //
        // The hero's background gradient
        // is bound to the FOUR colors
        // extracted by colorthief from
        // the track's cover image (the
        // two most prominent pixel
        // clusters, each stored as a
        // light + dark derivative). The
        // gradient is applied via an
        // Alpine `:style` binding that
        // reads `coverColors.color_one_*`
        // and `coverColors.color_two_*`
        // and selects the right pair via
        // `$flux.dark` (Flux's reactive
        // boolean -- true when the page
        // is in dark mode, false
        // otherwise). The light pair is
        // used on dark backgrounds (so
        // the gradient has contrast
        // against the dark page) and
        // the dark pair is used on light
        // backgrounds (so the gradient
        // has contrast against white).
        //
        // The contract:
        //   - When `coverColors` is null
        //     (extraction hasn't completed
        //     yet, or the cover image is
        //     missing), the `:style`
        //     binding evaluates to an empty
        //     string and the hero uses the
        //     default white / zinc
        //     background.
        //   - When `coverColors` is set
        //     (extraction succeeded), the
        //     `:style` binding sets
        //     `background-image: linear-gradient(...)`
        //     using the extracted colors
        //     appropriate to the current
        //     mode.
        //   - The `data-has-cover-tint`
        //     attribute reflects the
        //     current state ("true" /
        //     "false") so tests / debugging
        //     can read it without parsing
        //     the inline style.
        //
        // We assert the BINDING is in
        // place (the Alpine expression
        // that reads `coverColors` and
        // picks the right pair) and that
        // the static `data-test` is
        // there. The actual gradient only
        // appears client-side after
        // colorthief runs, so the
        // server-rendered HTML will have
        // an empty `:style` value (when
        // `coverColors` is null) and
        // `data-has-cover-tint="false"`.
        $user = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create([
            'title' => 'Test Track',
            'slug' => 'test-track',
            'is_public' => true,
            'cover_image_path' => 'covers/tint-test.jpg',
        ]);

        $html = Livewire::test(TracksShow::class, ['persona' => PersonaTest::personaOf($user), 'track' => $track])
            ->html();

        // The hero wrapper must have the
        // `:style` binding for the
        // gradient. Alpine compiles
        // `:style="..."` to
        // `x-bind:style="..."` in a real
        // browser, but the Livewire test
        // harness leaves the attribute
        // as `:style` in the rendered
        // HTML. We check for the more
        // permissive `:style` form so
        // the test passes against both
        // the test harness AND a real
        // browser.
        // The gradient is BUILT by the factory (the CSP-safe build
        // of Alpine cannot read a template literal in an
        // attribute), so the view binds the getter and the module
        // holds the colours.
        $this->assertStringContainsString(':style="coverTintStyle', $html, 'Hero must have an Alpine :style binding that reads the cover tint');
        $this->assertStringContainsString(':data-has-cover-tint="hasCoverTint', $html, 'Hero must bind the tint flag');

        $module = (string) file_get_contents(base_path('resources/js/player/card-waveform.js'));

        $this->assertStringContainsString('linear-gradient(180deg', $module, 'The gradient must be a top-to-bottom linear gradient');

        // The binding must read ALL FOUR
        // stored colors. The light pair
        // (`color_one_light`,
        // `color_two_light`) is used when
        // the page is in dark mode (so
        // the gradient reads on a dark
        // background). The dark pair
        // (`color_one_dark`,
        // `color_two_dark`) is used when
        // the page is in light mode (so
        // the gradient reads on a white
        // background). The picker is
        // `$flux.dark` (Flux's reactive
        // dark-mode boolean).
        $this->assertStringContainsString('color_one_light', $module, 'The gradient must reference color_one_light (used in dark mode)');
        $this->assertStringContainsString('color_one_dark', $module, 'The gradient must reference color_one_dark (used in light mode)');
        $this->assertStringContainsString('color_two_light', $module, 'The gradient must reference color_two_light (used in dark mode)');
        $this->assertStringContainsString('color_two_dark', $module, 'The gradient must reference color_two_dark (used in light mode)');
        $this->assertStringContainsString('window.Flux.dark', $module, 'The gradient must read the Flux reactive dark flag to pick the right pair for the current page mode (re-evaluates when the user toggles appearance)');

        // The binding MUST be wrapped in
        // a `typeof coverColors !== 'undefined'`
        // guard. Without it, Alpine
        // throws `ReferenceError:
        // coverColors is not defined`
        // if the JS factory ever ships
        // without the `coverColors: null`
        // initial state. The `typeof`
        // operator is the standard
        // safe-guard: it returns
        // `'undefined'` for an
        // undeclared identifier instead
        // of throwing.
        // The guard is now a POSITIVE check (`hasColors`) that picks
        // between the cover-derived pair and the DEFAULT brand
        // gradient -- a track without a cover no longer falls back
        // to "no tint" (see
        // `test_a_track_without_a_cover_gets_the_default_brand_gradient`).
        $this->assertStringContainsString('hasCoverColorSet(colors)', $module, 'The cover tint getter must guard the colors through hasCoverColorSet (a track without a cover has none, and falls back to the default gradient)');

        // The track page sends an EMPTY ARRAY (`[]`) for a cover-less
        // track -- and `typeof []` is `'object'`, so the previous
        // truthiness + typeof guard treated it as a REAL set, read
        // `color_one_light` off it (undefined) and produced an
        // INVALID gradient string (no tint anywhere) plus undefined
        // WaveSurfer colors (BLACK bars on the dark page).
        $this->assertStringContainsString('! Array.isArray(colors)', $module, 'The cover-color guard must reject the empty array the track page passes for a cover-less track');

        // The `data-has-cover-tint`
        // attribute must be present
        // (the value depends on the
        // client-side state; at
        // server-render time it's
        // "false" because the
        // extraction hasn't run yet).
        $this->assertStringContainsString('data-has-cover-tint', $html, 'Hero must have a data-has-cover-tint attribute');

        // The hero must also have the
        // `data-test` attribute for
        // existing test compatibility.
        $this->assertStringContainsString('data-test="track-page-hero"', $html);
    }

    public function test_track_page_hero_gradient_uses_visible_opacities_not_subtle_ones(): void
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
        // The current pinned opacities
        // are moderate (50% / 35% /
        // 25%):
        //   - top stop    : 0x7f (50%)
        //   - middle stop : 0x59 (35%)
        //   - bottom stop : 0x40 (25%)
        //     -- a SOLID *light-variant
        //     tint (in dark mode) or
        //     *dark-variant tint (in
        //     light mode), NOT
        //     transparent. 25% is the
        //     minimum alpha for a
        //     visible tint on a near-
        //     black page bg: 0.25*cover
        //     + 0.75*bg. Anything
        //     below ~20% blends to
        //     the page bg, which is
        //     what triggered the "the
        //     bottom is black" feedback.
        //   - the OLD 0x1f / 0x14 /
        //     0x4d / 0x33 / 0xa6 / 0xb3
        //     / 0xcc / `transparent 100%`
        //     values are NOT in the
        //     hero's gradient so a
        //     future refactor that
        //     reverts to a too-subtle
        //     version OR a
        //     transparent-bottom
        //     version fails CI.
        $user = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create([
            'title' => 'Visible gradient',
            'slug' => 'visible-gradient',
            'is_public' => true,
            'cover_colors' => [
                'color_one_light' => '#d1dddf',
                'color_one_dark' => '#5c8188',
                'color_two_light' => '#bd987c',
                'color_two_dark' => '#493424',
            ],
        ]);

        $html = Livewire::test(TracksShow::class, ['persona' => PersonaTest::personaOf($user), 'track' => $track])
            ->html();

        // The gradient is BUILT by the factory (the CSP-safe build
        // of Alpine cannot read a template literal in an
        // attribute), so the opacities are asserted THERE.
        $module = (string) file_get_contents(base_path('resources/js/player/card-waveform.js'));

        $this->assertStringContainsString("+ primary + '7f 0%, '", $module, 'Hero gradient top stop must use 50% alpha (0x7f) so the *light-variant tint is clearly visible on a dark page -- 50% blends a vivid red source (#ff0000) to ~#801414 on zinc-900 (#18181b), a clearly visible dark red.');
        $this->assertStringContainsString("+ secondary + '40 100%)'", $module, 'Hero gradient bottom stop must be the SECOND color at 25% alpha (0x40) -- the gradient is TWO colors, the primary fading into the secondary (the user asked: "make the gradient only two colors"). A transparent stop once read as "black at the bottom".');
        $this->assertStringNotContainsString("+ secondary + '59 50%, '", $module, 'The gradient must stay TWO stops -- the old middle stop made it a three-color ramp');
        $this->assertStringNotContainsString("'1f 0%'", $module, 'Hero gradient must NOT use the old 0x1f / 12% top stop alpha -- it was too transparent to see on a dark page');
        $this->assertStringNotContainsString("'14 50%'", $module, 'Hero gradient must NOT use the old 0x14 / 8% mid stop alpha -- it was too transparent to see on a light page');
        $this->assertStringNotContainsString("'4d 0%'", $module, 'Hero gradient must NOT use the old 0x4d / 30% top stop alpha -- 30% was still too transparent to read as light-tinted on a dark page');
        $this->assertStringNotContainsString("'33 50%'", $module, 'Hero gradient must NOT use the old 0x33 / 20% mid stop alpha -- 20% was still too transparent to read as light-tinted on a dark page');
        $this->assertStringNotContainsString('transparent 100%', $module, 'Hero gradient bottom stop must NOT be transparent -- the user said "the color on the bottom is black" when it was, because the dark page background showed through. The bottom must be a solid *light-variant tint (in dark mode) or *dark-variant tint (in light mode) at >= 25% alpha.');
    }

    public function test_track_page_hero_omits_cover_tint_binding_when_no_cover(): void
    {
        // When the track has no cover
        // image, the hero should NOT try
        // to extract colors (there's no
        // image to extract from). The
        // `:style` binding is still in
        // the HTML (it's the same
        // template for both cases), and
        // `coverColors` stays null -- the
        // factory then applies the DEFAULT
        // brand gradient instead (pinned
        // by the next test).
        //
        // This test pins that the binding
        // is present in both cases (so a
        // future refactor doesn't
        // accidentally remove it for the
        // "no cover" path).
        $user = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create([
            'title' => 'Test Track',
            'slug' => 'test-track',
            'is_public' => true,
            'cover_image_path' => null,
        ]);

        $html = Livewire::test(TracksShow::class, ['persona' => PersonaTest::personaOf($user), 'track' => $track])
            ->html();

        $this->assertStringContainsString(':style="coverTintStyle', $html);
        $this->assertStringContainsString('coverColors', $html);
        $this->assertStringContainsString('data-has-cover-tint', $html);
    }

    public function test_a_track_without_a_cover_gets_the_default_brand_gradient(): void
    {
        // A track that has NO cover picture must not look broken:
        //
        //   - its cover cell renders a PLACEHOLDER carrying the
        //     brand gradient (violet into rose -- the logo's
        //     palette, the same one the front-page hero uses)
        //     instead of a flat zinc block;
        //
        //   - the hero behind it is tinted with the SAME palette:
        //     the `coverTintStyle` getter of `cardWaveform` falls
        //     back to the brand stops when `coverColors` is empty
        //     (the light stops in dark mode, the deep stops in
        //     light mode -- the same mode pick the cover-derived
        //     pair uses).
        //
        // The gradient is built CLIENT-SIDE by the factory, so the
        // server-rendered HTML can only pin the placeholder's
        // classes and the module's fallback colors.
        $user = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create([
            'title' => 'No Cover Track',
            'slug' => 'no-cover-track',
            'is_public' => true,
            'cover_image_path' => null,
        ]);

        $html = Livewire::test(TracksShow::class, ['persona' => PersonaTest::personaOf($user), 'track' => $track])
            ->html();

        // The cover cell renders the placeholder, not an image.
        $this->assertStringContainsString('data-test="track-cover-placeholder"', $html);
        $this->assertStringNotContainsString('data-test="track-cover"', $html);

        // The placeholder carries the brand gradient. The gradient
        // is dark in BOTH modes, so the icon stays white in both
        // and no dark: variants are needed.
        $this->assertStringContainsString('bg-gradient-to-br from-violet-900 via-violet-800 to-rose-900', $html, 'The no-cover placeholder must wear the brand gradient (violet into rose)');

        // The hero tint falls back to the same palette in the
        // module. The dark-mode stops are LIGHT (violet-400 /
        // rose-400), the light-mode stops are DEEP (violet-900 /
        // rose-900) -- the same pairing the cover-derived colors use.
        $module = (string) file_get_contents(base_path('resources/js/player/card-waveform.js'));

        $this->assertStringContainsString("'#a78bfa'", $module, 'The default hero tint needs a LIGHT violet stop for dark mode');
        $this->assertStringContainsString("'#fb7185'", $module, 'The default hero tint needs a LIGHT rose stop for dark mode');
        $this->assertStringContainsString("'#4c1d95'", $module, 'The default hero tint needs a DEEP violet stop for light mode');
        $this->assertStringContainsString("'#881337'", $module, 'The default hero tint needs a DEEP rose stop for light mode');

        // The fallback sits INSIDE `coverTintStyle` (not somewhere
        // unrelated), right next to the cover-derived pick.
        $start = (int) strpos($module, 'get coverTintStyle()');
        $end = (int) strpos($module, 'get store()');
        $this->assertGreaterThan(0, $start, 'The coverTintStyle getter must exist in the module');
        $this->assertGreaterThan($start, $end, 'The coverTintStyle getter must be followed by the store getter');

        $tintGetter = substr($module, $start, $end - $start);

        foreach (["'#a78bfa'", "'#fb7185'", "'#4c1d95'", "'#881337'"] as $stop) {
            $this->assertStringContainsString($stop, $tintGetter, 'The default gradient stops must live in the coverTintStyle getter');
        }
    }

    public function test_a_track_without_a_cover_gets_brand_coloured_waveform_bars(): void
    {
        // The user reported: "no color for the waveform, it looks
        // black in the dark mode" (a cover-less track). The track page
        // sends an EMPTY ARRAY (`[]`) as the cover-color set -- the
        // old loose guard (`Boolean(colors) && typeof colors ===
        // 'object'`) treated it as a REAL set, read
        // `color_one_light` off it (undefined) and handed that to
        // WaveSurfer: an undefined `waveColor` paints the bars with
        // the canvas's default fillStyle -- BLACK.
        //
        // The fix has two halves, both in the module:
        //
        //  1. `hasCoverColorSet()` rejects arrays (and sets without
        //     the color keys), so the EMPTY ARRAY counts as "no
        //     cover" everywhere;
        //  2. `_applyExtractedColors()` then paints the bars with
        //     the DEFAULT brand pair (violet wave, rose progress --
        //     `DEFAULT_BARS`), the same palette as the fallback hero
        //     gradient.
        $module = (string) file_get_contents(base_path('resources/js/player/card-waveform.js'));

        $this->assertStringContainsString('const DEFAULT_BARS = {', $module, 'The module must define the default brand bar pair for cover-less tracks');
        $this->assertStringContainsString("wave: '#a78bfa'", $module, 'The default BARS need a light violet wave for dark mode');
        $this->assertStringContainsString("progress: '#fb7185'", $module, 'The default BARS need a light rose progress for dark mode');
        $this->assertStringContainsString("wave: '#4c1d95'", $module, 'The default BARS need a deep violet wave for light mode');
        $this->assertStringContainsString("progress: '#881337'", $module, 'The default BARS need a deep rose progress for light mode');

        // The fallback must live in `_applyExtractedColors` (the
        // method that owns the bar colors), guarded by the same
        // array-rejecting helper the gradient getter uses.
        $start = (int) strpos($module, '_applyExtractedColors() {');
        $this->assertGreaterThan(0, $start, 'The _applyExtractedColors method must exist in the module');

        $method = substr($module, $start);
        $this->assertStringContainsString('hasCoverColorSet(this.coverColors)', $method, 'The bar colors must be guarded by the array-rejecting helper');
        $this->assertStringContainsString(': fallback.wave', $method, 'Without a cover-color set the WAVE color must fall back to the brand violet');
        $this->assertStringContainsString(': fallback.progress', $method, 'Without a cover-color set the PROGRESS color must fall back to the brand rose');
        $this->assertStringContainsString('progressColor: progressColor', $method, 'The progress color is computed once (the rose accent on the two-tone surfaces, the single uniform bar color on the hero) and handed to setOptions');

        // The guard itself must reject arrays -- the exact trap that
        // blackened the bars.
        $guardStart = (int) strpos($module, 'function hasCoverColorSet(');
        $this->assertGreaterThan(0, $guardStart, 'The hasCoverColorSet helper must exist in the module');

        $guard = substr($module, $guardStart, (int) strpos(substr($module, $guardStart), '}') + 1);
        $this->assertStringContainsString('! Array.isArray(colors)', $guard, 'hasCoverColorSet must reject arrays (the track page passes [] for a cover-less track)');
    }

    public function test_track_page_uses_fixed_max_width_like_other_pages(): void
    {
        // The user asked: "make the
        // page fixed width rather than
        // fluid like the other pages"
        // and then "fixed width should
        // be larger than it is
        // currently" (three times —
        // they wanted a noticeably
        // wider track page than the
        // default 896 px other pages
        // use, and specified 1240 px
        // as the exact target).
        //
        // Other Livewire pages in this
        // app use a fixed max-width on
        // their root element so the
        // content stays at a readable
        // width on wide viewports and
        // is centered horizontally:
        //   - profiles/show.blade.php:
        //     `mx-auto max-w-5xl`
        //     (1024 px)
        //   - playlists/show.blade.php:
        //     `mx-auto max-w-4xl`
        //     (896 px)
        //   - library/tracks.blade.php:
        //     `mx-auto max-w-4xl`
        //   - search/index.blade.php:
        //     `mx-auto max-w-4xl`
        //   - tags/show.blade.php:
        //     `mx-auto max-w-4xl`
        //   - tracks/upload.blade.php:
        //     `mx-auto max-w-2xl`
        //     (672 px)
        //
        // The track page used to be
        // fluid (no max-width), which
        // made the hero span the full
        // viewport width on wide
        // screens. The 4-col cover
        // cell in the 8/4 grid then
        // ballooned to 300+ px on a
        // 1200 px viewport, which
        // looked oversized for an
        // album-cover-sized image.
        //
        // We use `max-w-[1240px]` —
        // an arbitrary value rather
        // than a standard Tailwind
        // size (`max-w-7xl` is 1280
        // px, `max-w-6xl` is 1152 px)
        // — because the user specified
        // 1240 px as the exact target.
        // At 1240 px, the 4-col cover
        // cell in the 8/4 grid is
        // ~310 px, which gives the
        // cover a strong visual
        // presence in the hero, and
        // the 8-col content cell is
        // ~827 px, which has room for
        // the full hero stack (title +
        // artist + description + tags
        // + action buttons + waveform
        // + time display + comment
        // composer) without the
        // content feeling cramped.
        //
        // This test pins the
        // fixed-width contract: the
        // root element MUST use
        // `mx-auto max-w-[1240px]`,
        // so a future refactor that
        // drops the max-width
        // (returning the page to
        // fluid) or changes the
        // pixel value fails in CI.
        $user = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create([
            'title' => 'Test Track',
            'slug' => 'test-track',
            'is_public' => true,
        ]);

        $html = Livewire::test(TracksShow::class, ['persona' => PersonaTest::personaOf($user), 'track' => $track])
            ->html();

        // The root element MUST use
        // `mx-auto w-full max-w-[1240px]`
        // to center the content and
        // cap the width at exactly
        // 1240 px. The `w-full` makes
        // the page fluid below 1240
        // px (responsive on mobile and
        // tablet) and the `max-w-[1240px]`
        // caps it on wide viewports.
        $this->assertStringContainsString(
            'mx-auto w-full max-w-[1240px]',
            $html,
            'Track page root element must use `mx-auto w-full max-w-[1240px]` for a fixed 1240 px width with responsiveness (fluid below 1240 px on mobile/tablet, capped at 1240 px on wide viewports; this matches all other fixed-width pages in the app)',
        );
    }

    public function test_header_play_button_is_2x_size(): void
    {
        // The user first asked: "make
        // the play button on the
        // track 2x bigger." The
        // button went from 56 px
        // (`h-14 w-14`) to 112 px
        // (`h-28 w-28`).
        //
        // Then the user asked:
        // "reduce the size of the
        // play button on the track
        // page by 1/3 use rem for
        // sizing."
        //
        // 7rem * 2/3 = 4.667rem
        // (approximately 74.7 px),
        // expressed via Tailwind
        // arbitrary values as
        // `h-[4.667rem] w-[4.667rem]`.
        // The icon inside scales
        // proportionally: 3rem *
        // 2/3 = 2rem
        // (`h-8 w-8`).
        //
        // We pin the new sizing so a
        // future refactor doesn't
        // accidentally restore the
        // 112 px / 48 px defaults.
        $user = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create([
            'title' => 'Test Track',
            'slug' => 'test-track',
            'is_public' => true,
        ]);

        $html = Livewire::test(TracksShow::class, ['persona' => PersonaTest::personaOf($user), 'track' => $track])
            ->html();

        // Container: 4.667rem x
        // 4.667rem. The exact
        // arbitrary-value classes
        // are what Tailwind generates
        // for `h-[4.667rem]
        // w-[4.667rem]`.
        $this->assertStringContainsString(
            'h-[4.667rem] w-[4.667rem]',
            $html,
            'Header play button must use `h-[4.667rem] w-[4.667rem]` (4.667rem = 7rem * 2/3, the 1/3-smaller size) so the user\'s request is pinned',
        );

        // Icon: 2rem x 2rem
        // (`h-8 w-8`).
        $this->assertStringContainsString(
            'h-8 w-8',
            $html,
            'Header play button icon must use `h-8 w-8` (2rem = 3rem * 2/3) so the glyph scales with the smaller button',
        );
    }
}
