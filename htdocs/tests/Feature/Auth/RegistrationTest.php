<?php

namespace Tests\Feature\Auth;

use App\Enums\UserPermission;
use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_screen_can_be_rendered(): void
    {
        $response = $this->get(route('register'));

        $response->assertOk();
    }

    public function test_new_users_can_register(): void
    {
        $response = $this->post(route('register.store'), [
            'name' => 'John Doe',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'terms' => '1',
        ]);

        $user = User::where('email', 'test@example.com')->first();

        $response->assertSessionHasNoErrors()
            ->assertRedirect(route('dashboard', absolute: false));

        $this->assertAuthenticated();

        $this->assertNotNull(
            $user?->terms_accepted_at,
            'The moment the terms were accepted has to be recorded on the account.',
        );
    }

    public function test_new_users_get_the_artist_and_the_listener_role(): void
    {
        $this->post(route('register.store'), [
            'name' => 'John Doe',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'terms' => '1',
        ])->assertSessionHasNoErrors();

        $user = User::query()->where('email', 'test@example.com')->firstOrFail();

        $this->assertTrue($user->hasUserRole(UserRole::Artist));
        $this->assertTrue($user->hasUserRole(UserRole::Listener));
        // The administrative roles are handed out from the admin panel.
        $this->assertFalse($user->hasUserRole(UserRole::Admin));
        $this->assertFalse($user->hasUserRole(UserRole::SuperAdmin));
        // The artist role carries `manage-personas`: a new account may
        // run its public identities straight away.
        $this->assertTrue($user->hasUserPermission(UserPermission::ManagePersonas));
    }

    public function test_registration_requires_the_terms_to_be_accepted(): void
    {
        $response = $this->post(route('register.store'), [
            'name' => 'John Doe',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $response->assertSessionHasErrors('terms');

        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => 'test@example.com']);
    }

    public function test_the_registration_form_asks_for_the_agreement(): void
    {
        $response = $this->get(route('register'));

        $response->assertOk()
            ->assertSee('name="terms"', false)
            ->assertSee(route('terms.show'), false)
            ->assertSee(route('policy.show'), false);
    }
}
