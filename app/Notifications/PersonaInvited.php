<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Persona;
use App\Models\PersonaInvitation;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\DatabaseMessage;
use Illuminate\Notifications\Notification;

/**
 * The account has been invited to manage a persona.
 *
 * This one is delivered to the ACCOUNT (not to a persona's
 * managers): an invitation is about the account joining a new
 * team, so the recipient is the person, not one of their other
 * identities.
 */
class PersonaInvited extends Notification
{
    use Queueable;

    public function __construct(
        public readonly Persona $persona,
        public readonly PersonaInvitation $invitation,
    ) {}

    /**
     * @return list<string>
     */
    public function via(mixed $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(mixed $notifiable): DatabaseMessage
    {
        return new DatabaseMessage([
            'type' => 'persona_invited',
            'persona_id' => $this->persona->id,
            'persona_name' => $this->persona->name,
            'persona_slug' => $this->persona->slug,
            'invitation_id' => $this->invitation->id,
            'inviter_name' => $this->invitation->inviter?->name,
            'role' => $this->invitation->role->value,
        ]);
    }
}
