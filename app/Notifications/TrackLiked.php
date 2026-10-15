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
            // The track owner's username is needed so the
            // notification page can build the
            // /u/{user}/track/{slug} URL for the link.
            // Storing it on the notification (vs.
            // re-querying on render) keeps the list
            // query simple and avoids N+1 lookups for
            // every notification in the feed.
            'track_owner_username' => $this->track->user->username,
            'like_id' => $this->like->id,
        ]);
    }
}
