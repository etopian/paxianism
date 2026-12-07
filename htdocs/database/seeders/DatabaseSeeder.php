<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // The roles and permissions come first: the seeder creates
        // one row per `UserRole` / `UserPermission` case, and the
        // demo user below is given a role.
        $this->call(LaratrustSeeder::class);

        // The genre catalogue the upload form offers.
        $this->call(GenreSeeder::class);

        // User::factory(10)->create();

        User::factory()->create([
            'name' => 'Test User',
            'email' => 'test@example.com',
        ]);
    }
}
