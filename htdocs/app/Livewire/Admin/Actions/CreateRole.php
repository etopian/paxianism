<?php

declare(strict_types=1);

namespace App\Livewire\Admin\Actions;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Policies\RolePolicy;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Create a custom role.
 *
 * The four roles of `App\Enums\UserRole` are seeded by the
 * database seeder and cannot be created here -- a custom role is
 * always an EXTRA role on top of them.
 *
 * The guards:
 *
 *  1. The actor needs the `manage-roles` permission.
 *  2. The name must be a slug (`artist`, `curator`, ...) that no
 *     other role uses.
 */
class CreateRole
{
    /**
     * Create the role and attach the given permissions.
     *
     * @param  array<int, string>  $permissionNames
     *
     * @throws AuthorizationException when the actor is not allowed to do this.
     * @throws ValidationException when the name is not usable.
     */
    public function handle(User $actor, string $name, string $displayName, ?string $description, array $permissionNames = []): Role
    {
        // The rule lives in the policy (`RolePolicy::create`): the
        // `manage-roles` permission.
        $refusal = app(RolePolicy::class)->createRefusal($actor);

        if ($refusal !== null) {
            throw new AuthorizationException($refusal);
        }

        $name = Str::slug($name);

        if ($name === '') {
            throw ValidationException::withMessages([
                'name' => __('The name of the role must contain at least one letter or number.'),
            ]);
        }

        if (Role::query()->where('name', $name)->exists()) {
            throw ValidationException::withMessages([
                'name' => __('There is already a role with this name.'),
            ]);
        }

        $role = Role::query()->create([
            'name' => $name,
            'display_name' => $displayName !== '' ? $displayName : Str::headline($name),
            'description' => $description !== null && $description !== '' ? $description : null,
        ]);

        $names = collect($permissionNames)
            ->filter(fn (string $permission): bool => $permission !== '')
            ->unique()
            ->values();

        if ($names->isNotEmpty()) {
            $permissions = Permission::query()->whereIn('name', $names->all())->get();

            $role->syncPermissions($permissions->pluck('id')->all());
        }

        return $role;
    }
}
