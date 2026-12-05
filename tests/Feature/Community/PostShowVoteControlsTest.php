<?php

declare(strict_types=1);

namespace Tests\Feature\Community;

use App\Enums\CommunityPostKind;
use App\Enums\CommunityRole;
use App\Livewire\Communities\Posts\Show;
use App\Models\Community;
use App\Models\CommunityMember;
use App\Models\CommunityPost;
use App\Models\CommunityPostVote;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\PersonaTest;
use Tests\TestCase;

/**
 * Tests for the up / down vote controls
 * on the single community post page
 * (`/c/{slug}/post/{id}`).
 *
 * The feed card already has vote
 * buttons; this test pins the
 * post-page equivalent so a future
 * refactor can't accidentally remove
 * them.
 *
 * Behaviour pinned here:
 *  - authed viewers see both arrows
 *    and the current score
 *  - the arrow whose direction matches
 *    the viewer's stored vote is
 *    highlighted (rose for upvote,
 *    blue for downvote)
 *  - guests see the score but no
 *    vote buttons
 *  - clicking the upvote button calls
 *    `vote(1)` on the Livewire
 *    component, which delegates to
 *    `Vote::onPost()` and updates the
 *    score + the viewer's vote
 *  - the post page still renders
 *    correctly after a vote (no
 *    broken @class directives, etc.)
 */
class PostShowVoteControlsTest extends TestCase
{
    use RefreshDatabase;

    public function test_post_show_page_renders_upvote_downvote_and_score_for_authed_viewer(): void
    {
        $user = User::factory()->create();
        $community = Community::factory()->create();
        CommunityMember::create([
            'community_id' => $community->id,
            'user_id' => $user->id,
            'role' => CommunityRole::Member->value,
            'joined_at' => now(),
        ]);
        $post = CommunityPost::factory()->create([
            'community_id' => $community->id,
            'persona_id' => PersonaTest::personaOf($user)->id,
            'kind' => CommunityPostKind::Text,
            'title' => 'Vote on me',
            'score' => 3,
        ]);

        $html = $this->actingAs($user)
            ->get(route('community_posts.show', [
                'community' => $community->slug,
                'post' => $post->id,
            ]))->getContent();

        $this->assertStringContainsString('data-test="community-post-show-vote-controls"', $html);
        $this->assertStringContainsString('data-test="community-post-show-upvote"', $html);
        $this->assertStringContainsString('data-test="community-post-show-downvote"', $html);
        $this->assertStringContainsString('data-test="community-post-show-score"', $html);
        $this->assertStringContainsString('>3<', $html, 'The current score should be displayed between the arrows.');
    }

    public function test_post_show_page_does_not_render_vote_buttons_for_guests_but_still_shows_score(): void
    {
        $community = Community::factory()->create();
        $post = CommunityPost::factory()->create([
            'community_id' => $community->id,
            'score' => 7,
        ]);

        $html = $this->get(route('community_posts.show', [
            'community' => $community->slug,
            'post' => $post->id,
        ]))->getContent();

        $this->assertStringContainsString('data-test="community-post-show-vote-controls"', $html);
        $this->assertStringNotContainsString('data-test="community-post-show-upvote"', $html);
        $this->assertStringNotContainsString('data-test="community-post-show-downvote"', $html);
        $this->assertStringContainsString('>7<', $html);
    }

    public function test_upvote_button_is_highlighted_when_viewer_has_upvoted(): void
    {
        $user = User::factory()->create();
        $community = Community::factory()->create();
        $post = CommunityPost::factory()->create([
            'community_id' => $community->id,
            'persona_id' => PersonaTest::personaOf($user)->id,
        ]);
        // Plant a +1 vote for the viewer so the arrow should highlight.
        CommunityPostVote::create([
            'post_id' => $post->id,
            'persona_id' => PersonaTest::personaOf($user)->id,
            'value' => 1,
        ]);

        $html = $this->actingAs($user)
            ->get(route('community_posts.show', [
                'community' => $community->slug,
                'post' => $post->id,
            ]))->getContent();

        // Blade puts the `class` attribute BEFORE
        // `data-test`, so a strict
        // `data-test` -> `text-rose-500` regex
        // misses. Match the whole <button>
        // element that has BOTH markers in
        // any order.
        $this->assertMatchesRegularExpression(
            '/<button[^>]*data-test="community-post-show-upvote"[^>]*>.*?<\/button>/s',
            $html,
            'The upvote button should be present in the markup.',
        );
        $this->assertMatchesRegularExpression(
            '/<button[^>]*class="[^"]*text-rose-500[^"]*"[^>]*data-test="community-post-show-upvote"[^>]*>/s',
            $html,
            'The upvote button should be highlighted rose when the viewer has upvoted.',
        );
        $this->assertDoesNotMatchRegularExpression(
            '/<button[^>]*class="[^"]*text-blue-500[^"]*"[^>]*data-test="community-post-show-downvote"[^>]*>/s',
            $html,
            'The downvote button should not be highlighted when the viewer has upvoted.',
        );
    }

    public function test_downvote_button_is_highlighted_when_viewer_has_downvoted(): void
    {
        $user = User::factory()->create();
        $community = Community::factory()->create();
        $post = CommunityPost::factory()->create([
            'community_id' => $community->id,
            'persona_id' => PersonaTest::personaOf($user)->id,
        ]);
        CommunityPostVote::create([
            'post_id' => $post->id,
            'persona_id' => PersonaTest::personaOf($user)->id,
            'value' => -1,
        ]);

        $html = $this->actingAs($user)
            ->get(route('community_posts.show', [
                'community' => $community->slug,
                'post' => $post->id,
            ]))->getContent();

        $this->assertMatchesRegularExpression(
            '/<button[^>]*class="[^"]*text-blue-500[^"]*"[^>]*data-test="community-post-show-downvote"[^>]*>/s',
            $html,
            'The downvote button should be highlighted blue when the viewer has downvoted.',
        );
        $this->assertDoesNotMatchRegularExpression(
            '/<button[^>]*class="[^"]*text-rose-500[^"]*"[^>]*data-test="community-post-show-upvote"[^>]*>/s',
            $html,
            'The upvote button should not be highlighted when the viewer has downvoted.',
        );
    }

    public function test_neither_arrow_is_highlighted_when_viewer_has_not_voted(): void
    {
        $user = User::factory()->create();
        $community = Community::factory()->create();
        $post = CommunityPost::factory()->create([
            'community_id' => $community->id,
            'persona_id' => PersonaTest::personaOf($user)->id,
        ]);

        $html = $this->actingAs($user)
            ->get(route('community_posts.show', [
                'community' => $community->slug,
                'post' => $post->id,
            ]))->getContent();

        $this->assertDoesNotMatchRegularExpression(
            '/<button[^>]*class="[^"]*text-rose-500[^"]*"[^>]*data-test="community-post-show-upvote"[^>]*>/s',
            $html,
            'The upvote button should not be highlighted when the viewer has not voted.',
        );
        $this->assertDoesNotMatchRegularExpression(
            '/<button[^>]*class="[^"]*text-blue-500[^"]*"[^>]*data-test="community-post-show-downvote"[^>]*>/s',
            $html,
            'The downvote button should not be highlighted when the viewer has not voted.',
        );
    }

    public function test_clicking_upvote_button_increments_score_and_persists_vote(): void
    {
        $user = User::factory()->create();
        $community = Community::factory()->create();
        $post = CommunityPost::factory()->create([
            'community_id' => $community->id,
            'persona_id' => PersonaTest::personaOf($user)->id,
            'score' => 0,
        ]);

        Livewire::actingAs($user)
            ->test(Show::class, [
                'community' => $community,
                'post' => $post,
            ])
            ->call('vote', 1);

        $fresh = $post->fresh();
        $this->assertSame(1, $fresh->score);
        $this->assertSame(1, $fresh->votes()->where('persona_id', PersonaTest::personaOf($user)->id)->first()->value);
    }

    public function test_clicking_downvote_button_decrements_score_and_persists_vote(): void
    {
        $user = User::factory()->create();
        $community = Community::factory()->create();
        $post = CommunityPost::factory()->create([
            'community_id' => $community->id,
            'persona_id' => PersonaTest::personaOf($user)->id,
            'score' => 0,
        ]);

        Livewire::actingAs($user)
            ->test(Show::class, [
                'community' => $community,
                'post' => $post,
            ])
            ->call('vote', -1);

        $fresh = $post->fresh();
        $this->assertSame(-1, $fresh->score);
        $this->assertSame(-1, $fresh->votes()->where('persona_id', PersonaTest::personaOf($user)->id)->first()->value);
    }

    public function test_vote_action_is_a_no_op_for_guests_and_redirects_to_login(): void
    {
        $community = Community::factory()->create();
        $post = CommunityPost::factory()->create([
            'community_id' => $community->id,
            'score' => 0,
        ]);

        Livewire::test(Show::class, [
            'community' => $community,
            'post' => $post,
        ])
            ->call('vote', 1)
            ->assertRedirect(route('login'));

        $this->assertSame(0, $post->fresh()->score);
    }
}
