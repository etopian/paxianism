<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\CommunityPost;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

/**
 * Authorization for a community post.
 *
 * A post belongs to a COMMUNITY (where it may be posted, commented
 * on and voted for) and to a PERSONA (the identity that wrote it).
 * The community's own rules live in `CommunityPolicy`; this policy
 * answers the questions about the post itself.
 */
class CommunityPostPolicy extends Policy
{
    /**
     * Whether the viewer may SEE the post.
     *
     * A removed post stays visible to the community's moderators
     * (the mod log and the thread structure have to stay readable)
     * and to the account that wrote it.
     */
    public function view(?User $user, CommunityPost $post): bool
    {
        if (! $post->isRemoved()) {
            return true;
        }

        if ($user === null) {
            return false;
        }

        return $post->persona->isManagedBy($user)
            || $post->community->userIsMod($user);
    }

    /**
     * Whether the account may delete the post.
     *
     * Two groups may: the account that manages the persona that
     * wrote it (within the edit window the post itself defines) and
     * the community's moderators (at any time).
     */
    public function delete(User $user, CommunityPost $post): bool
    {
        if ($post->community->userIsMod($user)) {
            return true;
        }

        return $post->persona->isManagedBy($user) && $post->isEditableByAuthor();
    }

    /**
     * Whether the account may comment on the post.
     */
    public function comment(User $user, CommunityPost $post): bool
    {
        if ($post->isRemoved() || $post->is_locked) {
            return false;
        }

        return Gate::forUser($user)->allows('comment', $post->community);
    }

    /**
     * Whether the account may vote on the post.
     */
    public function vote(User $user, CommunityPost $post): bool
    {
        if ($post->isRemoved()) {
            return false;
        }

        return Gate::forUser($user)->allows('vote', $post->community);
    }
}
