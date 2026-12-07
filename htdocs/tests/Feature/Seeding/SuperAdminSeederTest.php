<?php

declare(strict_types=1);

namespace Tests\Feature\Seeding;

use App\Enums\UserRole;
use App\Models\Persona;
use App\Models\Team;
use App\Models\User;
use Database\Seeders\SuperAdminSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * The platform's own super admin account (`SuperAdminSeeder`).
 */
class SuperAdminSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_creates_the_account_with_the_super_admin_role(): void
    {
        $this->runSeeder();

        $user = User::query()->where('email', SuperAdminSeeder::EMAIL)->firstOrFail();

        $this->assertSame(SuperAdminSeeder::NAME, $user->name);
        $this->assertTrue($user->hasUserRole(UserRole::SuperAdmin));
        $this->assertTrue($user->canAccessAdmin());
    }

    public function test_the_account_is_usable_right_away(): void
    {
        $this->runSeeder();

        $user = User::query()->where('email', SuperAdminSeeder::EMAIL)->firstOrFail();

        // The admin panel sits behind the `verified` middleware.
        $this->assertNotNull($user->email_verified_at);
        // An account needs its personal team and its default persona.
        $this->assertNotNull($user->currentTeam);
        $this->assertTrue($user->currentTeam->is_personal);
        $this->assertInstanceOf(Persona::class, $user->defaultPersona());
        $this->assertSame($user->id, $user->defaultPersona()->created_by);
        // Nobody accepted the terms: the audit trail stays honest.
        $this->assertNull($user->terms_accepted_at);
    }

    public function test_the_password_is_random_and_not_a_known_one(): void
    {
        $this->runSeeder();

        $user = User::query()->where('email', SuperAdminSeeder::EMAIL)->firstOrFail();

        $this->assertFalse(Hash::check('password', $user->password));
        $this->assertFalse(Hash::check('secret', $user->password));
        $this->assertFalse(Hash::check(SuperAdminSeeder::EMAIL, $user->password));
    }

    public function test_it_is_idempotent(): void
    {
        $this->runSeeder();
        $this->runSeeder();

        $this->assertSame(1, User::query()->where('email', SuperAdminSeeder::EMAIL)->count());
        $this->assertSame(1, Team::query()->count());
    }

    public function test_an_existing_account_keeps_its_details_and_only_gains_the_role(): void
    {
        $user = User::factory()->create([
            'name' => 'Somebody Else',
            'email' => SuperAdminSeeder::EMAIL,
            'password' => 'their-own-password',
        ]);
        $user->forceFill(['disabled_at' => now()])->save();

        $this->runSeeder();

        $fresh = $user->fresh();

        $this->assertSame('Somebody Else', $fresh->name);
        $this->assertTrue(Hash::check('their-own-password', $fresh->password));
        $this->assertNotNull($fresh->disabled_at);
        $this->assertTrue($fresh->hasUserRole(UserRole::SuperAdmin));
        $this->assertSame(1, User::query()->where('email', SuperAdminSeeder::EMAIL)->count());
    }

    private function runSeeder(): void
    {
        $seeder = new SuperAdminSeeder;
        $seeder->setContainer($this->app);
        $seeder->run();
    }
}
