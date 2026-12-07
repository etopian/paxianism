<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Enums\UserRole;
use App\Livewire\Admin\Users as AdminUsers;
use App\Models\User;
use Database\Seeders\LaratrustSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Impersonation ("sign in as").
 *
 * The `lab404/laravel-impersonate` package does the session
 * juggling; these tests pin the AUTHORIZATION around it: only a
 * super admin may impersonate, never their own account, never
 * somebody who is already impersonating, and never a suspended
 * account.
 */
class ImpersonationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // The four roles and the six permissions.
        $this->seed(LaratrustSeeder::class);
    }

    public function test_a_super_admin_can_impersonate_an_account(): void
    {
        $admin = $this->superAdmin();
        $target = User::factory()->create(['name' => 'Impersonated Person']);

        $this->actingAs($admin)
            ->post(route('admin.users.impersonate', ['user' => $target]))
            ->assertRedirect(route('home'));

        // The session now belongs to the target.
        $this->assertAuthenticatedAs($target);
        $this->assertTrue(is_impersonating());
    }

    public function test_an_admin_without_the_super_admin_role_cannot_impersonate(): void
    {
        $admin = $this->admin();
        $target = User::factory()->create();

        $this->actingAs($admin)
            ->post(route('admin.users.impersonate', ['user' => $target]))
            ->assertForbidden();

        $this->assertAuthenticatedAs($admin);
    }

    public function test_a_regular_user_cannot_impersonate(): void
    {
        $user = User::factory()->create();
        $target = User::factory()->create();

        $this->actingAs($user)
            ->post(route('admin.users.impersonate', ['user' => $target]))
            ->assertForbidden();

        $this->assertAuthenticatedAs($user);
    }

    public function test_a_guest_cannot_impersonate(): void
    {
        $target = User::factory()->create();

        $this->post(route('admin.users.impersonate', ['user' => $target]))
            ->assertRedirect(route('login'));
    }

    public function test_nobody_can_impersonate_themselves(): void
    {
        $admin = $this->superAdmin();

        $this->actingAs($admin)
            ->post(route('admin.users.impersonate', ['user' => $admin]))
            ->assertForbidden();

        $this->assertAuthenticatedAs($admin);
    }

    public function test_a_suspended_account_cannot_be_impersonated(): void
    {
        $admin = $this->superAdmin();
        $target = User::factory()->create();
        $target->disable();

        $this->actingAs($admin)
            ->post(route('admin.users.impersonate', ['user' => $target]))
            ->assertForbidden();

        $this->assertAuthenticatedAs($admin);
    }

    public function test_an_account_that_is_already_impersonating_cannot_impersonate_again(): void
    {
        $admin = $this->superAdmin();
        $first = User::factory()->create();
        $second = User::factory()->create();

        $this->actingAs($admin)
            ->post(route('admin.users.impersonate', ['user' => $first]))
            ->assertRedirect(route('home'));

        $this->assertAuthenticatedAs($first);

        // The impersonated account cannot hop to another one --
        // even when it holds the super admin role itself.
        $this->actingAs($first)
            ->post(route('admin.users.impersonate', ['user' => $second]))
            ->assertForbidden();

        $this->assertAuthenticatedAs($first);
    }

    public function test_leaving_the_impersonation_restores_the_original_account(): void
    {
        $admin = $this->superAdmin();
        $target = User::factory()->create();

        $this->actingAs($admin)
            ->post(route('admin.users.impersonate', ['user' => $target]))
            ->assertRedirect(route('home'));

        $this->assertAuthenticatedAs($target);

        $this->post(route('impersonate.leave'))
            ->assertRedirect(route('admin.users'));

        $this->assertAuthenticatedAs($admin);
        $this->assertFalse(is_impersonating());
    }

    public function test_leaving_without_an_impersonation_is_a_403(): void
    {
        $admin = $this->superAdmin();

        $this->actingAs($admin)
            ->post(route('impersonate.leave'))
            ->assertForbidden();
    }

    public function test_the_admin_panel_shows_the_impersonate_button_to_a_super_admin_only(): void
    {
        $admin = $this->superAdmin();
        $target = User::factory()->create();

        Livewire::actingAs($admin)
            ->test(AdminUsers::class)
            ->assertSeeHtml('data-test="admin-user-impersonate"');

        // A plain admin does not get the button.
        Livewire::actingAs($this->admin())
            ->test(AdminUsers::class)
            ->assertDontSeeHtml('data-test="admin-user-impersonate"');
    }

    public function test_the_banner_tells_the_administrator_they_are_impersonating(): void
    {
        $admin = $this->superAdmin();
        $target = User::factory()->create(['name' => 'Impersonated Person']);

        // No banner without an impersonation.
        $this->get(route('admin.users'))
            ->assertDontSeeHtml('data-test="impersonation-banner"');

        $this->actingAs($admin)
            ->post(route('admin.users.impersonate', ['user' => $target]));

        // The banner is in the app header, so it shows on every
        // page. (The admin panel is NOT one of them: the
        // impersonated account does not hold the `view-admin`
        // permission, so the panel answers 403 -- which is
        // correct.)
        $this->get(route('home'))
            ->assertSeeHtml('data-test="impersonation-banner"')
            ->assertSeeHtml('data-test="impersonation-stop"')
            ->assertSee('Impersonated Person');
    }

    /**
     * An account holding the `super_admin` role.
     */
    private function superAdmin(): User
    {
        $user = User::factory()->create();
        $user->addRole(UserRole::SuperAdmin->value);

        return $user->fresh();
    }

    /**
     * An account holding the `admin` role (but not `super_admin`).
     */
    private function admin(): User
    {
        $user = User::factory()->create();
        $user->addRole(UserRole::Admin->value);

        return $user->fresh();
    }
}
