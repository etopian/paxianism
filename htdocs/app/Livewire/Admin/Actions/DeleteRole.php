<?php

declare(strict_types=1);

namespace App\Livewire\Admin\Actions;

use App\Enums\UserPermission;
use App\Enums\UserRole;
use App\Models\Role;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * Delete a custom role.
 *
 * The guards:
 *
 *  1. The actor needs the `manage-roles` permission.
 *  2. Only a CUSTOM role can be deleted. The four roles of
 *     `App\Enums\UserRole` are part of the application's contract
 *     (the code type-hints against them), so removing one of them
 *     would break the role checks all over the app.
 *  3. A role that is still handed out to somebody is not deleted
 *     either -- the people holding it would silently lose their
 *     permissions. The role is detached from them first by the
 *     caller, or the deletion is refused.
 */
class DeleteRole
{
    /**
     * Delete the role.
     *
     * @throws AuthorizationException when the actor is not allowed to do this.
     */
    public function handle(User $actor, Role $role): void
    {
        if (! $actor->hasUserPermission(UserPermission::ManageRoles)) {
            throw new AuthorizationException(__('You are not allowed to manage the roles.'));
        }

        $builtin = collect(UserRole::cases())
            ->contains(fn (UserRole $case): bool => $case->value === $role->name);

        if ($builtin) {
            throw new AuthorizationException(__('The built-in roles cannot be deleted.'));
        }

        if ($role->users()->exists()) {
            throw new AuthorizationException(__('Take the role away from its users before deleting it.'));
        }

        $role->delete();
    }
}
