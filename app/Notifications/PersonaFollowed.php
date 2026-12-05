<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Follow;
use App\Models\Persona;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\DatabaseMessage;
use Illuminate\Notifications\Notification;

/**
 * Somebody's persona started following the persona the recipient
 * manages.
 *
 * Followers follow personas, never accounts, so the actor is a
 * persona and the notification lands in the bell of the accounts
 * that manage the followed persona.
 */
class PersonaFollowed extends Notification
{
    use Queueable;

    public function __construct(
        public readonly Persona $actor,
        public readonly Follow $follow,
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
            'type' => 'persona_followed',
            'actor_persona_id' => $this->actor->id,
            'actor_name' => $this->actor->name,
            'actor_slug' => $this->actor->slug,
            'follow_id' => $this->follow->id,
        ]);
    }
}
