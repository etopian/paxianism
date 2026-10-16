<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\CommunityPost;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * Notification fired when a user upvotes
 * another user's community post. Only
 * upvotes trigger this notification --
 * downvotes are silent (Reddit
 * convention).
 *
 * Rate-limited by the calling
 * `Vote::notifyPostVote()` action: at
 * most 1 per (voter, post) per 24h. The
 * notification storage is the standard
 * Laravel `notifications` table.
 */
class CommunityPostVoted extends Notification
{
    use Queueable;

    public function __construct(
        public User $voter,
        public CommunityPost $post,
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
            'type' => 'community_post_voted',
            'voter_id' => $this->voter->id,
            'voter_username' => $this->voter->username,
            'post_id' => $this->post->id,
            'community_slug' => $this->post->community->slug,
        ];
    }
}
