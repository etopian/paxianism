<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\CommunityComment;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

/**
 * Authorization for a community comment.
 *
 * A comment belongs to a post, and the post belongs to a community.
 * The community's rules live in `CommunityPolicy`; this policy
 * answers the questions about the comment itself.
 */
class CommunityCommentPolicy extends Policy
{
    /**
     * Whether the viewer may SEE the comment.
     */
    public function view(?User $user, CommunityComment $comment): bool
    {
        if (! $comment->isRemoved()) {
            return true;
        }

        if ($user === null) {
            return false;
        }

        return $comment->persona->isManagedBy($user)
            || $comment->post->community->userIsMod($user);
    }

    /**
     * Whether the account may vote on the comment.
     */
    public function vote(User $user, CommunityComment $comment): bool
    {
        if ($comment->isRemoved()) {
            return false;
        }

        return Gate::forUser($user)->allows('vote', $comment->post->community);
    }

    /**
     * Whether the account may delete the comment.
     *
     * The author (the account that manages the persona that wrote
     * it) and the community's moderators may.
     */
    public function delete(User $user, CommunityComment $comment): bool
    {
        if ($comment->post->community->userIsMod($user)) {
            return true;
        }

        return $comment->persona->isManagedBy($user);
    }
}
