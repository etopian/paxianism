<?php

declare(strict_types=1);

namespace Tests\Feature\Policies;

use App\Enums\CommunityRole;
use App\Models\Community;
use App\Models\CommunityBan;
use App\Models\CommunityMember;
use App\Models\CommunityPost;
use App\Models\User;

/**
 * The four scenarios of `CommunityPolicy` and the two community
 * record policies.
 *
 * The community's feed is OPEN: every signed-in account may post,
 * comment and vote -- the membership is not a requirement. The rules
 * that DO bite are the ban and the moderator's own powers.
 */
class CommunityPolicyTest extends PolicyTestCase
{
    public function test_a_signed_in_account_may_post_in_an_open_community(): void
    {
        $community = Community::factory()->create();
        $user = $this->userWithoutPermissions();

        $this->assertAllows($user, 'post', $community);
        $this->assertAllows($user, 'comment', $community);
        $this->assertAllows($user, 'vote', $community);
    }

    public function test_a_banned_account_may_not_post(): void
    {
        $community = Community::factory()->create();
        $user = $this->userWithoutPermissions();

        CommunityBan::factory()->for($community)->create([
            'user_id' => $user->id,
            'banned_by' => $community->owner_id,
        ]);

        $this->assertDenies($user, 'post', $community);
        $this->assertDenies($user, 'comment', $community);
        $this->assertDenies($user, 'vote', $community);
    }

    public function test_a_moderator_may_use_the_moderation_powers(): void
    {
        $community = Community::factory()->create();
        $moderator = $this->userWithoutPermissions();

        CommunityMember::factory()->for($community)->create([
            'user_id' => $moderator->id,
            'role' => CommunityRole::Moderator->value,
        ]);

        $this->assertAllows($moderator, 'moderate', $community);
        $this->assertAllows($moderator, 'pinPost', $community);
        $this->assertAllows($moderator, 'lockComments', $community);
        $this->assertAllows($moderator, 'removeContent', $community);
        $this->assertAllows($moderator, 'banUsers', $community);
        $this->assertAllows($moderator, 'viewModLog', $community);
        // The ban list is admin-only -- a moderator may not read it.
        $this->assertDenies($moderator, 'viewBanned', $community);
    }

    public function test_a_plain_member_holds_no_moderation_powers(): void
    {
        $community = Community::factory()->create();
        $member = $this->userWithoutPermissions();

        CommunityMember::factory()->for($community)->create([
            'user_id' => $member->id,
            'role' => CommunityRole::Member->value,
        ]);

        $this->assertDenies($member, 'moderate', $community);
        $this->assertDenies($member, 'banUsers', $community);
        $this->assertDenies($member, 'viewModLog', $community);
    }

    public function test_a_post_may_be_deleted_by_a_moderator_but_not_by_a_stranger(): void
    {
        $community = Community::factory()->create();
        $post = CommunityPost::factory()->for($community)->create();

        $moderator = $this->userWithoutPermissions();
        CommunityMember::factory()->for($community)->create([
            'user_id' => $moderator->id,
            'role' => CommunityRole::Moderator->value,
        ]);

        $stranger = $this->userWithoutPermissions();

        $this->assertAllows($moderator, 'delete', $post);
        $this->assertDenies($stranger, 'delete', $post);
    }

    public function test_a_signed_in_account_may_comment_on_a_post(): void
    {
        $community = Community::factory()->create();
        $post = CommunityPost::factory()->for($community)->create();

        $this->assertAllows($this->userWithoutPermissions(), 'comment', $post);
    }

    public function test_the_owner_of_a_community_may_moderate_it(): void
    {
        $community = Community::factory()->create();

        $owner = User::query()->find($community->owner_id);
        $this->assertNotNull($owner);

        $this->assertAllows($owner, 'moderate', $community);
        $this->assertAllows($owner, 'viewBanned', $community);
    }
}
