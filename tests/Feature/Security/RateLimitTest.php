<?php

declare(strict_types=1);

namespace Tests\Feature\Security;

use App\Livewire\Actions\PostComment;
use App\Models\Comment;
use App\Models\Track;
use App\Models\User;
use App\Support\Throttle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Tests\Support\PersonaTest;
use Tests\TestCase;

/**
 * Rate limiting of the content-creating actions (checklist §9,
 * audit finding M-2).
 *
 * Livewire actions are not HTTP routes, so the `throttle`
 * middleware never sees them: the limit has to live inside the
 * action. These tests pin that the budget is enforced.
 */
class RateLimitTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_user_cannot_post_more_than_ten_track_comments_a_minute(): void
    {
        $user = User::factory()->create();
        $track = Track::factory()->create(['persona_id' => PersonaTest::personaOf($user)->id]);

        $this->actingAs($user);

        $action = new PostComment;

        for ($i = 0; $i < 10; $i++) {
            $action->post($track, 'comment '.$i);
        }

        $this->assertSame(10, Comment::query()->count());

        $this->expectException(ValidationException::class);

        try {
            $action->post($track, 'comment 11');
        } finally {
            // The 11th comment must not have been written.
            $this->assertSame(10, Comment::query()->count());
        }
    }

    public function test_the_rate_limit_is_per_user(): void
    {
        $first = User::factory()->create();
        $second = User::factory()->create();
        $track = Track::factory()->create(['persona_id' => PersonaTest::personaOf($first)->id]);

        $action = new PostComment;

        $this->actingAs($first);

        for ($i = 0; $i < 10; $i++) {
            $action->post($track, 'comment '.$i);
        }

        // A different user has their own budget.
        $this->actingAs($second);
        $action->post($track, 'another user comment');

        $this->assertSame(11, Comment::query()->count());
    }

    public function test_the_throttle_helper_refuses_over_the_limit(): void
    {
        $key = 'test-bucket';

        for ($i = 0; $i < 3; $i++) {
            Throttle::hit($key, 3, 60);
        }

        $this->expectException(ValidationException::class);

        Throttle::hit($key, 3, 60);
    }

    public function test_the_throttle_bucket_is_released_when_the_window_passes(): void
    {
        $key = 'expiring-bucket';

        Throttle::hit($key, 1, 1);

        // Simulate the window having passed.
        RateLimiter::clear($key);

        Throttle::hit($key, 1, 1);

        $this->assertTrue(true, 'No exception thrown after the window was cleared.');
    }
}
