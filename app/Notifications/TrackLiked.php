<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Like;
use App\Models\Track;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\DatabaseMessage;
use Illuminate\Notifications\Notification;

/**
 * Sent to the track owner when another user likes the track. The
 * database payload is intentionally minimal — the recipient's
 * notification page renders the actor's name + the track title
 * from the embedded IDs.
 */
class TrackLiked extends Notification
{
    use Queueable;

    public function __construct(
        public readonly User $actor,
        public readonly Track $track,
        public readonly Like $like,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(mixed $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(mixed $notifiable): DatabaseMessage
    {
        return new DatabaseMessage([
            'type' => 'track_liked',
            'actor_id' => $this->actor->id,
            'actor_name' => $this->actor->name,
            'actor_username' => $this->actor->username,
            'track_id' => $this->track->id,
            'track_slug' => $this->track->slug,
            'track_title' => $this->track->title,
            'like_id' => $this->like->id,
        ]);
    }
}
