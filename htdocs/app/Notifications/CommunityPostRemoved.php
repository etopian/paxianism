<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\CommunityPost;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * Notification fired when a mod removes
 * a community post. The recipient is the
 * post author.
 */
class CommunityPostRemoved extends Notification
{
    use Queueable;

    public function __construct(
        public User $remover,
        public CommunityPost $post,
        public ?string $reason = null,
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
            'type' => 'community_post_removed',
            'remover_id' => $this->remover->id,
            'remover_username' => $this->remover->username,
            'post_id' => $this->post->id,
            'community_slug' => $this->post->community->slug,
            'reason' => $this->reason,
        ];
    }
}
