<?php

declare(strict_types=1);

namespace App\Livewire\Admin\Actions;

use App\Enums\UserPermission;
use App\Enums\UserRole;
use App\Models\Role;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;

/**
 * Replace the roles of a user.
 *
 * This is the ONLY place where a role is handed out. The admin panel
 * calls it, and it re-checks everything on the server -- the button
 * that triggered it is not an authorization check (see the Livewire
 * security checklist in AGENTS.md).
 *
 * The guards:
 *
 *  1. The actor needs the `assign-roles` permission.
 *  2. The actor may NOT change their OWN roles. Without this an
 *     admin could promote themselves, and a single admin could lock
 *     the whole panel out by demoting themselves.
 *  3. Only a `super_admin` may hand out the `super_admin` role, so a
 *     compromised admin account cannot escalate itself.
 *  4. A `super_admin` may only be stripped from another
 *     `super_admin` -- an ordinary admin can neither promote nor
 *     demote the root role.
 */
class SetUserRoles
{
    /**
     * Replace the target user's roles with the given ones.
     *
     * @param  array<int, string>  $roleNames  The role names (e.g. `['artist']`).
     *
     * @throws AuthorizationException when the actor is not allowed to do this.
     */
    public function handle(User $actor, User $target, array $roleNames): void
    {
        if (! $actor->hasUserPermission(UserPermission::AssignRoles)) {
            throw new AuthorizationException(__('You are not allowed to assign roles.'));
        }

        if ($actor->id === $target->id) {
            throw new AuthorizationException(__('You cannot change your own roles.'));
        }

        $requested = $this->resolveRoles($roleNames);

        // Only a super admin may hand out (or take away) the root role.
        $mentionsSuperAdmin = $requested->contains(fn (Role $role): bool => $role->name === UserRole::SuperAdmin->value);

        if ($mentionsSuperAdmin && ! $actor->hasUserRole(UserRole::SuperAdmin)) {
            throw new AuthorizationException(__('Only a super admin can assign the super admin role.'));
        }

        if ($this->targetIsSuperAdmin($target) && ! $actor->hasUserRole(UserRole::SuperAdmin)) {
            throw new AuthorizationException(__('Only a super admin can change the roles of a super admin.'));
        }

        $target->syncRoles($requested->pluck('name')->all());

        $target->refresh()->flushLaratrustCache();
    }

    /**
     * Turn the given names into the role rows they point at.
     *
     * Unknown names are IGNORED (they simply do not match a role),
     * which keeps a hand-crafted request from creating a role on the
     * fly.
     *
     * @param  array<int, string>  $roleNames
     * @return Collection<int, Role>
     */
    private function resolveRoles(array $roleNames): Collection
    {
        $names = collect($roleNames)
            ->filter(fn (string $name): bool => $name !== '')
            ->unique()
            ->values();

        if ($names->isEmpty()) {
            return collect();
        }

        return Role::query()
            ->whereIn('name', $names->all())
            ->get();
    }

    /**
     * Whether the target user currently holds the root role.
     */
    private function targetIsSuperAdmin(User $target): bool
    {
        return $target->roles()
            ->where('name', UserRole::SuperAdmin->value)
            ->exists();
    }
}
