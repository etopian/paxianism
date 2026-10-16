<?php

declare(strict_types=1);

namespace App\Livewire\Communities\Actions;

use App\Enums\CommunityModAction;
use App\Models\CommunityModLog;
use App\Models\CommunityPost;
use Illuminate\Support\Facades\Auth;

/**
 * Delete a community post. Used by both
 * the author (within the 15-minute edit
 * window) and by moderators (any time).
 *
 * Author flow: a regular user can only
 * delete their own post, and only
 * within 15 minutes of creation. The
 * `CommunityPost::isEditableByAuthor()`
 * helper enforces the time window
 * (mod-removed posts are also not
 * editable).
 *
 * Mod flow: any moderator (Owner /
 * Admin / Moderator) can delete any
 * post. The mod log row records the
 * action so the audit trail is
 * complete.
 *
 * Hard delete vs soft delete: author
 * deletions are HARD (the row goes
 * away) because there's no audit
 * reason to keep it. Mod deletions
 * are SOFT (`removed_at` is set) so
 * the comment thread structure is
 * preserved -- the comments remain
 * visible, just under "[removed]"
 * placeholders.
 */
class DeletePost
{
    public function delete(CommunityPost $post): bool
    {
        $user = Auth::user();
        if ($user === null) {
            return false;
        }

        $isAuthor = $post->user_id === $user->id;
        $isMod = $post->community->userIsMod($user);

        if ($isMod) {
            // Soft delete: set removed_at,
            // log the action. The row
            // stays so the comment thread
            // is preserved.
            $post->update([
                'removed_at' => now(),
                'removed_by' => $user->id,
            ]);

            CommunityModLog::record(
                communityId: $post->community_id,
                actorId: $user->id,
                action: CommunityModAction::RemovePost,
                targetType: 'post',
                targetId: $post->id,
                reason: null,
            );

            return true;
        }

        if ($isAuthor && $post->isEditableByAuthor()) {
            // Author hard delete: the row
            // is gone. The cascade FKs
            // remove votes and comments.
            $post->delete();

            return true;
        }

        return false;
    }
}
