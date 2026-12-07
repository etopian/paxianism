<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Concerns\GuardsAgainstReseeding;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use GuardsAgainstReseeding;
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // A database that already carries the marker file has been
        // seeded: refuse before anything is written. The marker is
        // written at the very END, so a run that failed half-way
        // can simply be repeated.
        $this->guardAgainstReseeding();

        // The roles and permissions come first: the seeder creates
        // one row per `UserRole` / `UserPermission` case, and the
        // demo user below is given a role.
        $this->call(LaratrustSeeder::class);

        // The genre catalogue the upload form offers.
        $this->call(GenreSeeder::class);

        // The platform's own super admin account. It is part of the
        // APPLICATION (a fresh installation has nobody who may open
        // the admin panel), so it is seeded in production too.
        if (app()->environment('production')) {
            $this->call(SuperAdminSeeder::class);
        }

        $this->seedDemoData();

        $this->markDatabaseAsSeeded();
    }

    /**
     * The demo data -- never seeded into production.
     *
     * The roles, the permissions and the genre catalogue above are
     * part of the application itself and are seeded everywhere; the
     * rows below only exist so a developer has an account to sign
     * in with. A production database has real accounts, so they are
     * skipped there.
     */
    private function seedDemoData(): void
    {
        if (app()->environment('production')) {
            $this->command?->warn('Production environment: the demo data was NOT seeded.');

            return;
        }

        // Re-seeding after the marker file was deleted must not trip
        // over the unique email of a demo account that is already there.
        if (User::query()->where('email', 'test@example.com')->exists()) {
            $this->command?->warn('The demo user already exists: it was left untouched.');

            return;
        }

        // User::factory(10)->create();

        User::factory()->create([
            'name' => 'Test User',
            'email' => 'test@example.com',
        ]);
    }
}
