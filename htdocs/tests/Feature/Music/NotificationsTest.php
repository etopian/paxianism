<?php

declare(strict_types=1);

namespace Tests\Feature\Music;

use App\Livewire\Notifications\Bell as NotificationsBell;
use App\Livewire\Notifications\Index as NotificationsIndex;
use App\Models\Comment;
use App\Models\Follow;
use App\Models\Like;
use App\Models\Repost;
use App\Models\Track;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\PersonaTest;
use Tests\TestCase;

class NotificationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_notifications_bell_shows_the_unread_count(): void
    {
        $owner = User::factory()->create();
        $actor = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($owner))->create();
        Like::create(['persona_id' => PersonaTest::personaOf($actor)->id, 'track_id' => $track->id]);

        Livewire::actingAs($owner)
            ->test(NotificationsBell::class)
            ->assertSet('unread', 1)
            ->assertSeeHtml('data-test="notifications-unread-badge"')
            ->assertSeeHtml('data-test="notifications-bell"');
    }

    public function test_the_notifications_bell_has_no_badge_without_unread_notifications(): void
    {
        $owner = User::factory()->create();

        Livewire::actingAs($owner)
            ->test(NotificationsBell::class)
            ->assertSet('unread', 0)
            ->assertDontSeeHtml('data-test="notifications-unread-badge"');
    }

    public function test_the_notifications_bell_requires_authentication(): void
    {
        Livewire::test(NotificationsBell::class)->assertForbidden();
    }

    public function test_the_notifications_bell_dropdown_lists_the_recent_notifications(): void
    {
        $owner = User::factory()->create();
        $actor = User::factory()->create(['name' => 'Ada Lovelace']);
        $track = Track::factory()->for(PersonaTest::personaOf($owner))->create(['title' => 'Midnight Drive']);
        Like::create(['persona_id' => PersonaTest::personaOf($actor)->id, 'track_id' => $track->id]);

        $html = Livewire::actingAs($owner)
            ->test(NotificationsBell::class)
            ->html();

        $this->assertStringContainsString('data-test="notifications-dropdown"', $html);
        $this->assertStringContainsString('data-test="notifications-dropdown-list"', $html);
        $this->assertStringContainsString('Ada Lovelace', $html);
        $this->assertStringContainsString('liked your track', $html);

        // And a link to the notifications page.
        $this->assertStringContainsString(
            route('notifications.index'),
            $html,
            'The dropdown must link to the notifications page.',
        );
        $this->assertStringContainsString('data-test="notifications-dropdown-view-all"', $html);
    }

    public function test_the_notifications_bell_dropdown_shows_an_empty_state(): void
    {
        $owner = User::factory()->create();

        $html = Livewire::actingAs($owner)
            ->test(NotificationsBell::class)
            ->html();

        $this->assertStringContainsString('data-test="notifications-dropdown-empty"', $html);
    }

    public function test_the_notifications_bell_poll_picks_up_a_new_notification(): void
    {
        $owner = User::factory()->create();
        $actor = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($owner))->create();

        $component = Livewire::actingAs($owner)->test(NotificationsBell::class);
        $component->assertSet('unread', 0);

        // A notification arrives while the user is on another page.
        // (A like notifies the track owner, so the count goes up
        // without the user doing anything.)
        Like::create(['persona_id' => PersonaTest::personaOf($actor)->id, 'track_id' => $track->id]);

        $component->call('refreshUnread')
            ->assertSet('unread', 1)
            ->assertSeeHtml('data-test="notifications-unread-badge"');
    }

    public function test_the_notifications_bell_can_mark_notifications_as_read(): void
    {
        $owner = User::factory()->create();
        $actor = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($owner))->create();
        Like::create(['persona_id' => PersonaTest::personaOf($actor)->id, 'track_id' => $track->id]);

        $notification = $owner->notifications()->firstOrFail();

        $component = Livewire::actingAs($owner)->test(NotificationsBell::class);
        $component->assertSet('unread', 1);

        $component->call('markAsRead', $notification->id)->assertSet('unread', 0);

        $this->assertNotNull($owner->notifications()->find($notification->id)->read_at);
    }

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
        $track = Track::factory()->for(PersonaTest::personaOf($owner))->create();

        Like::create(['persona_id' => PersonaTest::personaOf($actor)->id, 'track_id' => $track->id]);

        $this->assertSame(1, $owner->notifications()->count());
        $this->assertSame('track_liked', $owner->notifications()->first()->data['type']);
    }

    public function test_self_like_does_not_notify(): void
    {
        $owner = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($owner))->create();

        Like::create(['persona_id' => PersonaTest::personaOf($owner)->id, 'track_id' => $track->id]);

        $this->assertSame(0, $owner->notifications()->count());
    }

    public function test_following_a_user_notifies_them(): void
    {
        $alice = User::factory()->create();
        $bob = User::factory()->create();

        Follow::create(['follower_persona_id' => PersonaTest::personaOf($alice)->id, 'followed_persona_id' => PersonaTest::personaOf($bob)->id]);

        $this->assertSame(1, $bob->notifications()->count());
        $this->assertSame('persona_followed', $bob->notifications()->first()->data['type']);
    }

    public function test_commenting_on_track_notifies_owner(): void
    {
        $owner = User::factory()->create();
        $actor = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($owner))->create();

        Comment::create([
            'persona_id' => PersonaTest::personaOf($actor)->id,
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
        $track = Track::factory()->for(PersonaTest::personaOf($owner))->create();

        Comment::create([
            'persona_id' => PersonaTest::personaOf($owner)->id,
            'track_id' => $track->id,
            'body' => 'Self note',
        ]);

        $this->assertSame(0, $owner->notifications()->count());
    }

    public function test_reposting_track_notifies_owner(): void
    {
        $owner = User::factory()->create();
        $actor = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($owner))->create();

        Repost::create(['persona_id' => PersonaTest::personaOf($actor)->id, 'track_id' => $track->id]);

        $this->assertSame(1, $owner->notifications()->count());
        $this->assertSame('track_reposted', $owner->notifications()->first()->data['type']);
    }

    public function test_unread_count_is_visible(): void
    {
        $owner = User::factory()->create();
        $actor = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($owner))->create();

        Like::create(['persona_id' => PersonaTest::personaOf($actor)->id, 'track_id' => $track->id]);
        Like::create(['persona_id' => PersonaTest::personaOf(User::factory()->create())->id, 'track_id' => $track->id]);

        $this->assertSame(2, $owner->unreadNotifications()->count());
    }

    public function test_mark_all_read_clears_unread(): void
    {
        $owner = User::factory()->create();
        $actor = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($owner))->create();
        Like::create(['persona_id' => PersonaTest::personaOf($actor)->id, 'track_id' => $track->id]);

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
        $track = Track::factory()->for(PersonaTest::personaOf($owner))->create();
        Like::create(['persona_id' => PersonaTest::personaOf($actor)->id, 'track_id' => $track->id]);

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
        $track = Track::factory()->for(PersonaTest::personaOf($owner))->create();
        Like::create(['persona_id' => PersonaTest::personaOf($actor)->id, 'track_id' => $track->id]);

        $response = $this->actingAs($owner)->get(route('stream.index'));
        $response->assertOk();
        $response->assertSee('notifications-unread-badge', false);
    }

    public function test_notifications_page_renders_for_old_notifications_without_track_owner_username(): void
    {
        // The user said:
        //   "this page is broken: http://127.0.0.1:8000/notifications"
        //
        // The page was throwing
        // `UrlGenerationException: Missing
        // required parameter for [Route:
        // tracks.show] [URI:
        // u/{user}/track/{track}] [Missing
        // parameter: user]` because older
        // notifications in the DB didn't
        // include `track_owner_username` in
        // their data -- the view's
        // `?? ''` fallback produced an
        // empty string and Laravel's URL
        // generator refused to build a URL
        // with an empty `user` param.
        //
        // The fix: build the URL by
        // looking up the track by id and
        // using the live `user->username` /
        // `slug` from the model. This test
        // pins the regression by
        // hand-inserting a notification
        // that mimics the old shape and
        // asserting the page renders
        // without throwing.
        $owner = User::factory()->create();
        $actor = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($owner))->create();

        $owner->notifications()->create([
            'id' => '11111111-1111-1111-1111-111111111111',
            'type' => 'track_liked',
            'data' => [
                // NOTE: deliberately missing
                // `track_owner_username` --
                // this is the OLD shape that
                // broke the page.
                'type' => 'track_liked',
                'actor_id' => $actor->id,
                'actor_name' => $actor->name,
                // NOTE: deliberately missing
                // `actor_slug` -- the OLD
                // notifications (pre-persona)
                // carried `actor_username`, and
                // the view must not explode on
                // its absence.
                'actor_username' => $actor->username,
                'track_id' => $track->id,
                'track_slug' => $track->slug,
                'track_title' => $track->title,
                'like_id' => 1,
            ],
            'read_at' => null,
        ]);

        Livewire::actingAs($owner)
            ->test(NotificationsIndex::class)
            ->assertOk()
            // The track title is rendered
            // (the view falls back to
                // a plain span when the URL
                // is null).
            ->assertSee($track->title);
    }

    public function test_track_url_returns_canonical_url_for_existing_track(): void
    {
        $owner = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($owner))->create();

        $this->actingAs($owner);

        $component = new NotificationsIndex;
        $component->mount();

        $url = $component->trackUrl($track->id);
        $this->assertNotNull($url);
        $this->assertStringContainsString($owner->username, $url);
        $this->assertStringContainsString($track->slug, $url);
    }

    public function test_track_url_returns_null_for_null_track_id(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        $component = new NotificationsIndex;
        $component->mount();

        $this->assertNull($component->trackUrl(null));
        $this->assertNull($component->trackUrl(''));
        $this->assertNull($component->trackUrl(99999));
    }

    public function test_track_url_uses_live_username_not_stored_one(): void
    {
        // If a user changes their username
        // AFTER a notification was sent,
        // the track URL must follow the
        // rename, not the stored
        // (now-stale) `track_owner_username`.
        $owner = User::factory()->create();
        $persona = PersonaTest::personaOf($owner);
        $track = Track::factory()->for($persona)->create();
        $originalSlug = $persona->slug;

        $this->actingAs($owner);

        $component = new NotificationsIndex;
        $component->mount();
        $urlBefore = $component->trackUrl($track->id);
        $this->assertStringContainsString($originalSlug, (string) $urlBefore);

        $persona->update(['slug' => 'renamed-slug']);

        // The component caches URLs by
        // track id -- a fresh component
        // sees the new username. The same
        // component instance is a single
        // request, so a real page render
        // always re-fetches after a
        // mutation.
        $freshComponent = new NotificationsIndex;
        $freshComponent->mount();
        $urlAfter = $freshComponent->trackUrl($track->id);
        $this->assertStringNotContainsString($originalSlug, (string) $urlAfter);
        $this->assertStringContainsString('renamed-slug', (string) $urlAfter);
    }

    public function test_track_url_caches_within_a_single_request(): void
    {
        // The cache exists so a
        // notification list that
        // references the same track
        // multiple times (rare but
        // possible) doesn't hit the DB
        // per row. We verify by counting
        // the queries issued by
        // `trackUrl()` on repeated calls
        // for the same id -- only the
        // first call should execute a
        // SELECT.
        $owner = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($owner))->create();

        $this->actingAs($owner);

        $component = new NotificationsIndex;
        $component->mount();

        \DB::enableQueryLog();
        \DB::flushQueryLog();
        $first = $component->trackUrl($track->id);
        $second = $component->trackUrl($track->id);
        $third = $component->trackUrl($track->id);
        $log = \DB::getQueryLog();

        $this->assertNotNull($first);
        $this->assertSame($first, $second);
        $this->assertSame($first, $third);

        // First call: 2 queries -- SELECT
        // the track, SELECT the user (the
        // trackUrl() eager-loads the user
        // with `Track::with('user')` so the
        // owner username is available for
        // the URL). Calls 2 + 3: 0
        // queries (served from the
        // per-request cache).
        $this->assertCount(
            2,
            $log,
            'Repeated trackUrl() calls for the same id must use the per-request cache (only the first call should query the DB -- track + user = 2 queries)',
        );
        $this->assertSame($second, $third);
        $this->assertSame($first, $third);
    }

    public function test_track_url_returns_null_for_deleted_track(): void
    {
        // If the track referenced by a
        // notification is later deleted,
        // the page must still render --
        // the title is shown as plain
        // text (with a line-through) and
        // no link is generated.
        $owner = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($owner))->create();
        $trackId = $track->id;

        $this->actingAs($owner);

        $component = new NotificationsIndex;
        $component->mount();
        $this->assertNotNull($component->trackUrl($trackId));

        $track->delete();

        $fresh = new NotificationsIndex;
        $fresh->mount();
        $this->assertNull($fresh->trackUrl($trackId));
    }
}
