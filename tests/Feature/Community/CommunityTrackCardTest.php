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
        $track = Track::factory()->for($user)->create([
            'is_public' => true,
            'title' => 'Pinned track',
        ]);
        CommunityPost::factory()->create([
            'community_id' => $community->id,
            'user_id' => $user->id,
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
            'user_id' => $user->id,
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
        $track = Track::factory()->for($user)->create([
            'is_public' => true,
            'title' => 'Featured track',
            'duration_ms' => 183000,
        ]);
        $post = CommunityPost::factory()->create([
            'community_id' => $community->id,
            'user_id' => $user->id,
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
        $track = Track::factory()->for($user)->create(['is_public' => true]);
        CommunityPost::factory()->create([
            'community_id' => $community->id,
            'user_id' => $user->id,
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
}
