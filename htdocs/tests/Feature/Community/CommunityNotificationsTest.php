<?php

declare(strict_types=1);

namespace Tests\Feature\Community;

use App\Livewire\Communities\Actions\ModAction;
use App\Livewire\Communities\Actions\PostComment;
use App\Livewire\Communities\Actions\Vote;
use App\Livewire\Notifications\Index as NotificationsIndex;
use App\Models\Community;
use App\Models\CommunityPost;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\PersonaTest;
use Tests\TestCase;

/**
 * Tests for the community notification
 * types and their rendering in the
 * notifications index page. Pins the
 * payload shape, the rate-limiting on
 * vote notifications, and the
 * notifications page rendering for
 * each new type.
 */
class CommunityNotificationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_post_commented_fires_a_notification(): void
    {
        $post = CommunityPost::factory()->create();
        $commenter = User::factory()->create();
        $this->actingAs($commenter);

        (new PostComment)->execute($post, 'hi');

        $notification = $post->persona->owner()->notifications()->first();
        $this->assertNotNull($notification);
        $this->assertSame('community_post_commented', $notification->data['type']);
        $this->assertSame(PersonaTest::personaOf($commenter)->id, $notification->data['commenter_persona_id']);
    }

    public function test_post_voted_fires_a_notification(): void
    {
        $post = CommunityPost::factory()->create();
        $voter = User::factory()->create();
        $this->actingAs($voter);

        (new Vote)->onPost($post, 1);

        $this->assertSame(1, $post->persona->owner()->notifications()->count());
    }

    public function test_vote_notification_is_rate_limited_per_voter_per_post_per_24h(): void
    {
        $post = CommunityPost::factory()->create();
        $voter = User::factory()->create();
        $this->actingAs($voter);

        (new Vote)->onPost($post, 1);
        (new Vote)->onPost($post, -1);
        (new Vote)->onPost($post, 1);

        // Only the first vote
        // (which was an upvote) should
        // have fired a notification.
        // Subsequent changes and
        // re-votes within 24h are
        // silent.
        $this->assertSame(1, $post->persona->owner()->notifications()->count());
    }

    public function test_downvote_does_not_fire_a_notification(): void
    {
        $post = CommunityPost::factory()->create();
        $voter = User::factory()->create();
        $this->actingAs($voter);

        (new Vote)->onPost($post, -1);

        $this->assertSame(0, $post->persona->owner()->notifications()->count());
    }

    public function test_self_vote_does_not_fire_a_notification(): void
    {
        $post = CommunityPost::factory()->create();
        $this->actingAs($post->persona->owner());

        (new Vote)->onPost($post, 1);

        $this->assertSame(0, $post->persona->owner()->notifications()->count());
    }

    public function test_notifications_index_renders_community_post_commented(): void
    {
        $post = CommunityPost::factory()->create(['title' => 'My post']);
        $commenter = User::factory()->create(['username' => 'alice']);
        $this->actingAs($commenter);
        (new PostComment)->execute($post, 'A comment');

        // Now act as the post author
        // to see the notification.
        $this->actingAs($post->persona->owner());

        // The notification actor is the commenter's PERSONA --
        // its name mirrors the account name at registration.
        Livewire::test(NotificationsIndex::class)
            ->assertSee(PersonaTest::personaOf($commenter)->name)
            ->assertSee('c/'.$post->community->slug);
    }

    public function test_notifications_index_renders_community_post_voted(): void
    {
        $post = CommunityPost::factory()->create();
        $voter = User::factory()->create(['username' => 'bob']);
        $this->actingAs($voter);
        (new Vote)->onPost($post, 1);

        $this->actingAs($post->persona->owner());

        Livewire::test(NotificationsIndex::class)
            ->assertSee(PersonaTest::personaOf($voter)->name)
            ->assertSee('upvoted your post');
    }

    public function test_notifications_index_renders_community_banned(): void
    {
        $community = Community::factory()->create();
        $target = User::factory()->create();
        $this->actingAs($community->owner);

        ModAction::class;
        (new ModAction)->banUser(
            $community, $target, 'spam'
        );

        $this->actingAs($target);

        Livewire::test(NotificationsIndex::class)
            ->assertSee('You were banned from')
            ->assertSee('c/'.$community->slug)
            ->assertSee('spam');
    }
}
