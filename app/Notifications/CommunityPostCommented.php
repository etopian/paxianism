<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\CommunityComment;
use App\Models\CommunityPost;
use App\Models\Persona;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/**
 * Notification fired when a user comments
 * on another user's community post.
 *
 * Mirrors the `TrackCommented` pattern:
 * a single notification carries enough
 * context (commenter, post, comment) for
 * the notifications index page to render
 * a useful preview.
 *
 * Storage: the `notifications` table
 * (Laravel's default). The `data` column
 * holds a JSON payload with the IDs and
 * slugs needed to render the notification
 * and link to the post.
 */
class CommunityPostCommented extends Notification
{
    use Queueable;

    public function __construct(
        public Persona $commenter,
        public CommunityPost $post,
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
            'type' => 'community_post_commented',
            'commenter_persona_id' => $this->commenter->id,
            'commenter_name' => $this->commenter->name,
            'commenter_slug' => $this->commenter->slug,
            'post_id' => $this->post->id,
            'community_slug' => $this->post->community->slug,
            'comment_id' => $this->comment->id,
            'comment_excerpt' => Str::limit($this->comment->body, 200),
        ];
    }
}
