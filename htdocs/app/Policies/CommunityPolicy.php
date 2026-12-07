<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\CommunityPermission;
use App\Models\Community;
use App\Models\User;

/**
 * Authorization for the communities.
 *
 * A community carries its OWN role ladder (`App\Enums\CommunityRole`:
 * owner, admin, moderator, member) and its own permission set
 * (`App\Enums\CommunityPermission`). Both are read HERE -- the
 * policy is the only place that asks `Community::userCan()`.
 *
 * A guest never reaches a policy: the community pages answer with
 * the guest view (a silent no-op, or the "sign in to continue"
 * modal), not with a 403.
 */
class CommunityPolicy extends Policy
{
    /**
     * Whether the viewer may SEE the community.
     */
    public function view(?User $user, Community $community): bool
    {
        if (! $community->is_private) {
            return true;
        }

        return $user !== null && $community->userRole($user) !== null;
    }

    /**
     * Whether the account may create a community.
     */
    public function create(User $user): bool
    {
        return true;
    }

    /**
     * Whether the account may edit the community's profile.
     */
    public function update(User $user, Community $community): bool
    {
        return $community->userCan($user, CommunityPermission::UpdateCommunity);
    }

    /**
     * Whether the account may post in the community.
     *
     * The feed is open: every signed-in account may post, and the
     * only rule is the ban.
     */
    public function post(User $user, Community $community): bool
    {
        return ! $community->userIsBanned($user);
    }

    /**
     * Whether the account may comment on a post.
     */
    public function comment(User $user, Community $community): bool
    {
        return ! $community->userIsBanned($user);
    }

    /**
     * Whether the account may vote on a post.
     */
    public function vote(User $user, Community $community): bool
    {
        return ! $community->userIsBanned($user);
    }

    /**
     * Whether the account may subscribe to (or leave) the community.
     */
    public function subscribe(User $user, Community $community): bool
    {
        return ! $community->userIsBanned($user);
    }

    /**
     * Whether the account may moderate the community (pin a post,
     * lock the comments, remove content, ban a member, manage the
     * moderators).
     */
    public function moderate(User $user, Community $community): bool
    {
        return $community->userIsMod($user);
    }

    /**
     * Whether the account may pin / unpin a post.
     */
    public function pinPost(User $user, Community $community): bool
    {
        return $community->userCan($user, CommunityPermission::PinPost);
    }

    /**
     * Whether the account may lock / unlock the comments of a post.
     */
    public function lockComments(User $user, Community $community): bool
    {
        return $community->userCan($user, CommunityPermission::LockComments);
    }

    /**
     * Whether the account may remove / restore a post or a comment.
     */
    public function removeContent(User $user, Community $community): bool
    {
        return $community->userCan($user, CommunityPermission::RemoveContent);
    }

    /**
     * Whether the account may ban / unban a member.
     */
    public function banUsers(User $user, Community $community): bool
    {
        return $community->userCan($user, CommunityPermission::BanUsers);
    }

    /**
     * Whether the account may read the moderation log.
     */
    public function viewModLog(User $user, Community $community): bool
    {
        return $community->userCan($user, CommunityPermission::ViewModLog);
    }

    /**
     * Whether the account may read the ban list.
     */
    public function viewBanned(User $user, Community $community): bool
    {
        return $community->userIsAdmin($user);
    }

    /**
     * Whether the account may manage the moderators (the admin-only
     * corner of the moderation tools).
     */
    public function manageMods(User $user, Community $community): bool
    {
        return $community->userCan($user, CommunityPermission::ManageMods);
    }
}
