<?php

declare(strict_types=1);

namespace Tests\Feature\Policies;

use App\Enums\UserPermission;
use App\Models\User;
use App\Policies\UserPolicy;

/**
 * The four scenarios of `UserPolicy` -- the admin plane.
 *
 * The admin plane has counter-rules that a blanket super-admin
 * bypass would cancel, so they are worth a test of their own:
 *
 *  - nobody may change their OWN roles;
 *  - only a super admin may touch another super admin;
 *  - only a super admin may change a super admin's email address.
 */
class UserPolicyTest extends PolicyTestCase
{
    public function test_an_account_manager_may_edit_an_account(): void
    {
        $target = User::factory()->create();
        $manager = $this->userWith([UserPermission::ManageUsers]);

        $this->assertAllows($manager, 'update', $target);
        $this->assertAllows($manager, 'update', User::class);
        $this->assertAllows($manager, 'create', User::class);
    }

    public function test_an_account_without_the_permission_may_not_edit_an_account(): void
    {
        $target = User::factory()->create();
        $stranger = $this->userWithoutPermissions();

        $this->assertDenies($stranger, 'update', $target);
        $this->assertDenies($stranger, 'create', User::class);
        $this->assertDenies($stranger, 'disable', $target);
        $this->assertDenies($stranger, 'assignRoles', $target);
    }

    public function test_nobody_may_change_their_own_roles(): void
    {
        $manager = $this->userWith([UserPermission::AssignRoles]);

        $this->assertDenies($manager, 'assignRoles', $manager);
    }

    public function test_only_a_super_admin_may_touch_another_super_admin(): void
    {
        $root = $this->superAdmin();
        $other = $this->superAdmin();

        $manager = $this->userWith([UserPermission::AssignRoles]);

        $this->assertDenies($manager, 'assignRoles', $other);
        $this->assertDenies($manager, 'disable', $other);
        $this->assertDenies($manager, 'changeEmail', $other);

        $this->assertAllows($root, 'assignRoles', $other);
        $this->assertAllows($root, 'disable', $other);
        $this->assertAllows($root, 'changeEmail', $other);
    }

    public function test_only_a_super_admin_may_hand_out_the_root_role(): void
    {
        $manager = $this->userWith([UserPermission::AssignRoles]);

        $this->assertDenies($manager, 'grantSuperAdmin', User::class);
        $this->assertAllows($this->superAdmin(), 'grantSuperAdmin', User::class);
    }

    public function test_nobody_may_suspend_their_own_account(): void
    {
        $manager = $this->userWith([UserPermission::DisableUsers]);

        $this->assertDenies($manager, 'disable', $manager);
    }

    public function test_the_change_of_an_email_address_needs_the_permission(): void
    {
        $target = User::factory()->create();
        $stranger = $this->userWithoutPermissions();

        $this->assertDenies($stranger, 'changeEmail', $target);
    }

    public function test_nobody_may_write_to_themselves(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();

        $this->assertDenies($user, 'message', $user);
        $this->assertAllows($user, 'message', $other);
    }

    public function test_only_a_super_admin_may_impersonate(): void
    {
        $target = User::factory()->create();
        $manager = $this->userWith([UserPermission::ManageUsers]);

        $this->assertDenies($manager, 'impersonate', $target);
        $this->assertAllows($this->superAdmin(), 'impersonate', $target);
    }

    public function test_the_admin_panel_is_open_to_the_holders_of_the_permission(): void
    {
        $this->assertDenies($this->userWithoutPermissions(), 'viewAdmin', User::class);

        $viewer = $this->userWith([UserPermission::ViewAdmin]);
        $this->assertAllows($viewer, 'viewAdmin', User::class);
    }

    public function test_the_refusal_reasons_match_the_rules(): void
    {
        $policy = app(UserPolicy::class);

        $target = User::factory()->create();
        $manager = $this->userWith([UserPermission::AssignRoles]);

        $this->assertNull($policy->assignRolesRefusal($manager, $target));
        $this->assertSame(
            __('You cannot change your own roles.'),
            $policy->assignRolesRefusal($manager, $manager),
        );
        $this->assertSame(
            __('You are not allowed to assign roles.'),
            $policy->assignRolesRefusal($this->userWithoutPermissions(), $target),
        );
    }
}
