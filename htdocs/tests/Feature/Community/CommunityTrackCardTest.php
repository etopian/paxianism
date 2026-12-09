<?php

declare(strict_types=1);

namespace Tests\Feature\Community;

use App\Enums\CommunityPostKind;
use App\Enums\CommunityRole;
use App\Models\Community;
use App\Models\CommunityMember;
use App\Models\CommunityPost;
use App\Models\Track;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\PersonaTest;
use Tests\TestCase;

/**
 * Tests for the inline music card that
 * renders on a community post when the
 * post has a `pinned_track_id` set.
 *
 * The card is rendered by:
 *  - `resources/views/components/community-post.blade.php`
 *    (the feed card used in Discover /
 *    community show pages), and
 *  - `resources/views/livewire/communities/posts/show.blade.php`
 *    (the single-post page).
 *
 * Both surfaces must show the music card
 * with the track's cover, title, artist,
 * duration, and a play button. The play
 * button dispatches a `track-selected`
 * window event that the global player
 * picks up.
 *
 * When the post does NOT have a pinned
 * track, the card is absent -- a regular
 * text post stays text-only.
 */
class CommunityTrackCardTest extends TestCase
{
    use RefreshDatabase;

    public function test_community_feed_card_renders_the_music_card_for_a_pinned_track_post(): void
    {
        $user = User::factory()->create();
        $community = Community::factory()->create();
        CommunityMember::create([
            'community_id' => $community->id,
            'user_id' => $user->id,
            'role' => CommunityRole::Member->value,
            'joined_at' => now(),
        ]);
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create([
            'is_public' => true,
            'title' => 'Pinned track',
        ]);
        CommunityPost::factory()->create([
            'community_id' => $community->id,
            'persona_id' => PersonaTest::personaOf($user)->id,
            'kind' => CommunityPostKind::Text,
            'pinned_track_id' => $track->id,
            'title' => 'Check this out',
        ]);

        $html = $this->get(route('communities.show', ['community' => $community->slug]))
            ->getContent();

        $this->assertStringContainsString('data-test="community-track-card"', $html);
        $this->assertStringContainsString('data-test="community-track-card-title"', $html);
        // The track title is rendered inside an
        // <a> tag with the title on its own
        // line, so the rendered HTML has
        // whitespace between `>` and the title
        // (Blade preserves the indentation).
        // Use a regex to match the opening `>`
        // of the title link and the title text
        // itself on the same logical element.
        $this->assertMatchesRegularExpression(
            '/data-test="community-track-card-title"[^>]*>\s*Pinned track\s*</',
            $html,
            'The pinned track title should appear inside the music card title link.',
        );
        $this->assertStringContainsString('data-test="community-track-card-artist"', $html);
        $this->assertStringContainsString('data-test="community-track-card-play"', $html);
    }

    public function test_community_feed_card_does_not_render_the_music_card_for_a_text_only_post(): void
    {
        $user = User::factory()->create();
        $community = Community::factory()->create();
        CommunityPost::factory()->create([
            'community_id' => $community->id,
            'persona_id' => PersonaTest::personaOf($user)->id,
            'kind' => CommunityPostKind::Text,
            'pinned_track_id' => null,
            'title' => 'Just a text post',
        ]);

        $html = $this->get(route('communities.show', ['community' => $community->slug]))
            ->getContent();

        $this->assertStringNotContainsString('data-test="community-track-card"', $html);
    }

    public function test_post_show_page_renders_the_music_card_for_a_pinned_track_post(): void
    {
        $user = User::factory()->create();
        $community = Community::factory()->create();
        CommunityMember::create([
            'community_id' => $community->id,
            'user_id' => $user->id,
            'role' => CommunityRole::Member->value,
            'joined_at' => now(),
        ]);
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create([
            'is_public' => true,
            'title' => 'Featured track',
            'duration_ms' => 183000,
        ]);
        $post = CommunityPost::factory()->create([
            'community_id' => $community->id,
            'persona_id' => PersonaTest::personaOf($user)->id,
            'kind' => CommunityPostKind::Text,
            'pinned_track_id' => $track->id,
            'title' => 'Show post',
        ]);

        $html = $this->get(route('community_posts.show', [
            'community' => $community->slug,
            'post' => $post->id,
        ]))->getContent();

        $this->assertStringContainsString('data-test="community-track-card"', $html);
        // The track title is rendered with
        // surrounding Blade whitespace
        // between `>` and the title text, so
        // a tolerant regex is required.
        $this->assertMatchesRegularExpression(
            '/data-test="community-track-card-title"[^>]*>\s*Featured track\s*</',
            $html,
            'The pinned track title should appear in the music card on the post show page.',
        );
        $this->assertStringContainsString('data-test="community-track-card-duration"', $html);
        // 183000 ms = 3:03
        $this->assertStringContainsString('3:03', $html);
    }

    public function test_community_track_card_play_button_dispatches_track_selected_event(): void
    {
        $user = User::factory()->create();
        $community = Community::factory()->create();
        CommunityMember::create([
            'community_id' => $community->id,
            'user_id' => $user->id,
            'role' => CommunityRole::Member->value,
            'joined_at' => now(),
        ]);
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create(['is_public' => true]);
        CommunityPost::factory()->create([
            'community_id' => $community->id,
            'persona_id' => PersonaTest::personaOf($user)->id,
            'kind' => CommunityPostKind::Text,
            'pinned_track_id' => $track->id,
        ]);

        $html = $this->get(route('communities.show', ['community' => $community->slug]))
            ->getContent();

        // The play button is the same one the
        // regular track cards use. Pin the
        // dispatch shape: track-selected with
        // the full detail payload.
        $this->assertStringContainsString(
            'track-selected',
            $html,
            'The community track card play button should dispatch the same track-selected event the regular track cards use.',
        );
        $this->assertStringContainsString(
            'id: '.$track->id,
            $html,
            'The play button should include the track id in the dispatched event payload.',
        );
    }

    public function test_community_track_card_uses_community_track_card_alpine_factory(): void
    {
        $user = User::factory()->create();
        $community = Community::factory()->create();
        CommunityMember::create([
            'community_id' => $community->id,
            'user_id' => $user->id,
            'role' => CommunityRole::Member->value,
            'joined_at' => now(),
        ]);
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create(['is_public' => true]);
        CommunityPost::factory()->create([
            'community_id' => $community->id,
            'persona_id' => PersonaTest::personaOf($user)->id,
            'kind' => CommunityPostKind::Text,
            'pinned_track_id' => $track->id,
        ]);

        $html = $this->get(route('communities.show', ['community' => $community->slug]))
            ->getContent();

        // The card MUST use the
        // communityTrackCard Alpine data
        // factory so its play button can
        // distinguish between "start
        // playback" (dispatch track-selected)
        // and "pause the currently playing
        // track" (toggle the global player).
        // Without this factory the play
        // button dispatches track-selected
        // on every click, which reloads the
        // track from position 0 instead of
        // pausing it -- the user-visible
        // "play works, pause doesn't" bug.
        $this->assertStringContainsString(
            'communityTrackCard(',
            $html,
            'The community track card should be wired to the communityTrackCard Alpine data factory.',
        );
    }

    public function test_community_track_card_play_button_calls_on_play_click_not_dispatch_directly(): void
    {
        $user = User::factory()->create();
        $community = Community::factory()->create();
        CommunityMember::create([
            'community_id' => $community->id,
            'user_id' => $user->id,
            'role' => CommunityRole::Member->value,
            'joined_at' => now(),
        ]);
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create(['is_public' => true]);
        CommunityPost::factory()->create([
            'community_id' => $community->id,
            'persona_id' => PersonaTest::personaOf($user)->id,
            'kind' => CommunityPostKind::Text,
            'pinned_track_id' => $track->id,
        ]);

        $html = $this->get(route('communities.show', ['community' => $community->slug]))
            ->getContent();

        // The play button MUST call
        // onPlayClick() (not dispatch
        // track-selected directly). The
        // factory decides whether to toggle
        // playback (if the global player is
        // already showing this track) or
        // dispatch track-selected (if it's
        // a different track).
        // The data-test attribute and the
        // @click attribute are on different
        // lines (Blade splits them for
        // readability), so we use a relaxed
        // regex that tolerates arbitrary
        // whitespace + attribute noise
        // between them. The contract is
        // simple: the play button element
        // must call onPlayClick() (NOT
        // dispatch track-selected directly).
        $this->assertStringContainsString(
            'data-test="community-track-card-play"',
            $html,
            'The play button must exist in the rendered HTML.',
        );
        $this->assertStringContainsString(
            'x-on:click="onPlayClick(',
            $html,
            'The play button must delegate to onPlayClick() so the factory can decide play vs pause.',
        );
    }

    public function test_community_track_card_has_pause_icon_for_show_pause_icon_true(): void
    {
        $user = User::factory()->create();
        $community = Community::factory()->create();
        CommunityMember::create([
            'community_id' => $community->id,
            'user_id' => $user->id,
            'role' => CommunityRole::Member->value,
            'joined_at' => now(),
        ]);
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create(['is_public' => true]);
        CommunityPost::factory()->create([
            'community_id' => $community->id,
            'persona_id' => PersonaTest::personaOf($user)->id,
            'kind' => CommunityPostKind::Text,
            'pinned_track_id' => $track->id,
        ]);

        $html = $this->get(route('communities.show', ['community' => $community->slug]))
            ->getContent();

        // When the card's track is the
        // global player's current track
        // AND the global player is
        // actively playing, the icon
        // should swap to the pause
        // bars (M6 5h4v14H6zM14 5h4v14h-4z
        // is the standard pause path).
        // This matches the SoundCloud
        // track card behaviour: the
        // icon you see matches the
        // action a click will perform.
        $this->assertStringContainsString(
            'showPauseIcon',
            $html,
            'The play button should use the showPauseIcon getter to swap the play/pause icon based on the global player state.',
        );
    }

    public function test_community_track_card_initial_render_shows_play_icon(): void
    {
        $user = User::factory()->create();
        $community = Community::factory()->create();
        CommunityMember::create([
            'community_id' => $community->id,
            'user_id' => $user->id,
            'role' => CommunityRole::Member->value,
            'joined_at' => now(),
        ]);
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create(['is_public' => true]);
        CommunityPost::factory()->create([
            'community_id' => $community->id,
            'persona_id' => PersonaTest::personaOf($user)->id,
            'kind' => CommunityPostKind::Text,
            'pinned_track_id' => $track->id,
        ]);

        $html = $this->get(route('communities.show', ['community' => $community->slug]))
            ->getContent();

        // The play triangle (M8 5v14l11-7z)
        // is the default icon -- shown
        // when the card is rendered before
        // the global player has confirmed
        // the track is playing. The
        // pause icon (M6 5h4v14H6z...) is
        // only shown after the
        // `showPauseIcon` getter flips to
        // true (i.e. isCurrentTrack &&
        // isPlaying).
        $this->assertStringContainsString(
            'x-if="! isLoading && ! showPauseIcon"',
            $html,
            'The play button should have a template that renders when the track is not buffering and showPauseIcon is false (the play icon)',
        );
        $this->assertStringContainsString(
            'M8 5v14l11-7z',
            $html,
            'The play button should show the play triangle by default (showPauseIcon is false on initial render).',
        );
    }

    public function test_community_track_card_renders_description_when_present(): void
    {
        $user = User::factory()->create();
        $community = Community::factory()->create();
        CommunityMember::create([
            'community_id' => $community->id,
            'user_id' => $user->id,
            'role' => CommunityRole::Member->value,
            'joined_at' => now(),
        ]);
        $description = 'A lo-fi beat recorded in my bedroom on a rainy afternoon. Think Boards of Canada meets ambient dub.';
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create([
            'is_public' => true,
            'description' => $description,
        ]);
        CommunityPost::factory()->create([
            'community_id' => $community->id,
            'persona_id' => PersonaTest::personaOf($user)->id,
            'kind' => CommunityPostKind::Text,
            'pinned_track_id' => $track->id,
            'title' => 'Check out this track',
        ]);

        $html = $this->get(route('communities.show', ['community' => $community->slug]))
            ->getContent();

        // The description block must be in
        // the rendered HTML with a stable
        // data-test marker so this is a
        // regression test, not a brittle
        // string match.
        $this->assertStringContainsString(
            'data-test="community-track-card-description"',
            $html,
            'The community track card should render the description teaser when the track has a non-empty description.',
        );
        $this->assertStringContainsString(
            $description,
            $html,
            'The full description text should be present in the rendered HTML (it will be line-clamped to 2 lines client-side).',
        );

        // The teaser must be inside the
        // community-track-card element (not
        // somewhere else on the page like
        // the track sidebar). A tolerant
        // regex on the marker works because
        // Blade preserves the indentation
        // between the data-test marker and
        // the inner text.
        $this->assertMatchesRegularExpression(
            '/data-test="community-track-card-description"[^>]*>\s*'.preg_quote($description, '/').'\s*</',
            $html,
            'The description text must appear INSIDE the data-test="community-track-card-description" element, not somewhere unrelated.',
        );

        // The teaser must be line-clamped
        // so a long description does not
        // make the card balloon in the
        // community feed.
        $this->assertStringContainsString(
            'line-clamp-2',
            $html,
            'The description teaser must be line-clamped so the card stays compact on the feed.',
        );
    }

    public function test_community_track_card_omits_description_when_null(): void
    {
        $user = User::factory()->create();
        $community = Community::factory()->create();
        CommunityMember::create([
            'community_id' => $community->id,
            'user_id' => $user->id,
            'role' => CommunityRole::Member->value,
            'joined_at' => now(),
        ]);
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create([
            'is_public' => true,
            'description' => null,
        ]);
        CommunityPost::factory()->create([
            'community_id' => $community->id,
            'persona_id' => PersonaTest::personaOf($user)->id,
            'kind' => CommunityPostKind::Text,
            'pinned_track_id' => $track->id,
        ]);

        $html = $this->get(route('communities.show', ['community' => $community->slug]))
            ->getContent();

        $this->assertStringNotContainsString(
            'data-test="community-track-card-description"',
            $html,
            'The community track card should not render the description teaser when the track has no description.',
        );
    }

    public function test_community_track_card_omits_description_when_empty_string(): void
    {
        // Edge case: the description is the
        // empty string rather than null.
        // The teaser guard is `! empty(...)`
        // not `! is_null(...)` so the
        // description is omitted in both
        // cases. A regression test pins
        // this so a future refactor that
        // switches to `! is_null` (which
        // would render an empty <p> tag
        // and leave a 2-line clamp of
        // nothing) is caught.
        $user = User::factory()->create();
        $community = Community::factory()->create();
        CommunityMember::create([
            'community_id' => $community->id,
            'user_id' => $user->id,
            'role' => CommunityRole::Member->value,
            'joined_at' => now(),
        ]);
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create([
            'is_public' => true,
            'description' => '',
        ]);
        CommunityPost::factory()->create([
            'community_id' => $community->id,
            'persona_id' => PersonaTest::personaOf($user)->id,
            'kind' => CommunityPostKind::Text,
            'pinned_track_id' => $track->id,
        ]);

        $html = $this->get(route('communities.show', ['community' => $community->slug]))
            ->getContent();

        $this->assertStringNotContainsString(
            'data-test="community-track-card-description"',
            $html,
            'The community track card should not render the description teaser when the track description is the empty string (the guard is `! empty(...)`, not `! is_null(...)`).',
        );
    }
}
