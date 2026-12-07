<?php

declare(strict_types=1);

namespace App\Livewire\Admin\Actions;

use App\Enums\UserRole;
use App\Models\Role;
use App\Models\User;
use App\Policies\UserPolicy;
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
        // The rule lives in the policy (`UserPolicy::assignRoles`):
        // the `assign-roles` permission, never your own account, and
        // only a super admin may touch another super admin. The
        // policy also carries the MESSAGE, so the reason for the
        // refusal can never drift away from the rule.
        $refusal = app(UserPolicy::class)->assignRolesRefusal($actor, $target);

        if ($refusal !== null) {
            throw new AuthorizationException($refusal);
        }

        $requested = $this->resolveRoles($roleNames);

        // Only a super admin may hand out (or take away) the root role.
        $mentionsSuperAdmin = $requested->contains(fn (Role $role): bool => $role->name === UserRole::SuperAdmin->value);

        if ($mentionsSuperAdmin) {
            $refusal = app(UserPolicy::class)->grantSuperAdminRefusal($actor);

            if ($refusal !== null) {
                throw new AuthorizationException($refusal);
            }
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
}
