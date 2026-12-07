<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * The discrete actions a user can be authorised to take
 * inside a community.
 *
 * Mirrors the TeamPermission pattern. Each permission is
 * checked by a single `Community::userCan(User, Permission)`
 * helper -- the policy classes and Livewire components
 * delegate to that helper rather than reading the role enum
 * directly, so changing the role->permission mapping in
 * `CommunityRole::permissions()` is the only place to
 * touch when adding a new role.
 */
enum CommunityPermission: string
{
    /** Edit the community's name, description, or settings. */
    case UpdateCommunity = 'update_community';

    /** Promote / demote moderators. */
    case ManageMods = 'manage_mods';

    /** Ban / unban users from the community. */
    case ManageBans = 'manage_bans';

    /** Remove / restore posts and comments. */
    case ManagePosts = 'manage_posts';

    /** Pin / unpin posts to the top of the feed. */
    case PinPost = 'pin_post';

    /** Lock / unlock comments on a post. */
    case LockComments = 'lock_comments';

    /** Ban / unban users. */
    case BanUsers = 'ban_users';

    /** Remove / restore content (the umbrella permission for the
     *  RemoveContent action; mod log records the specific action). */
    case RemoveContent = 'remove_content';

    /** View the mod log audit trail. */
    case ViewModLog = 'view_mod_log';

    /** Create posts and comments in the community. */
    case Post = 'post';
}
