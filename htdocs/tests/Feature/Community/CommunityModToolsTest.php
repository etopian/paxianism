<?php

declare(strict_types=1);

namespace Tests\Feature\Community;

use App\Enums\CommunityModAction;
use App\Enums\CommunityRole;
use App\Livewire\Communities\Actions\ModAction;
use App\Models\Community;
use App\Models\CommunityBan;
use App\Models\CommunityComment;
use App\Models\CommunityMember;
use App\Models\CommunityPost;
use App\Models\User;
use App\Notifications\CommunityBanned;
use App\Notifications\CommunityPostRemoved;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Support\PersonaTest;
use Tests\TestCase;

/**
 * Tests for the moderator action set.
 * Pins:
 *  - Permission check: every action
 *    requires the right CommunityPermission
 *    on the actor.
 *  - Audit log: every successful action
 *    writes a row to community_mod_log
 *    with the actor + target + reason.
 *  - Notification: ban and post-removal
 *    fire the right notifications.
 *  - Owner protection: the owner cannot
 *    be banned, demoted, or un-modded.
 */
class CommunityModToolsTest extends TestCase
{
    use RefreshDatabase;

    public function test_mod_can_pin_a_post(): void
    {
        $community = Community::factory()->create();
        $mod = User::factory()->create();
        CommunityMember::create([
            'community_id' => $community->id, 'user_id' => $mod->id,
            'role' => CommunityRole::Moderator->value, 'joined_at' => now(),
        ]);
        $post = CommunityPost::factory()->create(['community_id' => $community->id]);
        $this->actingAs($mod);

        (new ModAction)->pinPost($post);

        $this->assertTrue($post->fresh()->is_pinned);
        $this->assertDatabaseHas('community_mod_logs', [
            'community_id' => $community->id,
            'actor_id' => $mod->id,
            'action' => CommunityModAction::PinPost->value,
            'target_type' => 'post',
            'target_id' => $post->id,
        ]);
    }

    public function test_mod_can_unpin_a_post(): void
    {
        $community = Community::factory()->create();
        $mod = User::factory()->create();
        CommunityMember::create([
            'community_id' => $community->id, 'user_id' => $mod->id,
            'role' => CommunityRole::Moderator->value, 'joined_at' => now(),
        ]);
        $post = CommunityPost::factory()->pinned()->create(['community_id' => $community->id]);
        $this->actingAs($mod);

        (new ModAction)->unpinPost($post);

        $this->assertFalse($post->fresh()->is_pinned);
        $this->assertDatabaseHas('community_mod_logs', [
            'action' => CommunityModAction::UnpinPost->value,
        ]);
    }

    public function test_mod_can_lock_comments_on_a_post(): void
    {
        $community = Community::factory()->create();
        $mod = User::factory()->create();
        CommunityMember::create([
            'community_id' => $community->id, 'user_id' => $mod->id,
            'role' => CommunityRole::Moderator->value, 'joined_at' => now(),
        ]);
        $post = CommunityPost::factory()->create(['community_id' => $community->id]);
        $this->actingAs($mod);

        (new ModAction)->lockComments($post);

        $this->assertTrue($post->fresh()->is_locked);
        $this->assertDatabaseHas('community_mod_logs', [
            'action' => CommunityModAction::LockComments->value,
        ]);
    }

    public function test_mod_can_remove_a_post(): void
    {
        $community = Community::factory()->create();
        $mod = User::factory()->create();
        $author = User::factory()->create();
        CommunityMember::create([
            'community_id' => $community->id, 'user_id' => $mod->id,
            'role' => CommunityRole::Moderator->value, 'joined_at' => now(),
        ]);
        $post = CommunityPost::factory()->create([
            'community_id' => $community->id, 'persona_id' => PersonaTest::personaOf($author)->id,
        ]);
        $this->actingAs($mod);

        (new ModAction)->removePost($post, 'spam');

        $fresh = $post->fresh();
        $this->assertTrue($fresh->isRemoved());
        $this->assertSame($mod->id, $fresh->removed_by);
        $this->assertDatabaseHas('community_mod_logs', [
            'action' => CommunityModAction::RemovePost->value,
            'reason' => 'spam',
        ]);
        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $author->id,
            'type' => CommunityPostRemoved::class,
        ]);
    }

    public function test_mod_can_restore_a_removed_post(): void
    {
        $community = Community::factory()->create();
        $mod = User::factory()->create();
        CommunityMember::create([
            'community_id' => $community->id, 'user_id' => $mod->id,
            'role' => CommunityRole::Moderator->value, 'joined_at' => now(),
        ]);
        $post = CommunityPost::factory()->removed()->create(['community_id' => $community->id]);
        $this->actingAs($mod);

        (new ModAction)->restorePost($post);

        $this->assertFalse($post->fresh()->isRemoved());
        $this->assertDatabaseHas('community_mod_logs', [
            'action' => CommunityModAction::RestorePost->value,
        ]);
    }

    public function test_mod_can_remove_a_comment(): void
    {
        $community = Community::factory()->create();
        $mod = User::factory()->create();
        CommunityMember::create([
            'community_id' => $community->id, 'user_id' => $mod->id,
            'role' => CommunityRole::Moderator->value, 'joined_at' => now(),
        ]);
        $post = CommunityPost::factory()->create(['community_id' => $community->id]);
        $comment = CommunityComment::factory()->create(['post_id' => $post->id]);
        $this->actingAs($mod);

        (new ModAction)->removeComment($comment);

        $this->assertTrue($comment->fresh()->isRemoved());
        $this->assertDatabaseHas('community_mod_logs', [
            'action' => CommunityModAction::RemoveComment->value,
        ]);
    }

    public function test_mod_can_ban_a_user(): void
    {
        $community = Community::factory()->create();
        $mod = User::factory()->create();
        $target = User::factory()->create();
        CommunityMember::create([
            'community_id' => $community->id, 'user_id' => $mod->id,
            'role' => CommunityRole::Moderator->value, 'joined_at' => now(),
        ]);
        $this->actingAs($mod);

        (new ModAction)->banUser($community, $target, 'spam');

        $this->assertTrue($community->userIsBanned($target));
        $this->assertDatabaseHas('community_bans', [
            'community_id' => $community->id,
            'user_id' => $target->id,
            'banned_by' => $mod->id,
            'reason' => 'spam',
        ]);
        $this->assertDatabaseHas('community_mod_logs', [
            'action' => CommunityModAction::BanUser->value,
        ]);
        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $target->id,
            'type' => CommunityBanned::class,
        ]);
    }

    public function test_owner_cannot_be_banned(): void
    {
        $community = Community::factory()->create();
        $admin = User::factory()->create();
        CommunityMember::create([
            'community_id' => $community->id, 'user_id' => $admin->id,
            'role' => CommunityRole::Admin->value, 'joined_at' => now(),
        ]);
        $this->actingAs($admin);

        $result = (new ModAction)->banUser($community, $community->owner);

        $this->assertFalse($result);
        $this->assertDatabaseCount('community_bans', 0);
    }

    public function test_mod_can_unban_a_user(): void
    {
        $community = Community::factory()->create();
        $mod = User::factory()->create();
        $target = User::factory()->create();
        CommunityMember::create([
            'community_id' => $community->id, 'user_id' => $mod->id,
            'role' => CommunityRole::Moderator->value, 'joined_at' => now(),
        ]);
        CommunityBan::create([
            'community_id' => $community->id, 'user_id' => $target->id,
            'banned_by' => $mod->id, 'reason' => 'spam',
        ]);
        $this->actingAs($mod);

        (new ModAction)->unbanUser($community, $target);

        $this->assertFalse($community->userIsBanned($target));
        $this->assertDatabaseHas('community_mod_logs', [
            'action' => CommunityModAction::UnbanUser->value,
        ]);
    }

    public function test_temporary_ban_auto_expires(): void
    {
        $community = Community::factory()->create();
        $target = User::factory()->create();
        CommunityBan::create([
            'community_id' => $community->id, 'user_id' => $target->id,
            'banned_by' => $community->owner_id,
            'expires_at' => Carbon::now()->subDay(),
        ]);

        // An expired ban is treated as
        // "not banned" by userIsBanned.
        $this->assertFalse($community->userIsBanned($target));
    }

    public function test_owner_can_promote_a_user_to_moderator(): void
    {
        $community = Community::factory()->create();
        $target = User::factory()->create();
        CommunityMember::create([
            'community_id' => $community->id, 'user_id' => $target->id,
            'role' => CommunityRole::Member->value, 'joined_at' => now(),
        ]);
        $this->actingAs($community->owner);

        (new ModAction)->promoteModerator($community, $target);

        $this->assertSame(
            CommunityRole::Moderator,
            $community->fresh()->userRole($target)
        );
        $this->assertDatabaseHas('community_mod_logs', [
            'action' => CommunityModAction::PromoteModerator->value,
        ]);
    }

    public function test_owner_can_demote_a_moderator(): void
    {
        $community = Community::factory()->create();
        $mod = User::factory()->create();
        CommunityMember::create([
            'community_id' => $community->id, 'user_id' => $mod->id,
            'role' => CommunityRole::Moderator->value, 'joined_at' => now(),
        ]);
        $this->actingAs($community->owner);

        (new ModAction)->demoteModerator($community, $mod);

        $this->assertSame(
            CommunityRole::Member,
            $community->fresh()->userRole($mod)
        );
        $this->assertDatabaseHas('community_mod_logs', [
            'action' => CommunityModAction::DemoteModerator->value,
        ]);
    }

    public function test_owner_cannot_be_demoted(): void
    {
        $community = Community::factory()->create();
        $admin = User::factory()->create();
        CommunityMember::create([
            'community_id' => $community->id, 'user_id' => $admin->id,
            'role' => CommunityRole::Admin->value, 'joined_at' => now(),
        ]);
        $this->actingAs($admin);

        $result = (new ModAction)->demoteModerator($community, $community->owner);

        $this->assertFalse($result);
    }

    public function test_non_mod_cannot_pin_a_post(): void
    {
        $community = Community::factory()->create();
        $stranger = User::factory()->create();
        $post = CommunityPost::factory()->create(['community_id' => $community->id]);
        $this->actingAs($stranger);

        $result = (new ModAction)->pinPost($post);

        $this->assertFalse($result);
        $this->assertFalse($post->fresh()->is_pinned);
        $this->assertDatabaseCount('community_mod_logs', 0);
    }

    public function test_owner_can_update_settings(): void
    {
        $community = Community::factory()->create();
        $this->actingAs($community->owner);

        (new ModAction)->updateSettings(
            $community,
            ['allow_voting' => false, 'comment_max_depth' => 3],
            reason: 'new policy',
        );

        $fresh = $community->fresh();
        $this->assertFalse($fresh->allowVoting());
        $this->assertSame(3, $fresh->commentMaxDepth());
        $this->assertDatabaseHas('community_mod_logs', [
            'action' => CommunityModAction::UpdateSettings->value,
        ]);
    }

    public function test_guest_cannot_perform_any_mod_action(): void
    {
        $community = Community::factory()->create();
        $post = CommunityPost::factory()->create(['community_id' => $community->id]);

        $this->assertFalse((new ModAction)->pinPost($post));
        $this->assertFalse((new ModAction)->removePost($post));
        $this->assertFalse((new ModAction)->banUser($community, User::factory()->create()));
        $this->assertDatabaseCount('community_mod_logs', 0);
    }
}
