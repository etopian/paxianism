<?php

declare(strict_types=1);

namespace Tests\Feature\Community;

use App\Models\CommunityComment;
use App\Models\CommunityCommentVote;
use App\Models\CommunityPost;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\PersonaTest;
use Tests\TestCase;

/**
 * Tests for the CommunityComment model: depth
 * computation on save, comments_count /
 * last_activity_at counter maintenance, vote
 * counter cache, and soft-delete via
 * removed_at.
 */
class CommunityCommentModelTest extends TestCase
{
    use RefreshDatabase;

    public function test_top_level_comment_has_depth_one(): void
    {
        $comment = CommunityComment::factory()->create();

        $this->assertSame(1, $comment->depth);
    }

    public function test_reply_to_a_top_level_comment_has_depth_two(): void
    {
        $top = CommunityComment::factory()->create();
        $reply = CommunityComment::factory()->replyTo($top)->create();

        $this->assertSame(2, $reply->depth);
    }

    public function test_deeply_nested_reply_increments_depth_through_chain(): void
    {
        $top = CommunityComment::factory()->create();
        $level2 = CommunityComment::factory()->replyTo($top)->create();
        $level3 = CommunityComment::factory()->replyTo($level2)->create();
        $level4 = CommunityComment::factory()->replyTo($level3)->create();

        $this->assertSame(1, $top->fresh()->depth);
        $this->assertSame(2, $level2->fresh()->depth);
        $this->assertSame(3, $level3->fresh()->depth);
        $this->assertSame(4, $level4->fresh()->depth);
    }

    public function test_creating_a_comment_increments_post_comments_count(): void
    {
        $post = CommunityPost::factory()->create();

        CommunityComment::factory()->create(['post_id' => $post->id]);
        CommunityComment::factory()->create(['post_id' => $post->id]);

        $this->assertSame(2, $post->fresh()->comments_count);
    }

    public function test_creating_a_comment_updates_post_last_activity_at(): void
    {
        $post = CommunityPost::factory()->create([
            'last_activity_at' => now()->subHour(),
        ]);
        $before = $post->last_activity_at;

        CommunityComment::factory()->create(['post_id' => $post->id]);

        $fresh = $post->fresh();
        $this->assertTrue($fresh->last_activity_at->greaterThan($before));
    }

    public function test_upvote_on_comment_increments_score(): void
    {
        $comment = CommunityComment::factory()->create();

        CommunityCommentVote::create([
            'comment_id' => $comment->id,
            'persona_id' => PersonaTest::personaOf(User::factory()->create())->id,
            'value' => 1,
        ]);

        $this->assertSame(1, $comment->fresh()->score);
    }

    public function test_vote_toggle_on_comment_swaps_score(): void
    {
        $comment = CommunityComment::factory()->create();
        $user = User::factory()->create();

        $vote = CommunityCommentVote::create([
            'comment_id' => $comment->id, 'persona_id' => PersonaTest::personaOf($user)->id, 'value' => 1,
        ]);
        $vote->update(['value' => -1]);

        $this->assertSame(-1, $comment->fresh()->score);
    }

    public function test_vote_deletion_on_comment_reverses_score(): void
    {
        $comment = CommunityComment::factory()->create();
        $vote = CommunityCommentVote::create([
            'comment_id' => $comment->id,
            'persona_id' => PersonaTest::personaOf(User::factory()->create())->id,
            'value' => 1,
        ]);
        $vote->delete();

        $this->assertSame(0, $comment->fresh()->score);
    }

    public function test_is_removed_returns_true_when_removed_at_is_set(): void
    {
        $comment = CommunityComment::factory()->create();
        $this->assertFalse($comment->isRemoved());

        $comment->update(['removed_at' => now()]);
        $this->assertTrue($comment->fresh()->isRemoved());
    }

    public function test_visible_scope_excludes_removed_comments(): void
    {
        $visible = CommunityComment::factory()->create();
        $removed = CommunityComment::factory()->removed()->create();

        $ids = CommunityComment::visible()->pluck('id');
        $this->assertContains($visible->id, $ids);
        $this->assertNotContains($removed->id, $ids);
    }

    public function test_user_vote_returns_the_users_value(): void
    {
        $comment = CommunityComment::factory()->create();
        $upvoter = User::factory()->create();
        CommunityCommentVote::create([
            'comment_id' => $comment->id, 'persona_id' => PersonaTest::personaOf($upvoter)->id, 'value' => 1,
        ]);

        $this->assertSame(1, $comment->fresh()->personaVote(PersonaTest::personaOf($upvoter)));
        $this->assertNull($comment->personaVote(PersonaTest::personaOf(User::factory()->create())));
        $this->assertNull($comment->personaVote(null));
    }
}
