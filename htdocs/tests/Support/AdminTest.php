<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Enums\UserPermission;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;

/**
 * Helpers for the admin-plane tests.
 *
 * The admin panel is gated by the `view-admin` PERMISSION (see
 * `App\Http\Middleware\EnsureUserCanAccessAdmin` and the
 * `view-admin` gate), and every admin Livewire component asks for
 * that gate in its `mount()` -- a component does not re-run the
 * route's middleware on every update.
 *
 * A test that exercises an admin ACTION therefore needs an account
 * that may OPEN the panel, even when the action under test is about a
 * different permission.
 */
final class AdminTest
{
    /**
     * An account that may open the admin panel and nothing else.
     *
     * It holds the `view-admin` permission (so the component mounts)
     * and none of the permissions the actions check.
     */
    public static function panelViewer(): User
    {
        $role = self::roleWith('panel-viewer', [UserPermission::ViewAdmin]);

        $user = User::factory()->create();
        $user->addRole($role->name);

        return $user->refresh();
    }

    /**
     * An account that holds the given permissions (and nothing else).
     *
     * @param  array<int, UserPermission>  $permissions
     */
    public static function withPermissions(array $permissions): User
    {
        $role = self::roleWith('panel-'.uniqid(), $permissions);

        $user = User::factory()->create();
        $user->addRole($role->name);

        return $user->refresh();
    }

    /**
     * A role that carries the given permissions.
     *
     * @param  array<int, UserPermission>  $permissions
     */
    public static function roleWith(string $name, array $permissions): Role
    {
        $role = Role::query()->create([
            'name' => $name,
            'display_name' => ucfirst(str_replace('-', ' ', $name)),
        ]);

        $ids = Permission::query()
            ->whereIn('name', array_map(
                fn (UserPermission $permission): string => $permission->value,
                $permissions,
            ))
            ->pluck('id')
            ->all();

        $role->permissions()->sync($ids);

        return $role;
    }
}
