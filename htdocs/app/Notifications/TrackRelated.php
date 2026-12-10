<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Persona;
use App\Models\Track;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\DatabaseMessage;
use Illuminate\Notifications\Notification;

/**
 * Somebody's track is now listed in the "Related tracks" block of
 * one of the recipient's tracks.
 *
 * The relation belongs to the ARTIST: the artist of the HOST track
 * (the one whose sidebar carries the block) decides what appears
 * there -- but the artist of the RELATED track (the one whose track
 * is listed) is told about it, because their track now appears on
 * somebody else's page.
 *
 * The notification is delivered to the ACCOUNTS behind the related
 * track's persona (see `Persona::notifyManagers()`); the actor it
 * names is the PERSONA that owns the host track.
 */
class TrackRelated extends Notification
{
    use Queueable;

    public function __construct(
        /** The persona that owns the HOST track (the actor). */
        public readonly Persona $actor,
        /** The host track -- the one whose sidebar carries the block. */
        public readonly Track $host,
        /** The related track -- the recipient's own track. */
        public readonly Track $related,
        /** The persona that owns the RELATED track (the recipient's). */
        public readonly Persona $owner,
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
            'type' => 'track_related',
            'actor_persona_id' => $this->actor->id,
            'actor_name' => $this->actor->name,
            'actor_slug' => $this->actor->slug,
            // The RECIPIENT's track -- the one that is now listed
            // somewhere else. The notifications page links to it.
            'track_id' => $this->related->id,
            'track_slug' => $this->related->slug,
            'track_title' => $this->related->title,
            'track_persona_slug' => $this->owner->slug,
            // The ACTOR's track -- the one the block sits on.
            'host_track_id' => $this->host->id,
            'host_track_slug' => $this->host->slug,
            'host_track_title' => $this->host->title,
            // The host track belongs to the acting persona.
            'host_persona_slug' => $this->actor->slug,
        ]);
    }
}
