<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Every state-changing action a moderator can take on a
 * community. Each one writes a row to `community_mod_log`
 * for auditability.
 *
 * The string value of each case is persisted in the
 * `action` column of `community_mod_log`. Adding new cases
 * at the end of the enum is safe (existing rows are matched
 * by value, not by index); reordering or renaming is a
 * breaking change.
 */
enum CommunityModAction: string
{
    case PinPost = 'pin_post';
    case UnpinPost = 'unpin_post';
    case LockComments = 'lock_comments';
    case UnlockComments = 'unlock_comments';
    case RemovePost = 'remove_post';
    case RestorePost = 'restore_post';
    case RemoveComment = 'remove_comment';
    case RestoreComment = 'restore_comment';
    case BanUser = 'ban_user';
    case UnbanUser = 'unban_user';
    case PromoteModerator = 'promote_moderator';
    case DemoteModerator = 'demote_moderator';
    case UpdateSettings = 'update_settings';

    public function label(): string
    {
        return match ($this) {
            self::PinPost => 'Pinned post',
            self::UnpinPost => 'Unpinned post',
            self::LockComments => 'Locked comments',
            self::UnlockComments => 'Unlocked comments',
            self::RemovePost => 'Removed post',
            self::RestorePost => 'Restored post',
            self::RemoveComment => 'Removed comment',
            self::RestoreComment => 'Restored comment',
            self::BanUser => 'Banned user',
            self::UnbanUser => 'Unbanned user',
            self::PromoteModerator => 'Promoted moderator',
            self::DemoteModerator => 'Demoted moderator',
            self::UpdateSettings => 'Updated settings',
        };
    }

    /**
     * Whether this action is a "destructive" action (i.e.
     * removed content or banned a user). Used by the mod log
     * view to highlight destructive entries.
     */
    public function isDestructive(): bool
    {
        return match ($this) {
            self::RemovePost,
            self::RemoveComment,
            self::BanUser,
            self::DemoteModerator => true,
            default => false,
        };
    }
}
