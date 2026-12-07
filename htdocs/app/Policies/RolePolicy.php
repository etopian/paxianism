<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\UserPermission;
use App\Enums\UserRole;
use App\Models\Role;
use App\Models\User;

/**
 * Authorization for the roles (the admin plane).
 *
 * The four built-in roles (super admin, admin, artist, listener) are
 * the application's own vocabulary -- they cannot be deleted, and
 * the root role's permissions cannot be touched.
 */
class RolePolicy extends Policy
{
    /**
     * The roles the application ships with. They cannot be deleted.
     *
     * @var array<int, string>
     */
    public const BUILT_IN = [
        UserRole::SuperAdmin->value,
        UserRole::Admin->value,
        UserRole::Artist->value,
        UserRole::Listener->value,
    ];

    /**
     * Whether the actor may create a custom role.
     */
    public function create(User $actor): bool
    {
        return $this->createRefusal($actor) === null;
    }

    /**
     * Why the actor may not create a custom role (null when they
     * may).
     */
    public function createRefusal(User $actor): ?string
    {
        if (! $this->permits($actor, UserPermission::ManageRoles)) {
            return __('You are not allowed to manage the roles.');
        }

        return null;
    }

    /**
     * Whether the actor may rename the role.
     */
    public function update(User $actor, Role $role): bool
    {
        if (! $this->permits($actor, UserPermission::ManageRoles)) {
            return false;
        }

        return $role->name !== UserRole::SuperAdmin->value;
    }

    /**
     * Whether the actor may change the role's permissions.
     */
    public function assignPermissions(User $actor, Role $role): bool
    {
        return $this->assignPermissionsRefusal($actor, $role) === null;
    }

    /**
     * Why the actor may not change the role's permissions (null when
     * they may).
     */
    public function assignPermissionsRefusal(User $actor, Role $role): ?string
    {
        if (! $this->permits($actor, UserPermission::ManageRoles)) {
            return __('You are not allowed to manage the roles.');
        }

        if ($role->name === UserRole::SuperAdmin->value) {
            return __('The permissions of the super admin role cannot be changed.');
        }

        return null;
    }

    /**
     * Whether the actor may delete the role.
     */
    public function delete(User $actor, Role $role): bool
    {
        return $this->deleteRefusal($actor, $role) === null;
    }

    /**
     * Why the actor may not delete the role (null when they may).
     */
    public function deleteRefusal(User $actor, Role $role): ?string
    {
        if (! $this->permits($actor, UserPermission::ManageRoles)) {
            return __('You are not allowed to manage the roles.');
        }

        if (in_array($role->name, self::BUILT_IN, true)) {
            return __('The built-in roles cannot be deleted.');
        }

        return null;
    }
}
