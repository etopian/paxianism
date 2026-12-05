<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\CommunityComment;
use App\Models\Persona;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * Notification fired when a user upvotes
 * another user's community comment. Same
 * rate-limiting and Reddit-convention as
 * `CommunityPostVoted`.
 */
class CommunityCommentVoted extends Notification
{
    use Queueable;

    public function __construct(
        public Persona $voter,
        public CommunityComment $comment,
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
            'type' => 'community_comment_voted',
            'voter_persona_id' => $this->voter->id,
            'voter_name' => $this->voter->name,
            'voter_slug' => $this->voter->slug,
            'comment_id' => $this->comment->id,
            'post_id' => $this->comment->post_id,
            'community_slug' => $this->comment->post->community->slug,
        ];
    }
}
