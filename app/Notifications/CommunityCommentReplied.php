<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\CommunityComment;
use App\Models\Persona;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/**
 * Notification fired when a user replies
 * to another user's community comment.
 * The notification is sent to the parent
 * comment's author, not the post author
 * (the post author gets the
 * `CommunityPostCommented` notification
 * separately).
 */
class CommunityCommentReplied extends Notification
{
    use Queueable;

    public function __construct(
        public Persona $replier,
        public CommunityComment $parent,
        public CommunityComment $reply,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(User $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(User $notifiable): array
    {
        return [
            'type' => 'community_comment_replied',
            'replier_persona_id' => $this->replier->id,
            'replier_name' => $this->replier->name,
            'replier_slug' => $this->replier->slug,
            'parent_comment_id' => $this->parent->id,
            'reply_comment_id' => $this->reply->id,
            'post_id' => $this->parent->post_id,
            'community_slug' => $this->parent->post->community->slug,
            'reply_excerpt' => Str::limit($this->reply->body, 200),
        ];
    }
}
