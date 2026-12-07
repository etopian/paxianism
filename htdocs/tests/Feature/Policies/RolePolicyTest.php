<?php

declare(strict_types=1);

namespace Tests\Feature\Policies;

use App\Enums\UserPermission;
use App\Enums\UserRole;
use App\Models\Role;

/**
 * The four scenarios of `RolePolicy`.
 */
class RolePolicyTest extends PolicyTestCase
{
    public function test_an_account_with_the_permission_may_manage_the_roles(): void
    {
        $manager = $this->userWith([UserPermission::ManageRoles]);
        $role = Role::query()->create(['name' => 'curator', 'display_name' => 'Curator']);

        $this->assertAllows($manager, 'create', Role::class);
        $this->assertAllows($manager, 'update', $role);
        $this->assertAllows($manager, 'assignPermissions', $role);
        $this->assertAllows($manager, 'delete', $role);
    }

    public function test_an_account_without_the_permission_may_not_manage_the_roles(): void
    {
        $stranger = $this->userWithoutPermissions();
        $role = Role::query()->create(['name' => 'curator', 'display_name' => 'Curator']);

        $this->assertDenies($stranger, 'create', Role::class);
        $this->assertDenies($stranger, 'update', $role);
        $this->assertDenies($stranger, 'assignPermissions', $role);
        $this->assertDenies($stranger, 'delete', $role);
    }

    public function test_the_built_in_roles_cannot_be_deleted_or_edited(): void
    {
        $manager = $this->userWith([UserPermission::ManageRoles]);
        $root = Role::query()->where('name', UserRole::SuperAdmin->value)->firstOrFail();

        $this->assertDenies($manager, 'delete', $root);
        $this->assertDenies($manager, 'assignPermissions', $root);
        $this->assertDenies($manager, 'update', $root);
    }

    public function test_a_super_admin_is_not_a_blanket_pass(): void
    {
        // The root role is protected for everybody -- a super admin
        // included. The panel's counter-rules are not cancelled by a
        // bypass.
        $root = $this->superAdmin();
        $role = Role::query()->where('name', UserRole::SuperAdmin->value)->firstOrFail();

        $this->assertDenies($root, 'delete', $role);
        $this->assertDenies($root, 'assignPermissions', $role);
    }
}
