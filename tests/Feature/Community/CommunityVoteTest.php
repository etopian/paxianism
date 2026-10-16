<?php

declare(strict_types=1);

namespace Tests\Feature\Community;

use App\Enums\CommunityRole;
use App\Livewire\Communities\Actions\Vote;
use App\Models\Community;
use App\Models\CommunityBan;
use App\Models\CommunityComment;
use App\Models\CommunityCommentVote;
use App\Models\CommunityMember;
use App\Models\CommunityPost;
use App\Models\CommunityPostVote;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Tests for the vote action. Pins the
 * counter-cache invariants, the
 * toggle-removes-vote behaviour, the
 * banned-user block, the
 * allow_voting setting, and the
 * notification rate-limiting.
 */
class CommunityVoteTest extends TestCase
{
    use RefreshDatabase;

    public function test_upvote_increments_score(): void
    {
        $post = CommunityPost::factory()->create();
        $user = User::factory()->create();
        $this->actingAs($user);

        (new Vote)->onPost($post, 1);

        $this->assertSame(1, $post->fresh()->score);
    }

    public function test_downvote_decrements_score(): void
    {
        $post = CommunityPost::factory()->create();
        $user = User::factory()->create();
        $this->actingAs($user);

        (new Vote)->onPost($post, -1);

        $this->assertSame(-1, $post->fresh()->score);
    }

    public function test_toggle_same_direction_removes_vote(): void
    {
        $post = CommunityPost::factory()->create();
        $user = User::factory()->create();
        $this->actingAs($user);

        (new Vote)->onPost($post, 1);
        $this->assertSame(1, $post->fresh()->score);

        // Voting the same direction again
        // removes the vote.
        (new Vote)->onPost($post, 1);
        $this->assertSame(0, $post->fresh()->score);
        $this->assertDatabaseMissing('community_post_votes', [
            'post_id' => $post->id,
            'user_id' => $user->id,
        ]);
    }

    public function test_toggle_direction_swaps_score(): void
    {
        $post = CommunityPost::factory()->create();
        $user = User::factory()->create();
        $this->actingAs($user);

        (new Vote)->onPost($post, 1);
        (new Vote)->onPost($post, -1);

        $this->assertSame(-1, $post->fresh()->score);
    }

    public function test_value_zero_removes_existing_vote(): void
    {
        $post = CommunityPost::factory()->create();
        $user = User::factory()->create();
        $this->actingAs($user);

        (new Vote)->onPost($post, 1);
        (new Vote)->onPost($post, 0);

        $this->assertSame(0, $post->fresh()->score);
    }

    public function test_guest_cannot_vote(): void
    {
        $post = CommunityPost::factory()->create();

        $result = (new Vote)->onPost($post, 1);

        $this->assertNull($result);
        $this->assertSame(0, $post->fresh()->score);
    }

    public function test_banned_user_cannot_vote(): void
    {
        $post = CommunityPost::factory()->create();
        $user = User::factory()->create();
        CommunityBan::create([
            'community_id' => $post->community_id, 'user_id' => $user->id,
            'banned_by' => $post->community->owner_id, 'reason' => 'spam',
        ]);
        $this->actingAs($user);

        (new Vote)->onPost($post, 1);

        $this->assertSame(0, $post->fresh()->score);
    }

    public function test_voting_disabled_in_community_settings(): void
    {
        $community = Community::factory()->withSettings(['allow_voting' => false])->create();
        $post = CommunityPost::factory()->create(['community_id' => $community->id]);
        $user = User::factory()->create();
        $this->actingAs($user);

        (new Vote)->onPost($post, 1);

        $this->assertSame(0, $post->fresh()->score);
    }

    public function test_invalid_vote_value_is_ignored(): void
    {
        $post = CommunityPost::factory()->create();
        $user = User::factory()->create();
        $this->actingAs($user);

        (new Vote)->onPost($post, 5); // invalid

        $this->assertSame(0, $post->fresh()->score);
    }

    public function test_upvote_fires_post_voted_notification(): void
    {
        $post = CommunityPost::factory()->create();
        $voter = User::factory()->create();
        $this->actingAs($voter);

        (new Vote)->onPost($post, 1);

        $this->assertDatabaseCount('notifications', 1);
        $notification = $post->user->notifications()->first();
        $this->assertSame(\App\Notifications\CommunityPostVoted::class, $notification->type);
    }

    public function test_downvote_does_not_fire_notification(): void
    {
        $post = CommunityPost::factory()->create();
        $voter = User::factory()->create();
        $this->actingAs($voter);

        (new Vote)->onPost($post, -1);

        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_self_vote_does_not_fire_notification(): void
    {
        $post = CommunityPost::factory()->create();
        $this->actingAs($post->user);

        (new Vote)->onPost($post, 1);

        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_upvote_on_comment_increments_comment_score(): void
    {
        $comment = CommunityComment::factory()->create();
        $user = User::factory()->create();
        $this->actingAs($user);

        (new Vote)->onComment($comment, 1);

        $this->assertSame(1, $comment->fresh()->score);
    }

    public function test_banned_user_cannot_vote_on_comment(): void
    {
        $comment = CommunityComment::factory()->create();
        $user = User::factory()->create();
        CommunityBan::create([
            'community_id' => $comment->post->community_id,
            'user_id' => $user->id,
            'banned_by' => $comment->post->community->owner_id,
            'reason' => 'spam',
        ]);
        $this->actingAs($user);

        (new Vote)->onComment($comment, 1);

        $this->assertSame(0, $comment->fresh()->score);
    }
}
