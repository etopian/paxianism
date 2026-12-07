<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;
use Illuminate\Notifications\DatabaseNotification;

/**
 * Authorization for the notifications.
 *
 * A notification belongs to ONE account. The bell marks them as read
 * with an id that arrives from the browser, so the policy is what
 * stops an account from reading (and dismissing) somebody else's
 * notification.
 */
class NotificationPolicy extends Policy
{
    /**
     * Whether the account may open the notification surfaces (the
     * bell and the notifications page).
     *
     * The notifications belong to the account, so every signed-in
     * account may see its own.
     */
    public function viewAny(User $actor): bool
    {
        return true;
    }

    /**
     * Whether the account may mark the notification as read.
     */
    public function update(User $actor, DatabaseNotification $notification): bool
    {
        $notifiable = $notification->notifiable;

        return $notifiable instanceof User && (int) $notifiable->id === (int) $actor->id;
    }

    /**
     * Whether the account may delete the notification.
     */
    public function delete(User $actor, DatabaseNotification $notification): bool
    {
        return $this->update($actor, $notification);
    }
}
