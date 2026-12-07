<?php

declare(strict_types=1);

namespace Tests\Feature\Policies;

use App\Enums\TeamRole;
use App\Models\Membership;
use App\Models\Team;
use App\Models\User;

/**
 * The four scenarios of `TeamPolicy`.
 *
 * The teams are the multi-tenant layer of the starter kit: the
 * route group's `EnsureTeamMembership` middleware is the coarse
 * gate, and the policy answers the finer questions (may this
 * account edit the team, invite somebody, leave it?).
 */
class TeamPolicyTest extends PolicyTestCase
{
    public function test_the_owner_may_manage_the_team(): void
    {
        $owner = User::factory()->create();
        $team = Team::factory()->create();
        $this->join($team, $owner, TeamRole::Owner);

        $this->assertAllows($owner, 'view', $team);
        $this->assertAllows($owner, 'update', $team);
        $this->assertAllows($owner, 'addMember', $team);
        $this->assertAllows($owner, 'inviteMember', $team);
        $this->assertAllows($owner, 'updateMember', $team);
        $this->assertAllows($owner, 'removeMember', $team);
        $this->assertAllows($owner, 'delete', $team);
    }

    public function test_a_stranger_may_not_manage_a_team(): void
    {
        $owner = User::factory()->create();
        $team = Team::factory()->create();
        $this->join($team, $owner, TeamRole::Owner);

        $stranger = $this->userWithoutPermissions();

        $this->assertDenies($stranger, 'view', $team);
        $this->assertDenies($stranger, 'update', $team);
        $this->assertDenies($stranger, 'addMember', $team);
        $this->assertDenies($stranger, 'inviteMember', $team);
        $this->assertDenies($stranger, 'delete', $team);
    }

    public function test_a_personal_team_can_neither_be_deleted_nor_left(): void
    {
        $owner = User::factory()->create();
        $team = Team::factory()->personal()->create();
        $this->join($team, $owner, TeamRole::Owner);

        $this->assertDenies($owner, 'delete', $team);
        $this->assertDenies($owner, 'leave', $team);
    }

    public function test_a_member_may_leave_a_team_but_the_owner_may_not(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();

        $team = Team::factory()->create();
        $this->join($team, $owner, TeamRole::Owner);
        $this->join($team, $member, TeamRole::Admin);

        $this->assertAllows($member, 'leave', $team);
        $this->assertDenies($owner, 'leave', $team);
    }

    public function test_a_member_without_the_permission_may_not_edit_the_team(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();

        $team = Team::factory()->create();
        $this->join($team, $owner, TeamRole::Owner);
        $this->join($team, $member, TeamRole::Member);

        $this->assertAllows($member, 'view', $team);
        $this->assertDenies($member, 'update', $team);
        $this->assertDenies($member, 'addMember', $team);
    }

    /**
     * Put an account on a team with the given role.
     */
    private function join(Team $team, User $user, TeamRole $role): void
    {
        Membership::create([
            'team_id' => $team->id,
            'user_id' => $user->id,
            'role' => $role->value,
        ]);
    }
}
