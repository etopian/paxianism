<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Persona;
use App\Models\Repost;
use App\Models\Track;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\DatabaseMessage;
use Illuminate\Notifications\Notification;

/**
 * Somebody's persona reposted a track of the persona the recipient
 * manages.
 */
class TrackReposted extends Notification
{
    use Queueable;

    public function __construct(
        public readonly Persona $actor,
        public readonly Track $track,
        public readonly Repost $repost,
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
            'type' => 'track_reposted',
            'actor_persona_id' => $this->actor->id,
            'actor_name' => $this->actor->name,
            'actor_slug' => $this->actor->slug,
            'track_id' => $this->track->id,
            'track_slug' => $this->track->slug,
            'track_title' => $this->track->title,
            // The publishing persona's slug so the notification
            // page can build the /p/{persona}/track/{slug} link
            // without re-querying the track on every render.
            'track_persona_slug' => $this->track->persona->slug,
            'repost_id' => $this->repost->id,
        ]);
    }
}
