<?php

declare(strict_types=1);

namespace App\Actions\Roles;

use App\Enums\UserRole;
use App\Models\Role;
use App\Models\User;

/**
 * Give a user one of the application's roles.
 *
 * The role row is created on the fly when it does not exist yet, so
 * a fresh installation works before the database seeder has been
 * run. The seeder keeps the rows in sync with the enums (it also
 * fills in the display name and the description).
 */
class AssignRole
{
    /**
     * Attach the role to the user.
     *
     * The assignment is idempotent: giving a role somebody already
     * holds does nothing.
     */
    public function handle(User $user, UserRole $role): void
    {
        $model = Role::query()->firstOrCreate(
            ['name' => $role->value],
            [
                'display_name' => $role->label(),
                'description' => $this->describe($role),
            ],
        );

        $user->addRole($model);
    }

    /**
     * A one-line summary of what the role is for.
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
