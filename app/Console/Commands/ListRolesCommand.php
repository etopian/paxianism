<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Models\Role;
use App\Models\User;
use Illuminate\Console\Command;

/**
 * List the roles of the platform and who holds them.
 *
 *   php artisan role:list
 *
 * Handy after a fresh install: it shows which roles exist (the
 * seeder creates them) and how many accounts hold each of them.
 */
class ListRolesCommand extends Command
{
    protected $signature = 'role:list';

    protected $description = 'List the roles of the platform and the accounts that hold them.';

    public function handle(): int
    {
        $roles = Role::query()->withCount('users')->orderBy('id')->get();

        if ($roles->isEmpty()) {
            $this->warn('There is no role yet. Run `php artisan db:seed --class=LaratrustSeeder` to create them.');

            return self::SUCCESS;
        }

        $this->table(
            ['Name', 'Label', 'Permissions', 'Accounts'],
            $roles->map(fn (Role $role): array => [
                $role->name,
                $role->display_name ?? '',
                $role->permissions()->count(),
                $role->users_count,
            ])->all(),
        );

        $this->newLine();

        $this->line('The accounts that hold a role:');

        foreach ($roles as $role) {
            $holders = $role->users()
                ->orderBy('email')
                ->get(['email', 'name']);

            if ($holders->isEmpty()) {
                continue;
            }

            $this->line(sprintf(
                '  %s: %s',
                $role->name,
                $holders->map(fn (User $user): string => $user->email)->implode(', '),
            ));
        }

        $this->newLine();
        $this->line(sprintf(
            'Give a role to an account with: php artisan role:assign <email> <%s>',
            implode('|', array_column(UserRole::cases(), 'value')),
        ));

        return self::SUCCESS;
    }
}
