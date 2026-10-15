<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Comment;
use App\Models\Track;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\DatabaseMessage;
use Illuminate\Notifications\Notification;

class TrackCommented extends Notification
{
    use Queueable;

    public function __construct(
        public readonly User $actor,
        public readonly Track $track,
        public readonly Comment $comment,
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
            'type' => 'track_commented',
            'actor_id' => $this->actor->id,
            'actor_name' => $this->actor->name,
            'actor_username' => $this->actor->username,
            'track_id' => $this->track->id,
            'track_slug' => $this->track->slug,
            'track_title' => $this->track->title,
            // Track owner's username so the notification
            // page can build the
            // /u/{user}/track/{slug} link without
            // re-querying the track on every render.
            'track_owner_username' => $this->track->user->username,
            'comment_id' => $this->comment->id,
            'comment_excerpt' => mb_substr($this->comment->body, 0, 140),
        ]);
    }
}
