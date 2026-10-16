<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Community;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * Notification fired when a mod bans a
 * user from a community. The recipient
 * is the banned user.
 */
class CommunityBanned extends Notification
{
    use Queueable;

    public function __construct(
        public User $banner,
        public Community $community,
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
            'type' => 'community_banned',
            'banner_id' => $this->banner->id,
            'banner_username' => $this->banner->username,
            'community_id' => $this->community->id,
            'community_slug' => $this->community->slug,
            'community_name' => $this->community->name,
            'reason' => $this->reason,
        ];
    }
}
