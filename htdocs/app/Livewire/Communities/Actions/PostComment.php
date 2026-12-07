<?php

declare(strict_types=1);

namespace App\Livewire\Communities\Actions;

use App\Models\CommunityComment;
use App\Models\CommunityPost;
use App\Notifications\CommunityCommentReplied;
use App\Notifications\CommunityPostCommented;
use App\Support\ActingPersona;
use App\Support\Throttle;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Submit a new comment on a community post.
 * The action is the single mutation point
 * for the comment composer; the Livewire
 * form (rendered on the post page in
 * Phase 5) calls `execute($postId, $body,
 * $parentId)` and surfaces validation
 * errors via the standard `$errors` bag.
 *
 * Validation:
 *  - `body` is required, a string,
 *    max 2000 chars.
 *  - `parent_id` (if given) must
 *    reference a comment on the same
 *    post.
 *  - The post must not be locked
 *    (`is_locked = true`).
 *  - The community must not have
 *    `allow_comments = false`.
 *  - The user must not be banned
 *    from the community.
 *  - The depth of the new comment
 *    must not exceed the community's
 *    `comment_max_depth` setting.
 *
 * Notifications:
 *  - A `CommunityPostCommented`
 *    notification fires on the post
 *    author (unless the commenter is
 *    the post author).
 *  - A `CommunityCommentReplied`
 *    notification fires on the parent
 *    comment author (if `parent_id`
 *    is set AND the reply is from a
 *    different user than the parent
 *    author).
 *
 * Counter cache: the
 * `CommunityComment::boot()` `created`
 * listener increments
 * `community_posts.comments_count`
 * and updates `last_activity_at`. We
 * don't need to do anything here.
 */
class PostComment
{
    public function execute(CommunityPost $post, string $body, ?int $parentId = null): CommunityComment
    {
        $userId = Auth::id();
        if ($userId === null) {
            throw ValidationException::withMessages(['body' => 'You must be signed in to comment.']);
        }

        $community = $post->community;

        if (! $community->allowComments()) {
            throw ValidationException::withMessages(['body' => 'Comments are disabled in this community.']);
        }

        // The rule lives in the policy (`CommunityPostPolicy::comment`):
        // a banned member may not comment, and a locked thread takes
        // no more comments.
        if (! Gate::forUser(Auth::user())->allows('comment', $post)) {
            if ($community->userIsBanned(Auth::user())) {
                throw ValidationException::withMessages(['body' => 'You are banned from this community.']);
            }

            throw ValidationException::withMessages(['body' => 'Comments are locked on this post.']);
        }

        $body = trim($body);
        if ($body === '') {
            throw ValidationException::withMessages(['body' => 'Comment body is required.']);
        }
        if (mb_strlen($body) > 2000) {
            throw ValidationException::withMessages(['body' => 'Comment body is too long (max 2000 characters).']);
        }

        $parent = null;
        if ($parentId !== null) {
            $parent = CommunityComment::find($parentId);
            if ($parent === null || $parent->post_id !== $post->id) {
                throw ValidationException::withMessages(['body' => 'Invalid parent comment.']);
            }
            if ($parent->depth >= $community->commentMaxDepth()) {
                throw ValidationException::withMessages(['body' => 'Maximum comment depth reached.']);
            }
        }

        // Rate limit: 10 comments a minute per user. The check sits
        // AFTER the validation so a rejected comment (empty body,
        // locked thread) doesn't burn the user's budget.
        Throttle::hit('community-comments:'.$userId, 10, 60);

        // The comment is posted AS the active persona; membership and
        // moderation stay on the account.
        $persona = ActingPersona::require('body', 'You need a persona to comment.');

        $comment = CommunityComment::create([
            'post_id' => $post->id,
            'persona_id' => $persona->id,
            'parent_id' => $parent?->id,
            'body' => $body,
        ]);

        // Notifications go to the managers of the post's persona.
        // Skip self-notifications (same persona).
        if ($post->persona_id !== $persona->id) {
            $post->persona->notifyManagers(new CommunityPostCommented(
                commenter: $persona,
                post: $post,
                comment: $comment,
            ), $persona);
        }

        if ($parent !== null && $parent->persona_id !== $persona->id) {
            $parent->persona->notifyManagers(new CommunityCommentReplied(
                replier: $persona,
                parent: $parent,
                reply: $comment,
            ), $persona);
        }

        return $comment;
    }
}
