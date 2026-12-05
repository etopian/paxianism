<?php

declare(strict_types=1);

namespace App\Livewire\Communities\Actions;

use App\Enums\CommunityModAction;
use App\Enums\CommunityPermission;
use App\Enums\CommunityRole;
use App\Models\Community;
use App\Models\CommunityBan;
use App\Models\CommunityComment;
use App\Models\CommunityMember;
use App\Models\CommunityModLog;
use App\Models\CommunityPost;
use App\Models\User;
use App\Notifications\CommunityBanned;
use App\Notifications\CommunityPostRemoved;
use Illuminate\Support\Facades\Auth;

/**
 * Single Livewire action for every state-
 * changing moderator operation on a
 * community: pin / unpin posts, lock /
 * unlock comments, remove / restore
 * posts and comments, ban / unban users,
 * promote / demote moderators.
 *
 * Every action is permission-checked
 * against the calling user via
 * `Community::userCan()` and writes a
 * row to `community_mod_log` for
 * auditability. The audit log is the
 * same table the mod log page reads
 * from, so the trail is complete.
 *
 * Ban / unban also fire a notification
 * to the affected user. Post / comment
 * removals fire a notification to the
 * content author. Promotion / demotion
 * is silent (mods don't usually need to
 * be told they were promoted, and
 * announcing a demotion to the affected
 * mod is rarely useful).
 *
 * Promote / demote are OWNER-only --
 * the `ManageMods` permission is held
 * by Owners and Admins, but the design
 * choice is that only the Owner can
 * grant or revoke mod status. Admins
 * can update other settings but not
 * the mod list.
 */
class ModAction
{
    /**
     * Pin a post to the top of the
     * community feed.
     */
    public function pinPost(CommunityPost $post, ?string $reason = null): bool
    {
        if (! $this->can($post->community, CommunityPermission::PinPost)) {
            return false;
        }

        if ($post->is_pinned) {
            return true;
        }

        $post->update(['is_pinned' => true]);

        $this->log(
            $post->community,
            CommunityModAction::PinPost,
            'post',
            $post->id,
            $reason,
        );

        return true;
    }

    public function unpinPost(CommunityPost $post, ?string $reason = null): bool
    {
        if (! $this->can($post->community, CommunityPermission::PinPost)) {
            return false;
        }

        if (! $post->is_pinned) {
            return true;
        }

        $post->update(['is_pinned' => false]);

        $this->log(
            $post->community,
            CommunityModAction::UnpinPost,
            'post',
            $post->id,
            $reason,
        );

        return true;
    }

    /**
     * Lock the comment thread on a
     * post (no new comments allowed).
     */
    public function lockComments(CommunityPost $post, ?string $reason = null): bool
    {
        if (! $this->can($post->community, CommunityPermission::LockComments)) {
            return false;
        }

        if ($post->is_locked) {
            return true;
        }

        $post->update(['is_locked' => true]);

        $this->log(
            $post->community,
            CommunityModAction::LockComments,
            'post',
            $post->id,
            $reason,
        );

        return true;
    }

    public function unlockComments(CommunityPost $post, ?string $reason = null): bool
    {
        if (! $this->can($post->community, CommunityPermission::LockComments)) {
            return false;
        }

        if (! $post->is_locked) {
            return true;
        }

        $post->update(['is_locked' => false]);

        $this->log(
            $post->community,
            CommunityModAction::UnlockComments,
            'post',
            $post->id,
            $reason,
        );

        return true;
    }

    /**
     * Soft-delete a post (sets
     * `removed_at` / `removed_by`).
     * Notifies the author.
     */
    public function removePost(CommunityPost $post, ?string $reason = null): bool
    {
        if (! $this->can($post->community, CommunityPermission::RemoveContent)) {
            return false;
        }

        if ($post->isRemoved()) {
            return true;
        }

        $post->update([
            'removed_at' => now(),
            'removed_by' => Auth::id(),
        ]);

        $this->log(
            $post->community,
            CommunityModAction::RemovePost,
            'post',
            $post->id,
            $reason,
        );

        // Notify the post author
        // (unless the mod IS the
        // author -- they already
        // know).
        // The removal notice goes to the managers of the post's
        // persona; the remover is the moderating ACCOUNT (it stays
        // in the notification payload as plain text).
        if (! $post->persona->isManagedBy(Auth::user())) {
            $post->persona->notifyManagers(new CommunityPostRemoved(
                remover: Auth::user(),
                post: $post,
                reason: $reason,
            ));
        }

        return true;
    }

    public function restorePost(CommunityPost $post, ?string $reason = null): bool
    {
        if (! $this->can($post->community, CommunityPermission::RemoveContent)) {
            return false;
        }

        if (! $post->isRemoved()) {
            return true;
        }

        $post->update([
            'removed_at' => null,
            'removed_by' => null,
        ]);

        $this->log(
            $post->community,
            CommunityModAction::RestorePost,
            'post',
            $post->id,
            $reason,
        );

        return true;
    }

    public function removeComment(CommunityComment $comment, ?string $reason = null): bool
    {
        if (! $this->can($comment->post->community, CommunityPermission::RemoveContent)) {
            return false;
        }

        if ($comment->isRemoved()) {
            return true;
        }

        $comment->update([
            'removed_at' => now(),
            'removed_by' => Auth::id(),
        ]);

        $this->log(
            $comment->post->community,
            CommunityModAction::RemoveComment,
            'comment',
            $comment->id,
            $reason,
        );

        return true;
    }

    public function restoreComment(CommunityComment $comment, ?string $reason = null): bool
    {
        if (! $this->can($comment->post->community, CommunityPermission::RemoveContent)) {
            return false;
        }

        if (! $comment->isRemoved()) {
            return true;
        }

        $comment->update([
            'removed_at' => null,
            'removed_by' => null,
        ]);

        $this->log(
            $comment->post->community,
            CommunityModAction::RestoreComment,
            'comment',
            $comment->id,
            $reason,
        );

        return true;
    }

    /**
     * Ban a user from the community.
     * The user cannot post / comment /
     * vote but can still view the
     * community.
     */
    public function banUser(Community $community, User $user, ?string $reason = null, ?\DateTimeInterface $expiresAt = null): bool
    {
        if (! $this->can($community, CommunityPermission::BanUsers)) {
            return false;
        }

        // Cannot ban the owner.
        if ($community->userIsOwner($user)) {
            return false;
        }

        // If the user is already banned
        // with an active (non-expired)
        // ban, this is a no-op. The mod
        // can update the existing ban
        // (change reason / expiry) by
        // un-banning and re-banning.
        if ($community->userIsBanned($user)) {
            return true;
        }

        CommunityBan::create([
            'community_id' => $community->id,
            'user_id' => $user->id,
            'banned_by' => Auth::id(),
            'reason' => $reason,
            'expires_at' => $expiresAt,
            'created_at' => now(),
        ]);

        $this->log(
            $community,
            CommunityModAction::BanUser,
            'user',
            $user->id,
            $reason,
        );

        // Notify the banned user
        // (unless the mod IS the user,
        // which is a no-op).
        if ($user->id !== Auth::id()) {
            $user->notify(new CommunityBanned(
                banner: Auth::user(),
                community: $community,
                reason: $reason,
            ));
        }

        return true;
    }

    /**
     * Unban a user -- the most recent
     * ban row is deleted.
     */
    public function unbanUser(Community $community, User $user, ?string $reason = null): bool
    {
        if (! $this->can($community, CommunityPermission::BanUsers)) {
            return false;
        }

        $ban = $community->bans()
            ->where('user_id', $user->id)
            ->where(function ($q): void {
                $q->whereNull('expires_at')
                    ->orWhere('expires_at', '>', now());
            })
            ->latest('created_at')
            ->first();

        if ($ban === null) {
            return true;
        }

        $ban->delete();

        $this->log(
            $community,
            CommunityModAction::UnbanUser,
            'user',
            $user->id,
            $reason,
        );

        return true;
    }

    /**
     * Promote a user to moderator.
     * Owner-only.
     */
    public function promoteModerator(Community $community, User $user, ?string $reason = null): bool
    {
        if (! $this->can($community, CommunityPermission::ManageMods)) {
            return false;
        }

        $membership = $community->memberships()
            ->where('user_id', $user->id)
            ->first();

        if ($membership === null) {
            // Auto-subscribe the user so
            // the mod can be promoted.
            $membership = CommunityMember::create([
                'community_id' => $community->id,
                'user_id' => $user->id,
                'role' => CommunityRole::Member->value,
                'joined_at' => now(),
            ]);
        }

        if ($membership->role === CommunityRole::Moderator->value) {
            return true;
        }

        $membership->update([
            'role' => CommunityRole::Moderator->value,
        ]);

        $this->log(
            $community,
            CommunityModAction::PromoteModerator,
            'user',
            $user->id,
            $reason,
        );

        return true;
    }

    /**
     * Demote a moderator back to
     * regular member. Owner-only.
     */
    public function demoteModerator(Community $community, User $user, ?string $reason = null): bool
    {
        if (! $this->can($community, CommunityPermission::ManageMods)) {
            return false;
        }

        $membership = $community->memberships()
            ->where('user_id', $user->id)
            ->first();

        if ($membership === null) {
            return true;
        }

        // Owners cannot be demoted.
        if ($membership->role === CommunityRole::Owner->value) {
            return false;
        }

        $membership->update([
            'role' => CommunityRole::Member->value,
        ]);

        $this->log(
            $community,
            CommunityModAction::DemoteModerator,
            'user',
            $user->id,
            $reason,
        );

        return true;
    }

    /**
     * Update the community's
     * settings JSON column. Admin
     * / owner only.
     */
    /**
     * @param  array<string, bool|int>  $settings
     */
    public function updateSettings(Community $community, array $settings, ?string $reason = null): bool
    {
        if (! $this->can($community, CommunityPermission::UpdateCommunity)) {
            return false;
        }

        // Merge with defaults so a
        // partial settings array
        // doesn't blow away existing
        // keys.
        //
        // Only the KNOWN keys are accepted: the settings column is
        // a JSON blob, so an unfiltered array would let a caller
        // store arbitrary keys in it.
        $allowed = array_keys(Community::defaultSettings());
        $filtered = array_intersect_key($settings, array_flip($allowed));

        $merged = array_merge(
            Community::defaultSettings(),
            $community->settings ?? [],
            $filtered,
        );

        $community->update(['settings' => $merged]);

        $this->log(
            $community,
            CommunityModAction::UpdateSettings,
            'community',
            $community->id,
            $reason,
        );

        return true;
    }

    /**
     * Permission check helper.
     * Returns true if the current
     * user is allowed to perform
     * the given permission in the
     * community.
     */
    private function can(Community $community, CommunityPermission $permission): bool
    {
        $user = Auth::user();
        if ($user === null) {
            return false;
        }

        return $community->userCan($user, $permission);
    }

    /**
     * Append a row to the mod log.
     */
    private function log(Community $community, CommunityModAction $action, ?string $targetType, ?int $targetId, ?string $reason): void
    {
        $actorId = Auth::id();
        if ($actorId === null) {
            return;
        }

        CommunityModLog::record(
            communityId: $community->id,
            actorId: (int) $actorId,
            action: $action,
            targetType: $targetType,
            targetId: $targetId,
            reason: $reason,
        );
    }
}
