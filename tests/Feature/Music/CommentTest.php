<?php

declare(strict_types=1);

namespace Tests\Feature\Music;

use App\Livewire\Actions\PostComment;
use App\Models\Comment;
use App\Models\Track;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\Support\PersonaTest;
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
        $this->assertSame(PersonaTest::personaOf($user)->id, $comment->persona_id);
        $this->assertSame($track->id, $comment->track_id);
        $this->assertSame('Great track!', $comment->body);
        $this->assertNull($comment->timestamp_ms);
        $this->assertSame(1, $track->fresh()->comments_count);
    }

    public function test_post_comment_stores_timestamp_when_provided(): void
    {
        $user = User::factory()->create();
        $track = Track::factory()->create();

        $this->actingAs($user);
        // 2 minutes 42 seconds = 162000ms — a typical "user paused on
        // the chorus" value that the SoundCloud-style comment
        // composer would capture from the global player.
        $comment = (new PostComment)->post($track, '🔥 the chorus', 162_000);

        $this->assertSame(162_000, $comment->fresh()->timestamp_ms);
        $this->assertSame('🔥 the chorus', $comment->body);
    }

    public function test_post_comment_clamps_non_positive_timestamp_to_null(): void
    {
        $user = User::factory()->create();
        $track = Track::factory()->create();

        $this->actingAs($user);

        // Zero, negative — both should be stored as NULL rather than
        // a meaningless "0:00" pill. The wavesurfer briefly reads
        // <0 when first decoding, so a defensive clamp on the action
        // keeps the column clean.
        $zero = (new PostComment)->post($track, 'a', 0);
        $negative = (new PostComment)->post($track, 'b', -50);

        $this->assertNull($zero->fresh()->timestamp_ms);
        $this->assertNull($negative->fresh()->timestamp_ms);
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
