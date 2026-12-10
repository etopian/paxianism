<?php

declare(strict_types=1);

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * A notification arrived for an account.
 *
 * The header's bell (and the messages icon) have to know about a
 * notification that arrives while the user is on ANOTHER page -- the
 * bell lights up, the badge counts up, the message pop-up opens.
 * This event is that signal: it is broadcast on the account's own
 * PRIVATE channel (`users.{id}`) and the browser's listener asks
 * the server for the fresh count.
 *
 * It replaces the two `wire:poll` loops the header used to run
 * (the bell every fifteen seconds, the messages icon every ten):
 * a poll spends a request per user per interval whether anything
 * happened or not, and the badge could be up to fifteen seconds
 * late. A broadcast costs nothing until something happens.
 *
 * The broadcast is QUEUED (`ShouldBroadcast`, not `ShouldBroadcastNow`):
 * it is dispatched from a model hook -- every like, every comment,
 * every message -- and a slow (or unreachable) broadcaster must not
 * slow the person who clicked the button down. The event only
 * carries the account's id, so the queue payload is tiny.
 *
 * The payload is a MARKER: the listener re-reads the count from the
 * server, so the numbers can never disagree with the database.
 */
final class UserNotificationReceived implements ShouldBroadcast
{
    use Dispatchable;
    use InteractsWithSockets;
    use SerializesModels;

    /**
     * Create a new event instance.
     *
     * @param  int  $userId  The account the notification is for.
     */
    public function __construct(public int $userId)
    {
        //
    }

    /**
     * The account's private channel.
     *
     * @return array<int, Channel>
     */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('users.'.$this->userId),
        ];
    }

    /**
     * The payload is only a marker: the listener asks the server for
     * the fresh count.
     *
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'user_id' => $this->userId,
        ];
    }
}
