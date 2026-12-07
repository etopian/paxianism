<?php

declare(strict_types=1);

namespace App\Policies;

use App\Messaging\Conversation;
use App\Models\MessengerMessage;
use App\Models\MessengerThread;
use App\Models\User;

/**
 * Authorization for the messages.
 *
 * A message may be deleted by its SENDER, while it is still unseen
 * or within ten minutes of being posted. The window itself is
 * `App\Messaging\Conversation::canBeDeleted()` -- the policy asks
 * it, so the rule stays in one place.
 */
class MessengerMessagePolicy extends Policy
{
    /**
     * Whether the account may delete the message.
     */
    public function delete(User $actor, MessengerMessage $message): bool
    {
        $thread = $message->thread;

        if (! $thread instanceof MessengerThread) {
            return false;
        }

        return app(Conversation::class)->canBeDeleted($message, $thread, $actor);
    }
}
