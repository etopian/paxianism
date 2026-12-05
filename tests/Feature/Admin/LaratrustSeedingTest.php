<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Enums\UserPermission;
use App\Enums\UserRole;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The roles and the permissions are part of the schema.
 *
 * They are seeded by a MIGRATION (`2026_12_15_000001_seed_laratrust_roles_and_permissions`),
 * not only by the seeder: a database that was migrated but never
 * seeded has no `permissions` row, and Laratrust then answers
 * "no" to every permission question -- the persona pages hide
 * their "create" button from everybody, administrators included.
 *
 * The test below therefore does NOT seed anything: whatever the
 * migration leaves behind is what the application has to work with.
 */
class LaratrustSeedingTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_permission_has_a_row(): void
    {
        foreach (UserPermission::cases() as $permission) {
            $this->assertNotNull(
                Permission::query()->where('name', $permission->value)->first(),
                "The permission [{$permission->value}] must exist in a migrated database.",
            );
        }
    }

    public function test_every_role_has_a_row(): void
    {
        foreach (UserRole::cases() as $role) {
            $this->assertNotNull(
                Role::query()->where('name', $role->value)->first(),
                "The role [{$role->value}] must exist in a migrated database.",
            );
        }
    }

    public function test_the_permission_carries_its_label_and_description(): void
    {
        $row = Permission::query()->where('name', UserPermission::ManagePersonas->value)->first();

        $this->assertNotNull($row);
        $this->assertSame('Create and manage personas', $row->display_name);
        $this->assertNotEmpty($row->description);
    }

    public function test_the_artist_role_may_manage_the_personas(): void
    {
        $artist = Role::query()->where('name', UserRole::Artist->value)->firstOrFail();

        $this->assertTrue(
            $artist->permissions->contains('name', UserPermission::ManagePersonas->value),
            'The artist role must carry the manage-personas permission.',
        );
    }

    public function test_the_listener_role_carries_nothing(): void
    {
        $listener = Role::query()->where('name', UserRole::Listener->value)->firstOrFail();

        $this->assertCount(0, $listener->permissions);
    }
}
