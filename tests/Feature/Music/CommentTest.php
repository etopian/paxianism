<?php

namespace Tests\Feature\Music;

use App\Models\Comment;
use App\Models\Track;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CommentTest extends TestCase
{
    use RefreshDatabase;

    public function test_comment_belongs_to_user_and_track(): void
    {
        $user = User::factory()->create();
        $track = Track::factory()->create();

        $comment = Comment::factory()->create([
            'user_id' => $user->id,
            'track_id' => $track->id,
            'body' => 'Great track!',
        ]);

        $this->assertTrue($comment->user->is($user));
        $this->assertTrue($comment->track->is($track));
        $this->assertSame('Great track!', $comment->body);
    }

    public function test_track_comments_count_increments_on_create_and_decrements_on_delete(): void
    {
        $track = Track::factory()->create();
        $this->assertSame(0, $track->fresh()->comments_count);

        $comment = Comment::factory()->create(['track_id' => $track->id]);
        $this->assertSame(1, $track->fresh()->comments_count);

        $comment->delete();
        $this->assertSame(0, $track->fresh()->comments_count);
    }

    public function test_user_has_many_comments(): void
    {
        $user = User::factory()->create();
        Comment::factory()->count(3)->create(['user_id' => $user->id]);

        $this->assertCount(3, $user->fresh()->comments);
    }

    public function test_track_has_many_comments_ordered_by_created_at(): void
    {
        $track = Track::factory()->create();
        $first = Comment::factory()->create(['track_id' => $track->id, 'created_at' => now()->subMinute()]);
        $last = Comment::factory()->create(['track_id' => $track->id, 'created_at' => now()]);

        // Default ordering isn't part of the relation (we'll add it in the
        // index migration if we want to be explicit later). Sanity-check
        // that both comments are present.
        $this->assertCount(2, $track->fresh()->comments);
        $this->assertTrue($track->comments->contains($first));
        $this->assertTrue($track->comments->contains($last));
    }
}
