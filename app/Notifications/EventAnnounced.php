<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Event;
use App\Models\Persona;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\DatabaseMessage;
use Illuminate\Notifications\Notification;

/**
 * The persona announced an event.
 *
 * Followers follow personas, never accounts, so the notification
 * lands in the bell of the accounts that manage the personas
 * following the announcer.
 */
class EventAnnounced extends Notification
{
    use Queueable;

    public function __construct(
        public readonly Persona $actor,
        public readonly Event $event,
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
            'type' => 'event_announced',
            'actor_persona_id' => $this->actor->id,
            'actor_name' => $this->actor->name,
            'actor_slug' => $this->actor->slug,
            'event_id' => $this->event->id,
            'event_title' => $this->event->title,
            'event_starts_at' => $this->event->starts_at->toIso8601String(),
        ]);
    }
}
