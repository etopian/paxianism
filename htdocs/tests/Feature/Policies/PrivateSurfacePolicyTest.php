<?php

declare(strict_types=1);

namespace Tests\Feature\Policies;

use App\Models\MessengerMessage;
use App\Models\MessengerParticipant;
use App\Models\MessengerThread;
use App\Models\User;
use Illuminate\Notifications\DatabaseNotification;

/**
 * The four scenarios of `MessengerThreadPolicy`,
 * `MessengerMessagePolicy` and `NotificationPolicy`.
 *
 * Both are the same rule: a conversation and a notification belong
 * to ONE account (or to its participants), and everybody else gets
 * nothing -- not even a hint that the record exists.
 */
class PrivateSurfacePolicyTest extends PolicyTestCase
{
    public function test_a_participant_may_read_and_write_in_the_conversation(): void
    {
        $author = User::factory()->create();
        $other = User::factory()->create();
        $thread = $this->threadWith($author, $other);

        $this->assertAllows($author, 'view', $thread);
        $this->assertAllows($author, 'reply', $thread);
        $this->assertAllows($author, 'markAsRead', $thread);
        $this->assertAllows($other, 'view', $thread);
    }

    public function test_a_stranger_may_not_read_or_write_in_the_conversation(): void
    {
        $author = User::factory()->create();
        $other = User::factory()->create();
        $thread = $this->threadWith($author, $other);

        $stranger = $this->userWithoutPermissions();

        $this->assertDenies($stranger, 'view', $thread);
        $this->assertDenies($stranger, 'reply', $thread);
        $this->assertDenies($stranger, 'markAsRead', $thread);
    }

    public function test_a_participant_may_delete_a_message_and_a_stranger_may_not(): void
    {
        $author = User::factory()->create();
        $other = User::factory()->create();
        $thread = $this->threadWith($author, $other);

        $message = MessengerMessage::create([
            'thread_id' => $thread->id,
            'user_id' => $author->id,
            'body' => 'hello',
        ]);

        $this->assertAllows($author, 'delete', $message);
        $this->assertDenies($other, 'delete', $message);
        $this->assertDenies($this->userWithoutPermissions(), 'delete', $message);
    }

    public function test_an_account_may_only_touch_its_own_notifications(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();

        $notification = new DatabaseNotification([
            'id' => 'notification-'.$owner->id,
            'type' => 'App\\Notifications\\MessageReceived',
            'notifiable_type' => User::class,
            'notifiable_id' => $owner->id,
            'data' => [],
        ]);

        $this->assertAllows($owner, 'update', $notification);
        $this->assertDenies($other, 'update', $notification);
        $this->assertDenies($other, 'delete', $notification);
    }

    public function test_the_messaging_and_the_notification_surfaces_are_open_to_a_signed_in_account(): void
    {
        $user = $this->userWithoutPermissions();

        $this->assertAllows($user, 'viewAny', MessengerThread::class);
        $this->assertAllows($user, 'viewAny', DatabaseNotification::class);
    }

    /**
     * A conversation with the two participants.
     */
    private function threadWith(User ...$participants): MessengerThread
    {
        $thread = MessengerThread::create(['subject' => null]);

        foreach ($participants as $participant) {
            MessengerParticipant::create([
                'thread_id' => $thread->id,
                'user_id' => $participant->id,
            ]);
        }

        return $thread;
    }
}
