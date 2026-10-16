<?php

declare(strict_types=1);

namespace Tests\Feature\Community;

use App\Enums\CommunityPermission;
use App\Enums\CommunityPostKind;
use App\Enums\CommunityRole;
use App\Models\Community;
use App\Models\CommunityMember;
use App\Models\CommunityPost;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Tests for the Community model: factory
 * invariants, slug generation, settings JSON
 * accessors, role helpers, and the
 * `subscribers_count` counter cache maintained
 * by the CommunityMember boot hook.
 *
 * These tests do NOT exercise the HTTP or
 * Livewire layer -- they're pure data-layer
 * contracts, runnable in milliseconds.
 */
class CommunityModelTest extends TestCase
{
    use RefreshDatabase;

    public function test_community_factory_creates_owner_membership_row(): void
    {
        $community = Community::factory()->create();

        $this->assertDatabaseHas('community_members', [
            'community_id' => $community->id,
            'user_id' => $community->owner_id,
            'role' => CommunityRole::Owner->value,
        ]);
        $this->assertSame(1, $community->fresh()->subscribers_count);
    }

    public function test_community_subscribers_count_increments_when_a_user_joins(): void
    {
        $community = Community::factory()->create();
        $joiner = User::factory()->create();

        CommunityMember::create([
            'community_id' => $community->id,
            'user_id' => $joiner->id,
            'role' => CommunityRole::Member->value,
            'joined_at' => now(),
        ]);

        $this->assertSame(2, $community->fresh()->subscribers_count);
    }

    public function test_community_subscribers_count_decrements_when_a_user_leaves(): void
    {
        $community = Community::factory()->create();
        $joiner = User::factory()->create();
        $membership = CommunityMember::create([
            'community_id' => $community->id,
            'user_id' => $joiner->id,
            'role' => CommunityRole::Member->value,
            'joined_at' => now(),
        ]);
        $this->assertSame(2, $community->fresh()->subscribers_count);

        $membership->delete();

        $this->assertSame(1, $community->fresh()->subscribers_count);
    }

    public function test_community_settings_are_seeded_from_defaults(): void
    {
        $community = Community::factory()->create();

        $this->assertTrue($community->allowTextPosts());
        $this->assertTrue($community->allowImagePosts());
        $this->assertTrue($community->allowLinkPosts());
        $this->assertTrue($community->allowVoting());
        $this->assertTrue($community->allowComments());
        $this->assertTrue($community->allowPostFlair());
        $this->assertFalse($community->requirePostFlair());
        $this->assertSame(5, $community->commentMaxDepth());
        $this->assertSame(0, $community->minAccountAgeDays());
    }

    public function test_community_settings_merges_with_defaults_for_missing_keys(): void
    {
        $community = Community::factory()->create([
            'settings' => ['allow_voting' => false], // partial: only one key
        ]);

        // The partial settings are merged with defaults,
        // so the stored `false` is preserved AND the
        // missing keys get their default values.
        $this->assertFalse($community->fresh()->allowVoting());
        $this->assertTrue($community->fresh()->allowTextPosts());
        $this->assertSame(5, $community->fresh()->commentMaxDepth());
    }

    public function test_allows_post_kind_helper_routes_by_kind(): void
    {
        $community = Community::factory()->withSettings([
            'allow_text_posts' => true,
            'allow_image_posts' => false,
            'allow_link_posts' => false,
        ])->create();

        $this->assertTrue($community->allowsPostKind(CommunityPostKind::Text));
        $this->assertFalse($community->allowsPostKind(CommunityPostKind::Image));
        $this->assertFalse($community->allowsPostKind(CommunityPostKind::Link));
    }

    public function test_user_role_returns_null_for_guests_and_non_members(): void
    {
        $community = Community::factory()->create();
        $stranger = User::factory()->create();

        $this->assertNull($community->userRole(null));
        $this->assertNull($community->userRole($stranger));
    }

    public function test_user_role_returns_owner_for_the_creator(): void
    {
        $community = Community::factory()->create();

        $this->assertSame(CommunityRole::Owner, $community->userRole($community->owner));
    }

    public function test_user_role_returns_member_for_a_regular_subscriber(): void
    {
        $community = Community::factory()->create();
        $joiner = User::factory()->create();
        CommunityMember::create([
            'community_id' => $community->id,
            'user_id' => $joiner->id,
            'role' => CommunityRole::Member->value,
            'joined_at' => now(),
        ]);

        $this->assertSame(CommunityRole::Member, $community->fresh()->userRole($joiner));
    }

    public function test_user_is_mod_returns_true_for_admin_moderator_and_owner(): void
    {
        $community = Community::factory()->create();
        $mod = User::factory()->create();
        $admin = User::factory()->create();
        $member = User::factory()->create();

        CommunityMember::create([
            'community_id' => $community->id, 'user_id' => $mod->id,
            'role' => CommunityRole::Moderator->value, 'joined_at' => now(),
        ]);
        CommunityMember::create([
            'community_id' => $community->id, 'user_id' => $admin->id,
            'role' => CommunityRole::Admin->value, 'joined_at' => now(),
        ]);
        CommunityMember::create([
            'community_id' => $community->id, 'user_id' => $member->id,
            'role' => CommunityRole::Member->value, 'joined_at' => now(),
        ]);

        $fresh = $community->fresh();
        $this->assertTrue($fresh->userIsMod($community->owner));
        $this->assertTrue($fresh->userIsMod($admin));
        $this->assertTrue($fresh->userIsMod($mod));
        $this->assertFalse($fresh->userIsMod($member));
        $this->assertFalse($fresh->userIsMod(null));
    }

    public function test_user_can_returns_true_for_the_owner_of_every_permission(): void
    {
        $community = Community::factory()->create();

        foreach (CommunityPermission::cases() as $permission) {
            $this->assertTrue(
                $community->userCan($community->owner, $permission),
                "Owner should be able to {$permission->value}"
            );
        }
    }

    public function test_user_can_returns_false_for_a_regular_member_for_non_post_permissions(): void
    {
        $community = Community::factory()->create();
        $member = User::factory()->create();
        CommunityMember::create([
            'community_id' => $community->id, 'user_id' => $member->id,
            'role' => CommunityRole::Member->value, 'joined_at' => now(),
        ]);

        $this->assertTrue($community->fresh()->userCan($member, CommunityPermission::Post));
        $this->assertFalse($community->fresh()->userCan($member, CommunityPermission::PinPost));
        $this->assertFalse($community->fresh()->userCan($member, CommunityPermission::BanUsers));
        $this->assertFalse($community->fresh()->userCan($member, CommunityPermission::ManageMods));
    }

    public function test_user_is_admin_distinguishes_admin_from_moderator(): void
    {
        $community = Community::factory()->create();
        $mod = User::factory()->create();
        $admin = User::factory()->create();
        CommunityMember::create([
            'community_id' => $community->id, 'user_id' => $mod->id,
            'role' => CommunityRole::Moderator->value, 'joined_at' => now(),
        ]);
        CommunityMember::create([
            'community_id' => $community->id, 'user_id' => $admin->id,
            'role' => CommunityRole::Admin->value, 'joined_at' => now(),
        ]);

        $fresh = $community->fresh();
        $this->assertTrue($fresh->userIsAdmin($admin));
        $this->assertFalse($fresh->userIsAdmin($mod));
    }

    public function test_route_key_is_slug(): void
    {
        $community = new Community();
        $this->assertSame('slug', $community->getRouteKeyName());
    }

    public function test_slug_is_generated_from_name_on_creation(): void
    {
        $owner = User::factory()->create();
        $community = Community::create([
            'name' => 'My Test Community',
            'owner_id' => $owner->id,
            'description' => 'Hello world',
        ]);

        $this->assertSame('my-test-community', $community->slug);
    }

    public function test_community_uses_cascade_fk_to_clean_up_memberships(): void
    {
        $community = Community::factory()->create();
        $joiner = User::factory()->create();
        CommunityMember::create([
            'community_id' => $community->id, 'user_id' => $joiner->id,
            'role' => CommunityRole::Member->value, 'joined_at' => now(),
        ]);

        $this->assertDatabaseCount('community_members', 2);

        $community->delete();

        $this->assertDatabaseCount('community_members', 0);
    }

    public function test_owner_relation_returns_the_user_record(): void
    {
        $community = Community::factory()->create();

        $this->assertNotNull($community->owner);
        $this->assertSame($community->owner_id, $community->owner->id);
    }

    public function test_subscribers_relation_returns_users_with_their_pivot(): void
    {
        $community = Community::factory()->create();
        $joiner = User::factory()->create();
        CommunityMember::create([
            'community_id' => $community->id, 'user_id' => $joiner->id,
            'role' => CommunityRole::Member->value, 'joined_at' => now(),
        ]);

        $subscribers = $community->fresh()->subscribers;
        $this->assertCount(2, $subscribers);

        $pivot = $subscribers->firstWhere('id', $joiner->id)->pivot;
        $this->assertSame(CommunityRole::Member->value, $pivot->role);
    }
}
