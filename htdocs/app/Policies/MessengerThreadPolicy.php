<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\MessengerThread;
use App\Models\User;

/**
 * Authorization for the conversations.
 *
 * A thread belongs to its PARTICIPANTS. A non-participant gets a 404
 * and not a 403 -- the existence of somebody else's conversation is
 * not the viewer's business.
 */
class MessengerThreadPolicy extends Policy
{
    /**
     * Whether the account may open the messaging surfaces (the inbox
     * and the composer).
     *
     * The conversations belong to their participants, so every
     * signed-in account may open its own inbox.
     */
    public function viewAny(User $actor): bool
    {
        return true;
    }

    /**
     * Whether the account may open the conversation.
     */
    public function view(User $actor, MessengerThread $thread): bool
    {
        return $this->isParticipant($actor, $thread);
    }

    /**
     * Whether the account may write in the conversation.
     */
    public function reply(User $actor, MessengerThread $thread): bool
    {
        return $this->isParticipant($actor, $thread);
    }

    /**
     * Whether the account may mark the conversation as read.
     */
    public function markAsRead(User $actor, MessengerThread $thread): bool
    {
        return $this->isParticipant($actor, $thread);
    }

    /**
     * Whether the account takes part in the conversation.
     */
    private function isParticipant(User $actor, MessengerThread $thread): bool
    {
        return $thread->participants()
            ->where('user_id', $actor->id)
            ->exists();
    }
}
