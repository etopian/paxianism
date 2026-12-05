<?php

declare(strict_types=1);

namespace Tests\Feature\Community;

use App\Livewire\Communities\Actions\PostComment;
use App\Livewire\Communities\Posts\Show as CommunityPostShow;
use App\Models\Community;
use App\Models\CommunityBan;
use App\Models\CommunityComment;
use App\Models\CommunityPost;
use App\Models\User;
use App\Notifications\CommunityCommentReplied;
use App\Notifications\CommunityPostCommented;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Support\PersonaTest;
use Tests\TestCase;

/**
 * Tests for the comment composer / thread.
 * Pins the per-action validation rules
 * (length, max depth, locked thread,
 * banned user, allow_comments = false),
 * the notifications (post author +
 * parent comment author), and the
 * counter cache invariants.
 */
class CommunityCommentsTest extends TestCase
{
    use RefreshDatabase;

    public function test_post_a_top_level_comment(): void
    {
        $post = CommunityPost::factory()->create();
        $user = User::factory()->create();
        $this->actingAs($user);

        $comment = (new PostComment)->execute($post, 'Hello world!');

        $this->assertDatabaseHas('community_comments', [
            'id' => $comment->id,
            'post_id' => $post->id,
            'persona_id' => PersonaTest::personaOf($user)->id,
            'parent_id' => null,
            'body' => 'Hello world!',
            'depth' => 1,
        ]);
        $this->assertSame(1, $post->fresh()->comments_count);
    }

    public function test_post_a_reply(): void
    {
        $post = CommunityPost::factory()->create();
        $user = User::factory()->create();
        $this->actingAs($user);
        $parent = CommunityComment::factory()->create(['post_id' => $post->id]);

        $reply = (new PostComment)->execute($post, 'A reply', $parent->id);

        $this->assertSame($parent->id, $reply->parent_id);
        $this->assertSame(2, $reply->depth);
    }

    public function test_guest_cannot_comment(): void
    {
        $post = CommunityPost::factory()->create();

        $this->expectException(ValidationException::class);
        (new PostComment)->execute($post, 'hi');
    }

    public function test_banned_user_cannot_comment(): void
    {
        $post = CommunityPost::factory()->create();
        $user = User::factory()->create();
        CommunityBan::create([
            'community_id' => $post->community_id, 'user_id' => $user->id,
            'banned_by' => $post->community->owner_id, 'reason' => 'spam',
        ]);
        $this->actingAs($user);

        $this->expectException(ValidationException::class);
        (new PostComment)->execute($post, 'hi');
    }

    public function test_locked_thread_rejects_new_comments(): void
    {
        $post = CommunityPost::factory()->locked()->create();
        $user = User::factory()->create();
        $this->actingAs($user);

        $this->expectException(ValidationException::class);
        (new PostComment)->execute($post, 'hi');
    }

    public function test_community_with_comments_disabled_rejects(): void
    {
        $community = Community::factory()->withSettings(['allow_comments' => false])->create();
        $post = CommunityPost::factory()->create(['community_id' => $community->id]);
        $user = User::factory()->create();
        $this->actingAs($user);

        $this->expectException(ValidationException::class);
        (new PostComment)->execute($post, 'hi');
    }

    public function test_empty_body_rejected(): void
    {
        $post = CommunityPost::factory()->create();
        $user = User::factory()->create();
        $this->actingAs($user);

        $this->expectException(ValidationException::class);
        (new PostComment)->execute($post, '   ');
    }

    public function test_body_too_long_rejected(): void
    {
        $post = CommunityPost::factory()->create();
        $user = User::factory()->create();
        $this->actingAs($user);

        $this->expectException(ValidationException::class);
        (new PostComment)->execute($post, str_repeat('a', 2001));
    }

    public function test_max_depth_enforced(): void
    {
        $community = Community::factory()->withSettings(['comment_max_depth' => 2])->create();
        $post = CommunityPost::factory()->create(['community_id' => $community->id]);
        $user = User::factory()->create();
        $this->actingAs($user);

        $level1 = CommunityComment::factory()->create(['post_id' => $post->id, 'depth' => 1]);
        $level2 = (new PostComment)->execute($post, 'Level 2', $level1->id);
        $this->assertSame(2, $level2->depth);

        // A reply to a depth-2 comment is
        // rejected (max is 2).
        $this->expectException(ValidationException::class);
        (new PostComment)->execute($post, 'Level 3', $level2->id);
    }

    public function test_post_author_gets_a_post_commented_notification(): void
    {
        $post = CommunityPost::factory()->create();
        $commenter = User::factory()->create();
        $this->actingAs($commenter);

        (new PostComment)->execute($post, 'hi');

        $this->assertDatabaseCount('notifications', 1);
        $this->assertSame(CommunityPostCommented::class, $post->persona->owner()->notifications()->first()->type);
    }

    public function test_self_comment_does_not_notify_self(): void
    {
        $post = CommunityPost::factory()->create();
        $this->actingAs($post->persona->owner());

        (new PostComment)->execute($post, 'self comment');

        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_reply_notifies_parent_comment_author(): void
    {
        $post = CommunityPost::factory()->create();
        $parentAuthor = User::factory()->create();
        $replier = User::factory()->create();
        $parent = CommunityComment::factory()->create([
            'post_id' => $post->id, 'persona_id' => PersonaTest::personaOf($parentAuthor)->id,
        ]);
        $this->actingAs($replier);

        (new PostComment)->execute($post, 'A reply', $parent->id);

        // The post author (different from
        // the parent author) gets the
        // post-commented notification, AND
        // the parent author gets the
        // reply notification -- two in
        // total, one for each.
        $this->assertDatabaseCount('notifications', 2);

        $this->assertSame(CommunityCommentReplied::class, $parentAuthor->notifications()->first()->type);
        $this->assertSame(CommunityPostCommented::class, $post->persona->owner()->notifications()->first()->type);
    }

    public function test_post_show_page_renders_comments(): void
    {
        $post = CommunityPost::factory()->create(['title' => 'Hello post']);
        CommunityComment::factory()->create(['post_id' => $post->id, 'body' => 'First comment']);

        Livewire::test(CommunityPostShow::class, ['community' => $post->community, 'post' => $post])
            ->assertSee('Hello post')
            ->assertSee('First comment');
    }

    public function test_post_show_page_post_comment_increments_count(): void
    {
        $post = CommunityPost::factory()->create();
        $user = User::factory()->create();
        $this->actingAs($user);

        Livewire::test(CommunityPostShow::class, ['community' => $post->community, 'post' => $post])
            ->set('newCommentBody', 'A new comment')
            ->call('postComment')
            ->assertHasNoErrors();

        $this->assertSame(1, $post->fresh()->comments_count);
    }
}
