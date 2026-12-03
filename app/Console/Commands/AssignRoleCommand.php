<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Roles\AssignRole;
use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Console\Command;

/**
 * Give an account one of the application's roles.
 *
 * The command exists because the admin panel needs somebody who may
 * open it: on a fresh installation NOBODY holds the `super_admin`
 * role, so the first one has to be granted from the command line.
 *
 *   php artisan role:assign admin@example.com super_admin
 *   php artisan role:assign admin@example.com artist
 *   php artisan role:list
 *
 * The command is idempotent: giving a role somebody already holds
 * changes nothing.
 */
class AssignRoleCommand extends Command
{
    protected $signature = 'role:assign
        {email : The email address of the account}
        {role : One of the roles (super_admin, admin, artist, listener)}';

    protected $description = 'Give an account one of the application roles.';

    public function handle(AssignRole $assignRole): int
    {
        $email = $this->argument('email');
        $name = $this->argument('role');

        if (! is_string($email) || ! is_string($name)) {
            $this->error('The email address and the role must both be given as text.');

            return self::FAILURE;
        }

        $role = UserRole::tryFrom($name);

        if ($role === null) {
            $this->error(sprintf(
                'Unknown role [%s]. Available roles: %s.',
                $name,
                implode(', ', array_column(UserRole::cases(), 'value')),
            ));

            return self::FAILURE;
        }

        $user = User::query()->where('email', $email)->first();

        if ($user === null) {
            $this->error(sprintf('There is no account with the email address [%s].', $email));

            return self::FAILURE;
        }

        $assignRole->handle($user, $role);

        $this->info(sprintf('%s is now a %s.', $user->name, $role->label()));

        return self::SUCCESS;
    }
}
