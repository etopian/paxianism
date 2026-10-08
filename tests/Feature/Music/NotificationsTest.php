<?php

declare(strict_types=1);

namespace Tests\Feature\Music;

use App\Livewire\Notifications\Index as NotificationsIndex;
use App\Models\Comment;
use App\Models\Follow;
use App\Models\Like;
use App\Models\Repost;
use App\Models\Track;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class NotificationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_notifications_page_requires_auth(): void
    {
        $this->get(route('notifications.index'))->assertRedirect(route('login'));
    }

    public function test_notifications_page_renders_for_authed_user(): void
    {
        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(NotificationsIndex::class)
            ->assertOk();
    }

    public function test_liking_a_track_notifies_its_owner(): void
    {
        $owner = User::factory()->create();
        $actor = User::factory()->create();
        $track = Track::factory()->for($owner)->create();

        Like::create(['user_id' => $actor->id, 'track_id' => $track->id]);

        $this->assertSame(1, $owner->notifications()->count());
        $this->assertSame('track_liked', $owner->notifications()->first()->data['type']);
    }

    public function test_self_like_does_not_notify(): void
    {
        $owner = User::factory()->create();
        $track = Track::factory()->for($owner)->create();

        Like::create(['user_id' => $owner->id, 'track_id' => $track->id]);

        $this->assertSame(0, $owner->notifications()->count());
    }

    public function test_following_a_user_notifies_them(): void
    {
        $alice = User::factory()->create();
        $bob = User::factory()->create();

        Follow::create(['follower_id' => $alice->id, 'followed_id' => $bob->id]);

        $this->assertSame(1, $bob->notifications()->count());
        $this->assertSame('user_followed', $bob->notifications()->first()->data['type']);
    }

    public function test_commenting_on_track_notifies_owner(): void
    {
        $owner = User::factory()->create();
        $actor = User::factory()->create();
        $track = Track::factory()->for($owner)->create();

        Comment::create([
            'user_id' => $actor->id,
            'track_id' => $track->id,
            'body' => 'Lovely track',
        ]);

        $this->assertSame(1, $owner->notifications()->count());
        $notification = $owner->notifications()->first();
        $this->assertSame('track_commented', $notification->data['type']);
        $this->assertSame('Lovely track', $notification->data['comment_excerpt']);
    }

    public function test_self_comment_does_not_notify(): void
    {
        $owner = User::factory()->create();
        $track = Track::factory()->for($owner)->create();

        Comment::create([
            'user_id' => $owner->id,
            'track_id' => $track->id,
            'body' => 'Self note',
        ]);

        $this->assertSame(0, $owner->notifications()->count());
    }

    public function test_reposting_track_notifies_owner(): void
    {
        $owner = User::factory()->create();
        $actor = User::factory()->create();
        $track = Track::factory()->for($owner)->create();

        Repost::create(['user_id' => $actor->id, 'track_id' => $track->id]);

        $this->assertSame(1, $owner->notifications()->count());
        $this->assertSame('track_reposted', $owner->notifications()->first()->data['type']);
    }

    public function test_unread_count_is_visible(): void
    {
        $owner = User::factory()->create();
        $actor = User::factory()->create();
        $track = Track::factory()->for($owner)->create();

        Like::create(['user_id' => $actor->id, 'track_id' => $track->id]);
        Like::create(['user_id' => User::factory()->create()->id, 'track_id' => $track->id]);

        $this->assertSame(2, $owner->unreadNotifications()->count());
    }

    public function test_mark_all_read_clears_unread(): void
    {
        $owner = User::factory()->create();
        $actor = User::factory()->create();
        $track = Track::factory()->for($owner)->create();
        Like::create(['user_id' => $actor->id, 'track_id' => $track->id]);

        $this->assertSame(1, $owner->unreadNotifications()->count());

        Livewire::actingAs($owner)
            ->test(NotificationsIndex::class)
            ->call('markAllRead')
            ->assertHasNoErrors();

        $this->assertSame(0, $owner->fresh()->unreadNotifications()->count());
    }

    public function test_mark_individual_notification_as_read(): void
    {
        $owner = User::factory()->create();
        $actor = User::factory()->create();
        $track = Track::factory()->for($owner)->create();
        Like::create(['user_id' => $actor->id, 'track_id' => $track->id]);

        $notificationId = $owner->notifications()->first()->id;

        Livewire::actingAs($owner)
            ->test(NotificationsIndex::class)
            ->call('markAsRead', $notificationId);

        $this->assertNotNull($owner->notifications()->find($notificationId)->read_at);
    }

    public function test_notifications_route_returns_200_for_authed(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('notifications.index'))
            ->assertOk();
    }

    public function test_bell_badge_in_layout_for_unread(): void
    {
        $owner = User::factory()->create();
        $actor = User::factory()->create();
        $track = Track::factory()->for($owner)->create();
        Like::create(['user_id' => $actor->id, 'track_id' => $track->id]);

        $response = $this->actingAs($owner)->get(route('stream.index'));
        $response->assertOk();
        $response->assertSee('notifications-unread-badge', false);
    }
}
