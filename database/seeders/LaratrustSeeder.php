<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\UserPermission;
use App\Enums\UserRole;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

/**
 * Seeds the Laratrust roles and permissions.
 *
 * The roles and permissions are NOT hard-coded here -- they come
 * from the `UserRole` and `UserPermission` enums, so the database
 * and the code can never drift apart: add a case to an enum, run
 * the seeder, and the new role exists.
 *
 * The seeder is IDEMPOTENT: it updates the roles and permissions
 * that already exist and creates the missing ones. It never
 * truncates the tables, so re-running it does not throw away the
 * roles that were handed out to the users.
 */
class LaratrustSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $this->seedPermissions();
        $this->seedRoles();
    }

    /**
     * Create (or refresh) one permission row per `UserPermission` case.
     */
    private function seedPermissions(): void
    {
        foreach (UserPermission::cases() as $permission) {
            Permission::query()->updateOrCreate(
                ['name' => $permission->value],
                [
                    'display_name' => $permission->label(),
                    'description' => $permission->description(),
                ],
            );
        }
    }

    /**
     * Create (or refresh) one role row per `UserRole` case and attach
     * the permissions the role grants.
     */
    private function seedRoles(): void
    {
        foreach (UserRole::cases() as $role) {
            $model = Role::query()->updateOrCreate(
                ['name' => $role->value],
                [
                    'display_name' => $role->label(),
                    'description' => $this->describe($role),
                ],
            );

            $permissionIds = Permission::query()
                ->whereIn('name', array_map(
                    fn (UserPermission $permission): string => $permission->value,
                    $role->permissions(),
                ))
                ->pluck('id')
                ->all();

            $model->permissions()->sync($permissionIds);
        }
    }

    /**
     * A one-line summary of what the role is for. Shown in the admin
     * panel next to the role.
     */
    private function describe(UserRole $role): string
    {
        return match ($role) {
            UserRole::SuperAdmin => 'Full access, including the management of the roles themselves.',
            UserRole::Admin => 'Manages the users and the content of the platform.',
            UserRole::Artist => 'A member recognised as a creator.',
            UserRole::Listener => 'The default role of every registered account.',
        };
    }
}
