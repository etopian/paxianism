<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Comment;
use App\Models\User;

/**
 * Authorization for the track comments.
 *
 * The question "may this persona comment on THAT track" is asked
 * about the TRACK (the record the visitor can see), so it lives in
 * `TrackPolicy::comment()`. This policy owns the COMMENT itself.
 */
class CommentPolicy extends Policy
{
    /**
     * Whether the account may delete the comment.
     *
     * The author may always take their own comment back; so may an
     * account that manages the track's persona.
     */
    public function delete(User $actor, Comment $comment): bool
    {
        if ($comment->persona->isManagedBy($actor)) {
            return true;
        }

        return $comment->track->persona->isManagedBy($actor);
    }
}
