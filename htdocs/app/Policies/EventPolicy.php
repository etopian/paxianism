<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Event;
use App\Models\User;

/**
 * Authorization for the events (the artist's calendar).
 *
 * An event belongs to a persona. The events are published from the
 * profile page, and the person who publishes them is always the
 * signed-in account -- the action takes no `user_id` at all, so
 * there is nothing to tamper with.
 */
class EventPolicy extends Policy
{
    /**
     * Whether the viewer may SEE the event.
     */
    public function view(?User $user, Event $event): bool
    {
        // A BLOCKED persona's events are hidden with the rest of its
        // public content -- the managers and a `moderate-content`
        // holder keep access.
        if (! $event->persona->visibleTo($user)) {
            return false;
        }

        if ($event->is_public) {
            return true;
        }

        return $user !== null && $event->persona->isManagedBy($user);
    }

    /**
     * Whether the account may edit the event.
     */
    public function update(User $user, Event $event): bool
    {
        return $this->managesPersonaContent($user, $event->persona);
    }

    /**
     * Whether the account may delete the event.
     */
    public function delete(User $user, Event $event): bool
    {
        return $this->managesPersonaContent($user, $event->persona);
    }
}
