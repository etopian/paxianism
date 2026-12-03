<?php

declare(strict_types=1);

namespace App\Livewire\Communities\Actions;

use App\Models\Community;
use App\Models\CommunityComment;
use App\Models\CommunityCommentVote;
use App\Models\CommunityPost;
use App\Models\CommunityPostVote;
use App\Models\User;
use App\Notifications\CommunityCommentVoted;
use App\Notifications\CommunityPostVoted;
use App\Support\Throttle;
use Illuminate\Support\Facades\Auth;

/**
 * Vote on a community post or comment.
 * One row per (user, target) with `value`
 * of -1 or +1; toggling direction is
 * implemented as `update(value)` (not
 * delete + create) so the `updated`
 * boot hook on the vote model swaps the
 * score correctly.
 *
 * Idempotency: voting the same direction
 * twice removes the vote (Reddit
 * behaviour). The unique index on
 * (post_id, user_id) -- or
 * (comment_id, user_id) -- guarantees
 * the row count stays at one per user
 * per target.
 *
 * Banned users cannot vote. The
 * `Community::userIsBanned()` helper
 * is the same one used by the post /
 * comment routes, so the rule is
 * consistent across the feature.
 *
 * Voting is also blocked if the
 * community's `allow_voting` setting
 * is off. Owners / admins can disable
 * voting as a moderation tool (e.g.
 * during a brigading event).
 *
 * For guests (no `Auth::id()`), the
 * action is a silent no-op. The calling
 * Livewire component is expected to
 * redirect to /login before dispatching
 * the action; we don't throw because
 * the button may be wired up as a
 * `wire:click` handler without
 * try/catching the exception in the
 * view.
 *
 * Vote notifications: a notification
 * is fired on the first upvote from a
 * given voter (rate-limited to 1 per
 * voter per target per 24h to prevent
 * notification spam). Downvotes do NOT
 * fire a notification (Reddit
 * convention). The notification firing
 * happens AFTER the vote row is created
 * so the in-memory state is consistent
 * with the DB.
 */
class Vote
{
    /**
     * Cast a vote on a post.
     *
     * `$value` must be -1, 0, or +1.
     * 0 means "remove my vote".
     */
    public function onPost(CommunityPost $post, int $value): ?int
    {
        $userId = Auth::id();
        if ($userId === null) {
            return null;
        }

        // Rate limit: 60 votes a minute per user.
        Throttle::hit('community-votes:'.$userId, 60, 60);

        $community = $post->community;

        if ($community->userIsBanned(Auth::user())) {
            return null;
        }

        if (! $community->allowVoting()) {
            return null;
        }

        if (! in_array($value, [-1, 0, 1], true)) {
            return null;
        }

        // Voting on your own post is
        // allowed (no restriction in
        // the data model) but we skip
        // the notification -- the
        // author doesn't need to be
        // told they voted on their
        // own post.
        $existing = CommunityPostVote::query()
            ->where('post_id', $post->id)
            ->where('user_id', $userId)
            ->first();

        if ($value === 0) {
            if ($existing !== null) {
                $existing->delete();
            }

            return 0;
        }

        if ($existing === null) {
            $vote = CommunityPostVote::create([
                'post_id' => $post->id,
                'user_id' => $userId,
                'value' => $value,
            ]);

            if ($value === 1 && $post->user_id !== $userId) {
                $this->notifyPostVote($post, (int) $userId);
            }

            return $value;
        }

        if ($existing->value === $value) {
            // Toggling the same direction
            // twice removes the vote.
            $existing->delete();

            return 0;
        }

        $existing->update(['value' => $value]);

        if ($value === 1 && $post->user_id !== $userId) {
            $this->notifyPostVote($post, (int) $userId);
        }

        return $value;
    }

    /**
     * Cast a vote on a comment.
     */
    public function onComment(CommunityComment $comment, int $value): ?int
    {
        $userId = Auth::id();
        if ($userId === null) {
            return null;
        }

        // Rate limit: 60 votes a minute per user.
        Throttle::hit('community-votes:'.$userId, 60, 60);

        $community = $comment->post->community;

        if ($community->userIsBanned(Auth::user())) {
            return null;
        }

        if (! $community->allowVoting()) {
            return null;
        }

        if (! in_array($value, [-1, 0, 1], true)) {
            return null;
        }

        $existing = CommunityCommentVote::query()
            ->where('comment_id', $comment->id)
            ->where('user_id', $userId)
            ->first();

        if ($value === 0) {
            if ($existing !== null) {
                $existing->delete();
            }

            return 0;
        }

        if ($existing === null) {
            $vote = CommunityCommentVote::create([
                'comment_id' => $comment->id,
                'user_id' => $userId,
                'value' => $value,
            ]);

            if ($value === 1 && $comment->user_id !== $userId) {
                $this->notifyCommentVote($comment, (int) $userId);
            }

            return $value;
        }

        if ($existing->value === $value) {
            $existing->delete();

            return 0;
        }

        $existing->update(['value' => $value]);

        if ($value === 1 && $comment->user_id !== $userId) {
            $this->notifyCommentVote($comment, (int) $userId);
        }

        return $value;
    }

    /**
     * Rate-limited notification: fire a
     * CommunityPostVoted notification at
     * most once per (voter, post) per
     * 24h. The check is done by
     * inspecting the existing
     * `notifications` table -- the
     * standard Laravel notification
     * storage doesn't deduplicate, so
     * we add a lightweight guard.
     */
    private function notifyPostVote(CommunityPost $post, int $voterId): void
    {
        $recent = $post->user->notifications()
            ->where('type', CommunityPostVoted::class)
            ->where('created_at', '>', now()->subDay())
            ->get()
            ->contains(function ($notification) use ($voterId, $post): bool {
                $data = $notification->data;

                return ($data['voter_id'] ?? null) === $voterId
                    && ($data['post_id'] ?? null) === $post->id;
            });

        if (! $recent) {
            $post->user->notify(new CommunityPostVoted(
                voter: User::find($voterId),
                post: $post,
            ));
        }
    }

    /**
     * Same rate-limiting pattern as
     * notifyPostVote, for comments.
     */
    private function notifyCommentVote(CommunityComment $comment, int $voterId): void
    {
        $recent = $comment->user->notifications()
            ->where('type', CommunityCommentVoted::class)
            ->where('created_at', '>', now()->subDay())
            ->get()
            ->contains(function ($notification) use ($voterId, $comment): bool {
                $data = $notification->data;

                return ($data['voter_id'] ?? null) === $voterId
                    && ($data['comment_id'] ?? null) === $comment->id;
            });

        if (! $recent) {
            $comment->user->notify(new CommunityCommentVoted(
                voter: User::find($voterId),
                comment: $comment,
            ));
        }
    }
}
