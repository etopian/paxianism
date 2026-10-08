<?php

declare(strict_types=1);

namespace Tests\Feature\Music;

use App\Livewire\Actions\PostComment;
use App\Models\Comment;
use App\Models\Track;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CommentTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_post_a_comment(): void
    {
        $user = User::factory()->create();
        $track = Track::factory()->create();

        $this->actingAs($user);
        $comment = (new PostComment)->post($track, 'Great track!');

        $this->assertInstanceOf(Comment::class, $comment);
        $this->assertSame($user->id, $comment->user_id);
        $this->assertSame($track->id, $comment->track_id);
        $this->assertSame('Great track!', $comment->body);
        $this->assertSame(1, $track->fresh()->comments_count);
    }

    public function test_comment_body_is_required(): void
    {
        $user = User::factory()->create();
        $track = Track::factory()->create();

        $this->actingAs($user);

        $this->expectException(ValidationException::class);
        (new PostComment)->post($track, '');
    }

    public function test_comment_body_is_truncated_at_max_length(): void
    {
        $user = User::factory()->create();
        $track = Track::factory()->create();

        $this->actingAs($user);

        $this->expectException(ValidationException::class);
        (new PostComment)->post($track, str_repeat('a', 2001));
    }

    public function test_guest_cannot_comment(): void
    {
        $track = Track::factory()->create();

        $this->expectException(ValidationException::class);
        (new PostComment)->post($track, 'hi');
    }
}
