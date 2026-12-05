<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Like;
use App\Models\Persona;
use App\Models\Track;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\DatabaseMessage;
use Illuminate\Notifications\Notification;

/**
 * Somebody's persona liked a track of the persona the recipient
 * manages.
 *
 * The notification is delivered to the ACCOUNTS behind the track's
 * persona (see `Persona::notifyManagers()`); the actor it names is
 * the PERSONA that liked the track.
 */
class TrackLiked extends Notification
{
    use Queueable;

    public function __construct(
        public readonly Persona $actor,
        public readonly Track $track,
        public readonly Like $like,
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
            'type' => 'track_liked',
            'actor_persona_id' => $this->actor->id,
            'actor_name' => $this->actor->name,
            'actor_slug' => $this->actor->slug,
            'track_id' => $this->track->id,
            'track_slug' => $this->track->slug,
            'track_title' => $this->track->title,
            // The publishing persona's slug is needed so the
            // notification page can build the
            // /p/{persona}/track/{slug} URL for the link.
            // Storing it on the notification (vs. re-querying on
            // render) keeps the list query simple and avoids N+1
            // lookups for every notification in the feed.
            'track_persona_slug' => $this->track->persona->slug,
            'like_id' => $this->like->id,
        ]);
    }
}
