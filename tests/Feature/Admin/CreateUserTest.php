<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Enums\UserPermission;
use App\Enums\UserRole;
use App\Livewire\Admin\Actions\CreateUserAccount;
use App\Livewire\Admin\Users;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\LaratrustSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The "create user" button and modal of the user admin page.
 *
 * An administrator creates a FULL account: it gets the personal
 * team, the default persona (the public identity it acts as), the
 * roles and a password it can sign in with.
 */
class CreateUserTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(LaratrustSeeder::class);
    }

    private function admin(): User
    {
        $user = User::factory()->create();
        $user->addRole(UserRole::Admin->value);

        return $user->refresh();
    }

    public function test_the_button_is_offered_to_an_administrator(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->get(route('admin.users'))
            ->assertOk()
            ->assertSee('admin-create-user-button', false)
            ->assertSee('admin-create-user-modal', false);
    }

    public function test_the_button_is_not_offered_without_the_permission(): void
    {
        // A custom role that may OPEN the panel but not manage the
        // accounts.
        $role = Role::query()->create([
            'name' => 'viewer',
            'display_name' => 'Viewer',
        ]);
        $permission = Permission::query()
            ->where('name', UserPermission::ViewAdmin->value)
            ->first();
        $role->permissions()->sync([$permission->id]);

        $viewer = User::factory()->create();
        $viewer->addRole($role->name);
        $viewer = $viewer->refresh();

        $this->assertTrue($viewer->hasUserPermission(UserPermission::ViewAdmin));
        $this->assertFalse($viewer->hasUserPermission(UserPermission::ManageUsers));

        $this->actingAs($viewer)
            ->get(route('admin.users'))
            ->assertOk()
            ->assertDontSee('admin-create-user-button', false);
    }

    public function test_a_hand_crafted_call_cannot_open_the_modal_without_the_permission(): void
    {
        $listener = User::factory()->create();
        $listener->addRole(UserRole::Listener->value);
        $listener = $listener->refresh();

        Livewire::actingAs($listener)
            ->test(Users::class)
            ->call('openCreateModal')
            ->assertSet('showCreateModal', false);
    }

    public function test_the_administrator_can_create_an_account(): void
    {
        $admin = $this->admin();

        Livewire::actingAs($admin)
            ->test(Users::class)
            ->call('openCreateModal')
            ->assertSet('showCreateModal', true)
            ->set('createName', 'Ada Lovelace')
            ->set('createUsername', 'ada')
            ->set('createEmail', 'ada@example.test')
            ->set('createPassword', 'correct-horse')
            ->set('createPasswordConfirmation', 'correct-horse')
            ->call('saveCreate')
            ->assertHasNoErrors()
            ->assertSet('showCreateModal', false);

        $created = User::query()->where('email', 'ada@example.test')->first();

        $this->assertNotNull($created);
        $this->assertSame('Ada Lovelace', $created->name);
        $this->assertSame('ada', $created->username);
        $this->assertTrue(Hash::check('correct-horse', $created->password));

        // The account is a FULL account: it has a persona to act as.
        $this->assertNotNull($created->defaultPersona());
        $this->assertSame('Ada Lovelace', $created->defaultPersona()?->name);
    }

    public function test_the_new_account_is_verified_when_the_administrator_says_so(): void
    {
        $admin = $this->admin();

        Livewire::actingAs($admin)
            ->test(Users::class)
            ->set('createName', 'Ada Lovelace')
            ->set('createUsername', 'ada')
            ->set('createEmail', 'ada@example.test')
            ->set('createPassword', 'correct-horse')
            ->set('createPasswordConfirmation', 'correct-horse')
            ->set('createEmailVerified', true)
            ->call('saveCreate')
            ->assertHasNoErrors();

        $created = User::query()->where('email', 'ada@example.test')->first();

        $this->assertNotNull($created?->email_verified_at);
    }

    public function test_the_password_has_to_be_confirmed(): void
    {
        $admin = $this->admin();

        Livewire::actingAs($admin)
            ->test(Users::class)
            ->set('createName', 'Ada Lovelace')
            ->set('createUsername', 'ada')
            ->set('createEmail', 'ada@example.test')
            ->set('createPassword', 'correct-horse')
            ->set('createPasswordConfirmation', 'something-else')
            ->call('saveCreate')
            ->assertHasErrors('createPasswordConfirmation');

        $this->assertDatabaseMissing('users', ['email' => 'ada@example.test']);
    }

    public function test_the_email_address_must_be_unique(): void
    {
        $admin = $this->admin();
        User::factory()->create(['email' => 'taken@example.test']);

        Livewire::actingAs($admin)
            ->test(Users::class)
            ->set('createName', 'Ada Lovelace')
            ->set('createUsername', 'ada')
            ->set('createEmail', 'taken@example.test')
            ->set('createPassword', 'correct-horse')
            ->set('createPasswordConfirmation', 'correct-horse')
            ->call('saveCreate')
            ->assertHasErrors('createEmail');
    }

    public function test_the_roles_can_be_handed_out_at_creation(): void
    {
        $admin = $this->admin();

        Livewire::actingAs($admin)
            ->test(Users::class)
            ->set('createName', 'Ada Lovelace')
            ->set('createUsername', 'ada')
            ->set('createEmail', 'ada@example.test')
            ->set('createPassword', 'correct-horse')
            ->set('createPasswordConfirmation', 'correct-horse')
            ->set('createRoles', [UserRole::Artist->value])
            ->call('saveCreate')
            ->assertHasNoErrors();

        $created = User::query()->where('email', 'ada@example.test')->first();

        $this->assertNotNull($created);
        $this->assertTrue($created->hasUserRole(UserRole::Artist));
        // The default role is always there.
        $this->assertTrue($created->hasUserRole(UserRole::Listener));
    }

    public function test_an_administrator_without_the_assign_roles_permission_cannot_hand_out_roles(): void
    {
        $admin = $this->admin();

        // A custom role that may manage the accounts but not the
        // roles.
        $role = Role::query()->create([
            'name' => 'account-manager',
            'display_name' => 'Account manager',
        ]);
        $permission = Permission::query()
            ->where('name', UserPermission::ManageUsers->value)
            ->first();
        $role->permissions()->sync([$permission->id]);

        $manager = User::factory()->create();
        $manager->addRole($role->name);

        $this->assertTrue($manager->refresh()->hasUserPermission(UserPermission::ManageUsers));
        $this->assertFalse($manager->hasUserPermission(UserPermission::AssignRoles));

        // The component does not even offer the roles.
        Livewire::actingAs($manager)
            ->test(Users::class)
            ->set('createName', 'Ada Lovelace')
            ->set('createUsername', 'ada')
            ->set('createEmail', 'ada@example.test')
            ->set('createPassword', 'correct-horse')
            ->set('createPasswordConfirmation', 'correct-horse')
            ->set('createRoles', [UserRole::Admin->value])
            ->call('saveCreate')
            ->assertHasNoErrors();

        $created = User::query()->where('email', 'ada@example.test')->first();

        $this->assertNotNull($created);
        $this->assertFalse($created->hasUserRole(UserRole::Admin));
    }

    public function test_only_a_super_admin_can_create_a_super_admin(): void
    {
        $admin = $this->admin();

        $this->expectException(AuthorizationException::class);

        app(CreateUserAccount::class)->handle(
            $admin,
            [
                'name' => 'Ada Lovelace',
                'username' => 'ada',
                'email' => 'ada@example.test',
                'password' => 'correct-horse',
                'password_confirmation' => 'correct-horse',
                'roles' => [UserRole::SuperAdmin->value],
            ],
        );
    }

    public function test_a_super_admin_can_create_a_super_admin(): void
    {
        $superAdmin = User::factory()->create();
        $superAdmin->addRole(UserRole::SuperAdmin->value);
        $superAdmin = $superAdmin->refresh();

        $created = app(CreateUserAccount::class)->handle(
            $superAdmin,
            [
                'name' => 'Ada Lovelace',
                'username' => 'ada',
                'email' => 'ada@example.test',
                'password' => 'correct-horse',
                'password_confirmation' => 'correct-horse',
                'roles' => [UserRole::SuperAdmin->value],
            ],
        );

        $this->assertTrue($created->hasUserRole(UserRole::SuperAdmin));
    }

    public function test_the_action_refuses_an_administrator_without_the_permission(): void
    {
        $listener = User::factory()->create();
        $listener->addRole(UserRole::Listener->value);
        $listener = $listener->refresh();

        $this->expectException(AuthorizationException::class);

        app(CreateUserAccount::class)->handle(
            $listener,
            [
                'name' => 'Ada Lovelace',
                'username' => 'ada',
                'email' => 'ada@example.test',
                'password' => 'correct-horse',
                'password_confirmation' => 'correct-horse',
            ],
        );
    }
}
