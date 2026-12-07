<?php

declare(strict_types=1);

namespace App\Livewire\Communities\Actions;

use App\Enums\CommunityModAction;
use App\Models\CommunityModLog;
use App\Models\CommunityPost;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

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

        // The rule lives in the policy (`CommunityPostPolicy::delete`):
        // the community's moderators may delete any post, the
        // managers of the persona that wrote it may delete their own
        // (within the post's edit window).
        $isMod = $post->community->userIsMod($user);

        if (! Gate::forUser($user)->allows('delete', $post)) {
            return false;
        }

        if ($isMod) {
            // Soft delete: set removed_at,
            // log the action. The row
            // stays so the comment thread
            // is preserved.
            //
            // We delete the image file too
            // -- a removed post is not
            // restorable in the MVP, so the
            // file would otherwise sit on
            // disk forever as an orphan.
            $this->deleteImageIfPresent($post);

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

        if ($post->persona->isManagedBy($user) && $post->isEditableByAuthor()) {
            // Author hard delete: the row
            // is gone. The cascade FKs
            // remove votes and comments.
            // We delete the image file
            // BEFORE the row goes away so
            // the cleanup is symmetric with
            // the mod-remove flow (the file
            // is never orphaned, even if the
            // disk delete fails partway --
            // in which case the row's
            // `image_path` is also gone, so
            // no caller can still reference
            // it).
            $this->deleteImageIfPresent($post);
            $post->delete();

            return true;
        }

        return false;
    }

    /**
     * Delete the post's image file from the
     * public disk if one is attached. Called
     * from BOTH the author-delete and
     * mod-remove paths so an image is never
     * orphaned on disk after the post is
     * gone.
     *
     * The check is `Storage::exists($path)`,
     * not `$post->image_path` -- the row
     * could have an `image_path` set while
     * the file is missing (e.g. a manual
     * disk cleanup), and we don't want to
     * throw a Storage exception in that
     * case. `Storage::delete()` is
     * idempotent on a missing file.
     */
    private function deleteImageIfPresent(CommunityPost $post): void
    {
        if (! $post->hasImage()) {
            return;
        }

        $path = (string) $post->image_path;
        if (Storage::disk('public')->exists($path)) {
            Storage::disk('public')->delete($path);
        }
    }
}
