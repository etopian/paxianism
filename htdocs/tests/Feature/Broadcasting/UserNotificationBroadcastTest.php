<?php

declare(strict_types=1);

namespace Tests\Feature\Broadcasting;

use App\Events\UserNotificationReceived;
use App\Livewire\Messages\Icon as MessagesIcon;
use App\Livewire\Notifications\Bell as NotificationsBell;
use App\Models\Like;
use App\Models\MessengerThread;
use App\Models\Track;
use App\Models\User;
use App\Notifications\MessageReceived;
use App\Support\Reverb;
use Illuminate\Broadcasting\Broadcasters\Broadcaster;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Broadcast;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Tests\Support\PersonaTest;
use Tests\TestCase;

/**
 * The live header updates (the bell and the messages icon).
 *
 * The two components used to POLL -- every fifteen seconds for the
 * bell, every ten for the messages icon -- which spent a request
 * per user per interval whether anything happened or not, and left
 * the badge up to fifteen seconds late.
 *
 * They now listen to the account's OWN broadcast channel
 * (`users.{id}`): the server announces every new notification
 * there, and the components re-read their counts when they hear
 * one. The poll is only the FALLBACK for a deployment without a
 * broadcaster.
 */
class UserNotificationBroadcastTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_new_notification_is_announced_on_the_accounts_channel(): void
    {
        $recorder = $this->recordBroadcasts();

        $owner = User::factory()->create();
        $actor = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($owner))->create();

        // A like notifies the track owner.
        Like::create(['persona_id' => PersonaTest::personaOf($actor)->id, 'track_id' => $track->id]);

        $this->assertCount(1, $recorder->broadcasts);
        [$channels, $event] = $recorder->broadcasts[0];

        $this->assertSame(UserNotificationReceived::class, $event);
        $this->assertCount(1, $channels);
        $this->assertInstanceOf(PrivateChannel::class, $channels[0]);
        $this->assertSame('private-users.'.$owner->id, $channels[0]->name);
    }

    public function test_a_message_is_announced_on_the_recipients_channel(): void
    {
        $recorder = $this->recordBroadcasts();

        $user = User::factory()->create();
        $other = User::factory()->create();

        $thread = MessengerThread::create(['subject' => null]);
        $thread->addParticipant([$user->id, $other->id]);

        // The sender notifies the recipient (this is what the
        // message box does).
        $user->notify(new MessageReceived($other, $thread, 'Are you still up for the session?'));

        $this->assertCount(1, $recorder->broadcasts);
        [$channels, $event] = $recorder->broadcasts[0];

        $this->assertSame(UserNotificationReceived::class, $event);
        $this->assertSame('private-users.'.$user->id, $channels[0]->name);
    }

    public function test_only_an_account_may_auth_its_own_channel(): void
    {
        $this->withBroadcastConnection();

        $user = User::factory()->create();
        $stranger = User::factory()->create();

        $this->actingAs($user)
            ->postJson('/broadcasting/auth', [
                'channel_name' => 'private-users.'.$user->id,
                'socket_id' => '1234.5678',
            ])
            ->assertOk();

        $this->actingAs($stranger)
            ->postJson('/broadcasting/auth', [
                'channel_name' => 'private-users.'.$user->id,
                'socket_id' => '1234.5678',
            ])
            ->assertForbidden();
    }

    public function test_a_guest_cannot_auth_the_user_channel(): void
    {
        $this->withBroadcastConnection();

        $user = User::factory()->create();

        $this->postJson('/broadcasting/auth', [
            'channel_name' => 'private-users.'.$user->id,
            'socket_id' => '1234.5678',
        ])->assertForbidden();
    }

    public function test_the_header_carries_the_subscription_marker_for_a_signed_in_account(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get('/');
        $response->assertOk();
        $response->assertSee('data-broadcast-user="'.$user->id.'"', false);

        // A guest gets no marker -- so a guest never opens a socket.
        auth()->logout();

        $this->get('/')->assertDontSee('data-broadcast-user', false);
    }

    public function test_the_bell_and_the_messages_icon_listen_for_the_announcement(): void
    {
        $user = User::factory()->create();

        $bell = Livewire::actingAs($user)->test(NotificationsBell::class)->html();
        $icon = Livewire::actingAs($user)->test(MessagesIcon::class)->html();

        $this->assertStringContainsString('x-on:user-notification.window="$wire.refreshUnread()"', $bell);
        $this->assertStringContainsString('x-on:user-notification.window="$wire.refreshUnread()"', $icon);
    }

    public function test_the_poll_is_only_the_fallback_without_a_broadcaster(): void
    {
        $user = User::factory()->create();

        // No broadcaster (the test default): the poll carries the
        // badge.
        $bell = Livewire::actingAs($user)->test(NotificationsBell::class)->html();
        $this->assertStringContainsString('wire:poll.15s.visible="refreshUnread"', $bell);

        // With Reverb the broadcast carries it, so no poll is
        // rendered at all.
        config([
            'broadcasting.default' => 'reverb',
            'reverb.apps.apps.0.key' => 'test-key',
        ]);
        $this->assertTrue(Reverb::configured());

        $live = Livewire::actingAs($user)->test(NotificationsBell::class)->html();
        $this->assertStringNotContainsString('wire:poll', $live);
    }

    public function test_no_view_polls_when_a_broadcaster_is_configured(): void
    {
        config([
            'broadcasting.default' => 'reverb',
            'reverb.apps.apps.0.key' => 'test-key',
        ]);

        $user = User::factory()->create();

        $icon = Livewire::actingAs($user)->test(MessagesIcon::class)->html();
        $this->assertStringNotContainsString('wire:poll', $icon);
    }

    public function test_the_javascript_listener_subscribes_to_the_accounts_channel(): void
    {
        $module = (string) file_get_contents(resource_path('js/broadcast/user-events.js'));

        // The channel is the account's own, the event is the
        // announcement, and it reaches the components as a WINDOW
        // event.
        $this->assertStringContainsString('users.${userId}', $module);
        $this->assertStringContainsString('UserNotificationReceived', $module);
        $this->assertStringContainsString("new CustomEvent('user-notification'", $module);
        $this->assertStringContainsString('data-broadcast-user', $module);

        // The module is part of the bundle.
        $bundle = (string) file_get_contents(resource_path('js/app.js'));
        $this->assertStringContainsString("import { initUserEventsListener } from './broadcast/user-events.js';", $bundle);
        $this->assertStringContainsString('initUserEventsListener();', $bundle);
    }

    /**
     * Swap the default broadcaster for one that only RECORDS. The
     * framework ships no BroadcastFake, so a broadcast in tests is
     * observed by capturing what the broadcaster is handed.
     */
    private function recordBroadcasts(): RecordingUserBroadcaster
    {
        $recorder = new RecordingUserBroadcaster;

        Broadcast::extend('recording-user', fn () => $recorder);
        config(['broadcasting.connections.recording-user' => ['driver' => 'recording-user']]);
        config(['broadcasting.default' => 'recording-user']);

        return $recorder;
    }

    /**
     * Point the framework at the reverb broadcaster with signing
     * credentials, without needing a real server: the auth endpoint
     * only verifies the session + runs the channel closure. The
     * channel definitions are loaded AFTER the swap, mirroring the
     * production boot order.
     */
    private function withBroadcastConnection(): void
    {
        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => 'test-key',
            'broadcasting.connections.reverb.secret' => 'test-secret',
            'broadcasting.connections.reverb.app_id' => '1000001',
        ]);

        require base_path('routes/channels.php');
    }
}

/**
 * A broadcaster that keeps every broadcast around for assertions.
 */
class RecordingUserBroadcaster extends Broadcaster
{
    /** @var array<int, array{0: array<int, mixed>, 1: string, 2: array<string, mixed>}> */
    public array $broadcasts = [];

    public function auth($request)
    {
        throw new AccessDeniedHttpException('recording broadcaster does not authenticate');
    }

    public function validAuthenticationResponse($request, $result)
    {
        return $result;
    }

    public function broadcast(array $channels, $event, array $payload = []): void
    {
        $this->broadcasts[] = [$channels, $event, $payload];
    }
}
