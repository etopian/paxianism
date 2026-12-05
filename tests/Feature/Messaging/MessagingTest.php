<?php

declare(strict_types=1);

namespace Tests\Feature\Messaging;

use App\Livewire\Messages\Create as MessagesCreate;
use App\Livewire\Messages\Icon as MessagesIcon;
use App\Livewire\Messages\Index as MessagesIndex;
use App\Livewire\Messages\Show as MessagesShow;
use App\Models\MessengerMessage;
use App\Models\MessengerParticipant;
use App\Models\MessengerThread;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\PersonaTest;
use Tests\TestCase;

/**
 * Coverage for the messaging feature built on `cmgmyr/messenger`.
 *
 * The package ships the models (`Thread`, `Participant`, `Message`)
 * and the `Messagable` trait; the queries, the Livewire pages and
 * the header badge are the application's own code and are what
 * these tests pin.
 */
class MessagingTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Start a direct thread between two users with one message.
     */
    private function conversation(User $from, User $to, string $body = 'Hello there'): MessengerThread
    {
        $thread = MessengerThread::create(['subject' => null]);
        $thread->addParticipant([$from->id, $to->id]);

        MessengerMessage::create([
            'thread_id' => $thread->id,
            'user_id' => $from->id,
            'body' => $body,
        ]);

        return $thread;
    }

    public function test_the_inbox_requires_authentication(): void
    {
        $this->get(route('messages.index'))->assertRedirect(route('login'));
        $this->get(route('messages.create'))->assertRedirect(route('login'));
    }

    public function test_the_inbox_lists_the_users_threads(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create(['name' => 'Ada Lovelace']);

        $this->conversation($user, $other, 'First message');

        Livewire::actingAs($user)
            ->test(MessagesIndex::class)
            ->assertOk()
            ->assertSee('Ada Lovelace')
            ->assertSee('First message');
    }

    public function test_the_inbox_shows_an_empty_state(): void
    {
        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(MessagesIndex::class)
            ->assertOk()
            ->assertSee('don\'t have any conversations');
    }

    public function test_a_thread_can_be_opened_and_replied_to(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create(['name' => 'Grace Hopper']);

        $thread = $this->conversation($other, $user, 'Hi, are you there?');

        Livewire::actingAs($user)
            ->test(MessagesShow::class, ['thread' => $thread])
            ->assertOk()
            ->assertSee('Hi, are you there?')
            ->assertSee('Grace Hopper')
            ->set('body', 'Yes, I am!')
            ->call('reply')
            ->assertHasNoErrors()
            ->assertSee('Yes, I am!');

        $this->assertDatabaseHas('messages', [
            'thread_id' => $thread->id,
            'user_id' => $user->id,
            'body' => 'Yes, I am!',
        ]);
    }

    public function test_the_message_box_sends_on_enter(): void
    {
        // The message box follows the SoundCloud / Twitter
        // convention: Enter sends the message, Shift+Enter
        // inserts a newline.
        //
        // The handler submits the FORM (`requestSubmit()`), so the
        // same code path runs as when the Send button is clicked
        // -- the deferred `wire:model` value travels with the
        // request and Livewire's `wire:submit` calls `reply()`.
        //
        // Two guards: Shift+Enter keeps the newline, and an IME
        // composition (`event.isComposing`) is never interrupted.
        $user = User::factory()->create();
        $other = User::factory()->create();

        $thread = $this->conversation($other, $user);

        $html = (string) Livewire::actingAs($user)
            ->test(MessagesShow::class, ['thread' => $thread])
            ->html();

        $this->assertStringContainsString(
            'x-on:keydown.enter=',
            $html,
            'The message box must send on Enter',
        );

        $this->assertStringContainsString(
            '! event.shiftKey',
            $html,
            'Shift+Enter must insert a newline instead of sending',
        );

        $this->assertStringContainsString(
            '! event.isComposing',
            $html,
            'An IME composition must not be interrupted by the Enter key',
        );

        $this->assertStringContainsString(
            'requestSubmit()',
            $html,
            'The Enter key must submit the form (the same path as the Send button)',
        );

        $this->assertStringContainsString(
            'data-test="message-hint"',
            $html,
            'The box must show the keyboard shortcut hint',
        );
    }

    public function test_replying_requires_a_body(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();

        $thread = $this->conversation($other, $user);

        Livewire::actingAs($user)
            ->test(MessagesShow::class, ['thread' => $thread])
            ->set('body', '')
            ->call('reply')
            ->assertHasErrors(['body' => 'required']);

        $this->assertDatabaseCount('messages', 1);
    }

    public function test_a_non_participant_cannot_open_a_thread(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $stranger = User::factory()->create();

        $thread = $this->conversation($user, $other);

        $this->actingAs($stranger)
            ->get(route('messages.show', ['thread' => $thread->id]))
            ->assertNotFound();
    }

    public function test_opening_a_thread_marks_it_as_read(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();

        $thread = $this->conversation($other, $user, 'Unread message');

        // Before opening: the participant has never read anything.
        $this->assertNull(
            MessengerParticipant::query()
                ->where('thread_id', $thread->id)
                ->where('user_id', $user->id)
                ->value('last_read'),
        );

        $this->actingAs($user)
            ->get(route('messages.show', ['thread' => $thread->id]))
            ->assertOk();

        $this->assertNotNull(
            MessengerParticipant::query()
                ->where('thread_id', $thread->id)
                ->where('user_id', $user->id)
                ->value('last_read'),
        );
    }

    public function test_the_header_shows_a_messages_icon_with_an_unread_badge(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();

        $html = $this->actingAs($user)
            ->get(route('stream.index'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('data-test="messages-link"', $html);
        $this->assertStringNotContainsString('data-test="messages-unread-badge"', $html);

        $this->conversation($other, $user, 'Ping');

        $html = $this->actingAs($user)
            ->get(route('stream.index'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('data-test="messages-unread-badge"', $html);
    }

    public function test_the_messages_icon_is_hidden_from_guests(): void
    {
        $html = $this->get(route('stream.index'))->assertOk()->getContent();

        $this->assertStringNotContainsString('data-test="messages-link"', $html);
    }

    public function test_the_message_icon_notifies_when_a_new_message_arrives(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create(['name' => 'Ada Lovelace']);

        $component = Livewire::actingAs($user)->test(MessagesIcon::class);

        $component->assertSet('unread', 0);
        $component->assertDontSeeHtml('data-test="message-notification"');

        // Somebody writes to the user while the user is on
        // another page.
        $this->conversation($other, $user, 'Are you still up for the session?');

        $component->call('poll')
            ->assertSet('unread', 1)
            ->assertSeeHtml('data-test="message-notification"')
            ->assertSee('Ada Lovelace')
            ->assertDispatched('message-received');
    }

    public function test_the_message_notification_can_be_dismissed(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();

        $component = Livewire::actingAs($user)->test(MessagesIcon::class);

        $this->conversation($other, $user, 'Hello');

        $component->call('poll')->assertSet(
            'arrival',
            fn (array $arrival): bool => $arrival['actor_name'] === $other->name,
        );

        $component->call('dismiss')
            ->assertSet('arrival', null)
            ->assertDontSeeHtml('data-test="message-notification"');
    }

    public function test_reading_the_messages_elsewhere_drops_the_notification(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();

        $component = Livewire::actingAs($user)->test(MessagesIcon::class);

        $this->conversation($other, $user, 'Hello');

        $component->call('poll')->assertSet('unread', 1);

        // The user opens the conversation in another tab.
        $thread = MessengerThread::query()->firstOrFail();
        $thread->markAsRead($user->id);

        $component->call('poll')
            ->assertSet('unread', 0)
            ->assertSet('arrival', null);
    }

    public function test_sending_a_message_notifies_the_recipient(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create(['name' => 'Ada Lovelace']);

        $thread = $this->conversation($user, $other, 'First message');

        Livewire::actingAs($user)
            ->test(MessagesShow::class, ['thread' => $thread])
            ->set('body', 'Are we still on for tomorrow?')
            ->call('reply')
            ->assertHasNoErrors();

        // The recipient gets a notification ...
        $notification = $other->notifications()->sole();
        $this->assertSame('message_received', $notification->data['type']);
        $this->assertSame($user->name, $notification->data['actor_name']);
        $this->assertSame($thread->id, $notification->data['thread_id']);

        // ... and the sender does not.
        $this->assertCount(0, $user->notifications()->get());
    }

    public function test_the_notifications_page_lists_a_new_message(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create(['name' => 'Ada Lovelace']);

        $thread = $this->conversation($user, $other, 'First message');

        Livewire::actingAs($other)
            ->test(MessagesShow::class, ['thread' => $thread])
            ->set('body', 'Are we still on for tomorrow?')
            ->call('reply')
            ->assertHasNoErrors();

        $html = $this->actingAs($user)
            ->get(route('notifications.index'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('sent you a message', $html);
        $this->assertStringContainsString(
            route('messages.show', ['thread' => $thread->id]),
            $html,
            'The notification must link to the conversation it came from.',
        );
    }

    public function test_the_composer_finds_a_user_and_opens_a_thread(): void
    {
        $user = User::factory()->create();
        $recipient = User::factory()->create([
            'username' => 'ada',
            'name' => 'Ada Lovelace',
        ]);

        Livewire::actingAs($user)
            ->test(MessagesCreate::class)
            ->assertOk()
            ->set('query', 'ada')
            ->assertSee('Ada Lovelace')
            ->call('open', $recipient->id)
            ->assertHasNoErrors();

        $thread = MessengerThread::query()->firstOrFail();

        $this->assertTrue($thread->hasParticipant($user->id));
        $this->assertTrue($thread->hasParticipant($recipient->id));
    }

    public function test_composing_with_a_known_username_opens_the_thread(): void
    {
        $user = User::factory()->create();
        $recipient = User::factory()->create(['username' => 'grace']);

        // The recipient comes in on the query string, not as a
        // route parameter.
        $response = $this->actingAs($user)
            ->get(route('messages.create', ['to' => 'grace']));

        $thread = MessengerThread::query()->firstOrFail();

        $response->assertRedirect(route('messages.show', ['thread' => $thread->id]));

        $this->assertTrue($thread->hasParticipant($user->id));
        $this->assertTrue($thread->hasParticipant($recipient->id));
    }

    public function test_composing_twice_re_uses_the_same_thread(): void
    {
        $user = User::factory()->create();
        $recipient = User::factory()->create(['username' => 'ada']);

        $this->actingAs($user)->get(route('messages.create', ['to' => 'ada']));
        $this->actingAs($user)->get(route('messages.create', ['to' => 'ada']));

        $this->assertSame(1, MessengerThread::query()->count());
    }

    public function test_a_user_cannot_message_themselves(): void
    {
        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(MessagesCreate::class)
            ->call('open', $user->id)
            ->assertForbidden();

        $this->assertSame(0, MessengerThread::query()->count());
    }

    public function test_a_profile_offers_a_message_button_to_other_users(): void
    {
        $viewer = User::factory()->create();
        $profile = User::factory()->create(['username' => 'ada']);

        $html = $this->actingAs($viewer)
            ->get(route('persona.show', PersonaTest::personaOf($profile)))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('data-test="profile-message-button"', $html);
        $this->assertStringContainsString(
            route('messages.create', ['to' => 'ada']),
            $html,
            'The profile Message button must point at the composer with the profile owner pre-selected.',
        );
    }

    public function test_a_profile_does_not_offer_a_message_button_to_its_owner(): void
    {
        $profile = User::factory()->create();

        $html = $this->actingAs($profile)
            ->get(route('persona.show', PersonaTest::personaOf($profile)))
            ->assertOk()
            ->getContent();

        $this->assertStringNotContainsString(
            'data-test="profile-message-button"',
            $html,
            'You cannot message yourself, so the button must not appear on your own profile.',
        );
    }
}
