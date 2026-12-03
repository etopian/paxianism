<?php

declare(strict_types=1);

namespace App\Livewire\Admin\Actions;

use App\Enums\UserPermission;
use App\Enums\UserRole;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * Change the permissions a role carries.
 *
 * The guards:
 *
 *  1. The actor needs the `manage-roles` permission.
 *  2. The `super_admin` role is protected: it is the root of the
 *     hierarchy and always holds every permission, so editing it
 *     would only be able to break the panel.
 */
class SetRolePermissions
{
    /**
     * Replace the role's permissions with the given ones.
     *
     * @param  array<int, string>  $permissionNames
     *
     * @throws AuthorizationException when the actor is not allowed to do this.
     */
    public function handle(User $actor, Role $role, array $permissionNames): void
    {
        if (! $actor->hasUserPermission(UserPermission::ManageRoles)) {
            throw new AuthorizationException(__('You are not allowed to manage the roles.'));
        }

        if ($role->name === UserRole::SuperAdmin->value) {
            throw new AuthorizationException(__('The permissions of the super admin role cannot be changed.'));
        }

        $names = collect($permissionNames)
            ->filter(fn (string $name): bool => $name !== '')
            ->unique()
            ->values();

        $permissions = $names->isEmpty()
            ? collect()
            : Permission::query()->whereIn('name', $names->all())->get();

        $role->syncPermissions($permissions->pluck('id')->all());

        // The users holding the role cached their permission set, so
        // their caches have to be dropped -- otherwise a revoked
        // permission would keep working until the cache expires
        // (an hour in production).
        $this->flushHolders($role);

        $role->refresh();
    }

    /**
     * Drop the Laratrust cache of every user who holds the role.
     */
    private function flushHolders(Role $role): void
    {
        $role->users()->each(function (User $user): void {
            $user->flushLaratrustCache();
        });
    }
}
