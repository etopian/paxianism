<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Actions\Personas\CreatePersona;
use App\Actions\Roles\AssignRole;
use App\Enums\TeamRole;
use App\Enums\UserRole;
use App\Models\Team;
use App\Models\User;
use App\Support\StorageQuota;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The platform's own super admin account.
 *
 * On a fresh installation NOBODY holds the `super_admin` role, so
 * somebody has to be able to open the admin panel. This seeder
 * creates that account -- `contact@etopian.com` -- when it does
 * not exist yet, and gives it the `super_admin` role.
 *
 * `DatabaseSeeder` calls it in PRODUCTION only (where the demo
 * data is skipped); it can also be run by hand on an already
 * seeded database, because it is not behind the `.seeded` marker:
 *
 *   php artisan db:seed --class=SuperAdminSeeder
 *
 * The seeder is IDEMPOTENT: an account that already exists is
 * never rewritten -- its password, its name and its suspended
 * state are left exactly as they are; only the missing role is
 * added.
 */
class SuperAdminSeeder extends Seeder
{
    /** The address of the account. */
    public const EMAIL = 'contact@etopian.com';

    /** The display name of the account (and of its default persona). */
    public const NAME = 'Etopian';

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $existing = User::query()->where('email', self::EMAIL)->first();

        if ($existing !== null) {
            $this->ensureRole($existing);

            return;
        }

        DB::transaction(function (): void {
            $user = User::create([
                'name' => self::NAME,
                'email' => self::EMAIL,
                // NOBODY knows this password: the operator sets one
                // through "Forgot password" (or signs in with a
                // passkey). It is random so it can never be guessed.
                'password' => Str::random(48),
                // `email_verified_at` is NOT fillable (it is set
                // below, through `markEmailAsVerified()`): the admin
                // panel sits behind the `verified` middleware, so the
                // address has to count as verified from the start --
                // this account is provisioned, not registered.
                // Eloquent does NOT read the column default back after
                // an INSERT (see `App\Support\StorageQuota`).
                'storage_limit_seconds' => StorageQuota::DEFAULT_LIMIT_SECONDS,
                // `terms_accepted_at` deliberately stays NULL: this
                // account never ticked the checkbox, and the column is
                // the audit trail of who did.
            ]);

            $user->markEmailAsVerified();

            // An account is only usable with its personal team and its
            // default persona -- exactly what registration creates.
            // The slug is generated HERE, with `Str::slug`, instead of
            // being left to the model's `creating` hook: the seeder
            // must not depend on a hook having run -- an insert without
            // the slug fails on a database that enforces NOT NULL
            // (MySQL / MariaDB strict mode, error 1364).
            $teamName = $user->name."'s Team";

            $team = Team::create([
                'name' => $teamName,
                'slug' => Str::slug($teamName),
                'is_personal' => true,
            ]);

            $team->memberships()->create([
                'user_id' => $user->id,
                'role' => TeamRole::Owner,
            ]);

            $user->switchTeam($team);

            (new CreatePersona)->handle($user, ['name' => $user->name], makeDefault: true);

            (new AssignRole)->handle($user, UserRole::SuperAdmin);
        });

        $this->command?->warn(sprintf(
            'Created the super admin account [%s]. It has a RANDOM password: '
            .'use "Forgot password" on the sign-in page to set one.',
            self::EMAIL
        ));
    }

    /**
     * Give an account that already exists the super admin role, if it
     * does not hold it yet. Nothing else about the account changes.
     */
    private function ensureRole(User $user): void
    {
        if ($user->hasUserRole(UserRole::SuperAdmin)) {
            return;
        }

        (new AssignRole)->handle($user, UserRole::SuperAdmin);

        $this->command?->warn(sprintf(
            'The account [%s] already existed: it was given the super admin role and nothing else was changed.',
            self::EMAIL
        ));
    }
}
