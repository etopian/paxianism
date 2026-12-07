<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\MessengerThread;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\DatabaseMessage;
use Illuminate\Notifications\Notification;

/**
 * Sent to the other participants of a conversation when somebody
 * sends a message.
 *
 * The database payload is intentionally minimal -- the
 * notifications page renders the actor's name and an excerpt of
 * the message from the embedded ids.
 *
 * The database channel is used (rather than the mail channel)
 * because the header already notifies the user in real time: the
 * message icon polls, and this notification is the persistent
 * "you have a message waiting in your inbox" record.
 */
class MessageReceived extends Notification
{
    use Queueable;

    public function __construct(
        public readonly User $actor,
        public readonly MessengerThread $thread,
        public readonly string $excerpt,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(mixed $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(mixed $notifiable): DatabaseMessage
    {
        return new DatabaseMessage([
            'type' => 'message_received',
            'actor_id' => $this->actor->id,
            'actor_name' => $this->actor->name,
            'actor_username' => $this->actor->username,
            'thread_id' => $this->thread->id,
            'body_excerpt' => $this->excerpt,
        ]);
    }
}
