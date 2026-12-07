<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Enums\PersonaType;
use App\Enums\UserPermission;
use App\Enums\UserRole;
use App\Livewire\Admin\Roles as AdminRoles;
use App\Livewire\Admin\Users as AdminUsers;
use App\Models\Permission;
use App\Models\Persona;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\LaratrustSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The admin panel: who may open it, what may be changed there, and
 * the rules that protect the accounts from a compromised
 * administrator.
 */
class AdminPanelTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // The four roles and the six permissions.
        $this->seed(LaratrustSeeder::class);
    }

    private function makeUserWithRole(UserRole $role): User
    {
        $user = User::factory()->create();

        $user->addRole($role->value);

        return $user->refresh();
    }

    public function test_guests_are_redirected_to_the_login_screen(): void
    {
        $this->get(route('admin.dashboard'))->assertRedirect(route('login'));
        $this->get(route('admin.users'))->assertRedirect(route('login'));
        $this->get(route('admin.roles'))->assertRedirect(route('login'));
    }

    public function test_a_regular_user_cannot_open_the_admin_panel(): void
    {
        $listener = $this->makeUserWithRole(UserRole::Listener);

        $this->actingAs($listener)->get(route('admin.dashboard'))->assertForbidden();
        $this->actingAs($listener)->get(route('admin.users'))->assertForbidden();
        $this->actingAs($listener)->get(route('admin.roles'))->assertForbidden();
    }

    public function test_an_admin_can_open_every_page_of_the_panel(): void
    {
        $admin = $this->makeUserWithRole(UserRole::Admin);

        $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk();
        $this->actingAs($admin)->get(route('admin.users'))->assertOk();
        $this->actingAs($admin)->get(route('admin.roles'))->assertOk();
    }

    public function test_the_panel_renders_a_flux_sidebar_on_the_left(): void
    {
        $admin = $this->makeUserWithRole(UserRole::Admin);

        $response = $this->actingAs($admin)->get(route('admin.users'));

        $response->assertOk();

        // The theme's own sidebar component -- not hand-rolled markup.
        $response->assertSee('data-flux-sidebar', escape: false);
        $response->assertSee('data-flux-sidebar-nav', escape: false);
        $response->assertSee('data-flux-sidebar-item', escape: false);
        $response->assertSee('data-flux-main', escape: false);

        // The three destinations of the panel.
        $response->assertSee('admin-nav-dashboard', escape: false);
        $response->assertSee('admin-nav-users', escape: false);
        $response->assertSee('admin-nav-roles', escape: false);
        $response->assertSee('admin-nav-back', escape: false);

        // The drawer toggle for the small screens.
        $response->assertSee('data-flux-sidebar-toggle', escape: false);
    }

    public function test_the_laratrust_link_in_the_sidebar_is_reserved_for_the_super_admins(): void
    {
        $admin = $this->makeUserWithRole(UserRole::Admin);
        $superAdmin = $this->makeUserWithRole(UserRole::SuperAdmin);

        $this->actingAs($admin)
            ->get(route('admin.users'))
            ->assertDontSee('admin-nav-laratrust-panel', escape: false);

        $this->actingAs($superAdmin)
            ->get(route('admin.users'))
            ->assertSee('admin-nav-laratrust-panel', escape: false);
    }

    public function test_the_dashboard_shows_the_counters(): void
    {
        $admin = $this->makeUserWithRole(UserRole::Admin);
        $this->makeUserWithRole(UserRole::Artist);

        $response = $this->actingAs($admin)->get(route('admin.dashboard'));

        $response->assertOk();
        $response->assertSee('admin-stat-users');
        $response->assertSee('admin-stat-disabled');
    }

    public function test_an_admin_can_assign_a_role_to_a_user(): void
    {
        $admin = $this->makeUserWithRole(UserRole::Admin);
        $listener = $this->makeUserWithRole(UserRole::Listener);

        Livewire::actingAs($admin)
            ->test(AdminUsers::class)
            ->call('editRoles', $listener->id)
            ->assertSet('showRolesModal', true)
            ->set('selectedRoles', [UserRole::Listener->value, UserRole::Artist->value])
            ->call('saveRoles')
            ->assertHasNoErrors();

        // The listener kept the role and gained the artist one.
        $this->assertTrue($listener->refresh()->hasUserRole(UserRole::Listener));
        $this->assertTrue($listener->hasUserRole(UserRole::Artist));
    }

    public function test_an_admin_can_take_a_role_away(): void
    {
        $admin = $this->makeUserWithRole(UserRole::Admin);
        $artist = $this->makeUserWithRole(UserRole::Artist);

        Livewire::actingAs($admin)
            ->test(AdminUsers::class)
            ->call('editRoles', $artist->id)
            ->set('selectedRoles', [])
            ->call('saveRoles');

        $this->assertFalse($artist->refresh()->hasUserRole(UserRole::Artist));
    }

    public function test_a_user_without_the_permission_cannot_assign_roles(): void
    {
        // A custom role that opens the panel but cannot hand out roles.
        $role = Role::query()->create([
            'name' => 'viewer',
            'display_name' => 'Viewer',
        ]);

        $permission = Permission::query()->where('name', UserPermission::ViewAdmin->value)->firstOrFail();

        $role->permissions()->attach($permission->id);

        $viewer = User::factory()->create();
        $viewer->addRole($role);

        $target = $this->makeUserWithRole(UserRole::Listener);

        Livewire::actingAs($viewer)
            ->test(AdminUsers::class)
            ->call('editRoles', $target->id)
            ->call('saveRoles');

        // Nothing changed: the role the account had is still there
        // and it gained nothing.
        $this->assertTrue($target->refresh()->hasUserRole(UserRole::Listener));
        $this->assertFalse($target->hasUserRole(UserRole::Artist));
    }

    public function test_an_admin_cannot_change_their_own_roles(): void
    {
        $admin = $this->makeUserWithRole(UserRole::Admin);

        Livewire::actingAs($admin)
            ->test(AdminUsers::class)
            ->call('editRoles', $admin->id)
            ->call('saveRoles');

        $this->assertTrue($admin->refresh()->hasUserRole(UserRole::Admin));
    }

    public function test_only_a_super_admin_can_assign_the_super_admin_role(): void
    {
        $admin = $this->makeUserWithRole(UserRole::Admin);
        $target = $this->makeUserWithRole(UserRole::Listener);

        Livewire::actingAs($admin)
            ->test(AdminUsers::class)
            ->call('editRoles', $target->id)
            ->set('selectedRoles', [UserRole::SuperAdmin->value])
            ->call('saveRoles');

        $this->assertFalse($target->refresh()->hasUserRole(UserRole::SuperAdmin));
    }

    public function test_a_super_admin_can_assign_the_super_admin_role(): void
    {
        $superAdmin = $this->makeUserWithRole(UserRole::SuperAdmin);
        $target = $this->makeUserWithRole(UserRole::Listener);

        Livewire::actingAs($superAdmin)
            ->test(AdminUsers::class)
            ->call('editRoles', $target->id)
            ->set('selectedRoles', [UserRole::SuperAdmin->value])
            ->call('saveRoles');

        $this->assertTrue($target->refresh()->hasUserRole(UserRole::SuperAdmin));
    }

    public function test_an_admin_can_disable_a_user_account(): void
    {
        $admin = $this->makeUserWithRole(UserRole::Admin);
        $target = $this->makeUserWithRole(UserRole::Listener);

        $this->assertFalse($target->isDisabled());

        Livewire::actingAs($admin)
            ->test(AdminUsers::class)
            ->call('toggleDisabled', $target->id);

        $this->assertTrue($target->refresh()->isDisabled());
        $this->assertNotNull($target->disabled_at);
    }

    public function test_an_admin_can_restore_a_disabled_account(): void
    {
        $admin = $this->makeUserWithRole(UserRole::Admin);
        $target = $this->makeUserWithRole(UserRole::Listener);
        $target->disable();

        Livewire::actingAs($admin)
            ->test(AdminUsers::class)
            ->call('toggleDisabled', $target->id);

        $this->assertFalse($target->refresh()->isDisabled());
        $this->assertNull($target->disabled_at);
    }

    public function test_an_admin_cannot_disable_their_own_account(): void
    {
        $admin = $this->makeUserWithRole(UserRole::Admin);

        Livewire::actingAs($admin)
            ->test(AdminUsers::class)
            ->call('toggleDisabled', $admin->id);

        $this->assertFalse($admin->refresh()->isDisabled());
    }

    public function test_a_disabled_user_cannot_sign_in(): void
    {
        $user = User::factory()->create(['password' => 'password']);
        $user->addRole(UserRole::Listener->value);
        $user->disable();

        $response = $this->post(route('login'), [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $response->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_a_disabled_user_is_signed_out_on_the_next_request(): void
    {
        $admin = $this->makeUserWithRole(UserRole::Admin);
        $target = $this->makeUserWithRole(UserRole::Listener);

        // The session is open ...
        $this->actingAs($target)->get(route('home'))->assertOk();

        // ... and the account is suspended afterwards.
        $target->disable();

        $this->actingAs($target)
            ->get(route('home'))
            ->assertRedirect(route('login'));
    }

    public function test_a_user_without_the_permission_cannot_disable_an_account(): void
    {
        $role = Role::query()->create([
            'name' => 'viewer',
            'display_name' => 'Viewer',
        ]);

        $permission = Permission::query()->where('name', UserPermission::ViewAdmin->value)->firstOrFail();

        $role->permissions()->attach($permission->id);

        $viewer = User::factory()->create();
        $viewer->addRole($role);

        $target = $this->makeUserWithRole(UserRole::Listener);

        Livewire::actingAs($viewer)
            ->test(AdminUsers::class)
            ->call('toggleDisabled', $target->id);

        $this->assertFalse($target->refresh()->isDisabled());
    }

    public function test_the_users_page_can_be_searched_and_filtered(): void
    {
        $admin = $this->makeUserWithRole(UserRole::Admin);

        $artist = User::factory()->create(['name' => 'Zaphod Beeblebrox']);
        $artist->addRole(UserRole::Artist->value);

        Livewire::actingAs($admin)
            ->test(AdminUsers::class)
            ->set('search', 'Zaphod')
            ->assertSee('Zaphod Beeblebrox');

        Livewire::actingAs($admin)
            ->test(AdminUsers::class)
            ->set('role', UserRole::Artist->value)
            ->assertSee('Zaphod Beeblebrox');
    }

    public function test_the_roles_page_lists_the_built_in_roles(): void
    {
        $admin = $this->makeUserWithRole(UserRole::Admin);

        $response = $this->actingAs($admin)->get(route('admin.roles'));

        $response->assertOk();
        $response->assertSee('Super Admin');
        $response->assertSee('Artist');
        $response->assertSee('Listener');
    }

    public function test_a_super_admin_can_change_the_permissions_of_a_role(): void
    {
        $superAdmin = $this->makeUserWithRole(UserRole::SuperAdmin);

        $artistRole = Role::query()->where('name', UserRole::Artist->value)->firstOrFail();

        Livewire::actingAs($superAdmin)
            ->test(AdminRoles::class)
            ->call('editPermissions', $artistRole->id)
            ->set('selectedPermissions', [UserPermission::ManageUsers->value])
            ->call('savePermissions')
            ->assertHasNoErrors();

        $this->assertTrue($artistRole->refresh()->hasPermission(UserPermission::ManageUsers->value));
    }

    public function test_the_permissions_of_the_super_admin_role_cannot_be_changed(): void
    {
        $superAdmin = $this->makeUserWithRole(UserRole::SuperAdmin);

        $rootRole = Role::query()->where('name', UserRole::SuperAdmin->value)->firstOrFail();

        Livewire::actingAs($superAdmin)
            ->test(AdminRoles::class)
            ->call('editPermissions', $rootRole->id)
            ->set('selectedPermissions', [])
            ->call('savePermissions');

        $this->assertTrue($rootRole->refresh()->hasPermission(UserPermission::ManageRoles->value));
    }

    public function test_a_super_admin_can_create_and_delete_a_custom_role(): void
    {
        $superAdmin = $this->makeUserWithRole(UserRole::SuperAdmin);

        Livewire::actingAs($superAdmin)
            ->test(AdminRoles::class)
            ->set('newRoleName', 'Curator')
            ->set('newRoleDisplayName', 'Curator')
            ->call('createRole')
            ->assertHasNoErrors();

        $role = Role::query()->where('name', 'curator')->first();

        $this->assertNotNull($role);

        Livewire::actingAs($superAdmin)
            ->test(AdminRoles::class)
            ->call('deleteRole', $role->id);

        $this->assertNull(Role::query()->where('name', 'curator')->first());
    }

    public function test_the_built_in_roles_cannot_be_deleted(): void
    {
        $superAdmin = $this->makeUserWithRole(UserRole::SuperAdmin);

        $listenerRole = Role::query()->where('name', UserRole::Listener->value)->firstOrFail();

        Livewire::actingAs($superAdmin)
            ->test(AdminRoles::class)
            ->call('deleteRole', $listenerRole->id);

        $this->assertNotNull(Role::query()->where('name', UserRole::Listener->value)->first());
    }

    public function test_the_admin_link_only_shows_up_for_administrators(): void
    {
        $admin = $this->makeUserWithRole(UserRole::Admin);
        $listener = $this->makeUserWithRole(UserRole::Listener);

        $this->actingAs($admin)
            ->get(route('home'))
            ->assertSee('overflow-admin', escape: false);

        $this->actingAs($listener)
            ->get(route('home'))
            ->assertDontSee('overflow-admin', escape: false);
    }

    public function test_a_new_registration_gets_the_listener_role(): void
    {
        $this->post(route('register'), [
            'name' => 'Ford Prefect',
            'email' => 'ford@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'terms' => '1',
        ]);

        $user = User::query()->where('email', 'ford@example.com')->firstOrFail();

        $this->assertTrue($user->hasUserRole(UserRole::Listener));
    }

    public function test_the_laratrust_panel_is_only_open_to_a_super_admin(): void
    {
        $admin = $this->makeUserWithRole(UserRole::Admin);
        $superAdmin = $this->makeUserWithRole(UserRole::SuperAdmin);

        $this->actingAs($admin)
            ->get(url('/admin/laratrust/roles-assignment'))
            ->assertForbidden();

        $this->actingAs($superAdmin)
            ->get(url('/admin/laratrust/roles-assignment'))
            ->assertOk();
    }

    public function test_an_admin_can_edit_the_details_of_an_account(): void
    {
        $admin = $this->makeUserWithRole(UserRole::Admin);
        $target = $this->makeUserWithRole(UserRole::Listener);

        Livewire::actingAs($admin)
            ->test(AdminUsers::class)
            ->call('editAccount', $target->id)
            ->assertSet('showAccountModal', true)
            ->assertSet('editName', $target->name)
            ->assertSet('editEmail', $target->email)
            ->set('editName', 'Grace Hopper')
            ->set('editUsername', 'grace-hopper')
            ->set('editEmail', 'grace@example.com')
            ->call('saveAccount')
            ->assertHasNoErrors()
            ->assertSet('showAccountModal', false);

        $target->refresh();

        $this->assertSame('Grace Hopper', $target->name);
        $this->assertSame('grace-hopper', $target->username);
        $this->assertSame('grace@example.com', $target->email);
    }

    public function test_editing_an_account_validates_the_input(): void
    {
        $admin = $this->makeUserWithRole(UserRole::Admin);
        $target = $this->makeUserWithRole(UserRole::Listener);

        Livewire::actingAs($admin)
            ->test(AdminUsers::class)
            ->call('editAccount', $target->id)
            ->set('editName', '')
            ->set('editEmail', 'not-an-email')
            ->call('saveAccount')
            ->assertHasErrors(['editName', 'editEmail']);

        $this->assertNotSame('', $target->refresh()->name);
    }

    public function test_a_duplicate_email_is_refused(): void
    {
        $admin = $this->makeUserWithRole(UserRole::Admin);
        $target = $this->makeUserWithRole(UserRole::Listener);
        $other = $this->makeUserWithRole(UserRole::Listener);

        Livewire::actingAs($admin)
            ->test(AdminUsers::class)
            ->call('editAccount', $target->id)
            ->set('editEmail', $other->email)
            ->call('saveAccount')
            ->assertHasErrors('editEmail');

        $this->assertNotSame($other->email, $target->refresh()->email);
    }

    public function test_changing_the_email_resets_the_verification(): void
    {
        $admin = $this->makeUserWithRole(UserRole::Admin);
        $target = $this->makeUserWithRole(UserRole::Listener);

        $this->assertNotNull($target->email_verified_at);

        Livewire::actingAs($admin)
            ->test(AdminUsers::class)
            ->call('editAccount', $target->id)
            ->set('editEmail', 'new-address@example.com')
            ->call('saveAccount')
            ->assertHasNoErrors();

        $this->assertNull($target->refresh()->email_verified_at);
    }

    public function test_a_user_without_the_permission_cannot_edit_an_account(): void
    {
        $role = Role::query()->create([
            'name' => 'viewer',
            'display_name' => 'Viewer',
        ]);

        $permission = Permission::query()->where('name', UserPermission::ViewAdmin->value)->firstOrFail();

        $role->permissions()->attach($permission->id);

        $viewer = User::factory()->create();
        $viewer->addRole($role);

        $target = $this->makeUserWithRole(UserRole::Listener);
        $name = $target->name;

        Livewire::actingAs($viewer)
            ->test(AdminUsers::class)
            ->call('editAccount', $target->id)
            ->assertSet('showAccountModal', false)
            ->call('saveAccount');

        $this->assertSame($name, $target->refresh()->name);
    }

    public function test_only_a_super_admin_can_change_the_email_of_a_super_admin(): void
    {
        $admin = $this->makeUserWithRole(UserRole::Admin);
        $superAdmin = $this->makeUserWithRole(UserRole::SuperAdmin);
        $email = $superAdmin->email;

        Livewire::actingAs($admin)
            ->test(AdminUsers::class)
            ->call('editAccount', $superAdmin->id)
            ->set('editEmail', 'hijacked@example.com')
            ->call('saveAccount');

        $this->assertSame($email, $superAdmin->refresh()->email);
    }

    public function test_a_super_admin_can_change_the_email_of_another_super_admin(): void
    {
        $superAdmin = $this->makeUserWithRole(UserRole::SuperAdmin);
        $other = $this->makeUserWithRole(UserRole::SuperAdmin);

        Livewire::actingAs($superAdmin)
            ->test(AdminUsers::class)
            ->call('editAccount', $other->id)
            ->set('editEmail', 'moved@example.com')
            ->call('saveAccount')
            ->assertHasNoErrors();

        $this->assertSame('moved@example.com', $other->refresh()->email);
    }

    public function test_the_artist_role_shows_a_badge_on_the_profile(): void
    {
        // The badge reflects the PERSONA's type, not the managing
        // account's role: an artist-type persona carries it, a
        // label-type one does not.
        $artistPersona = Persona::factory()->create(['type' => PersonaType::Artist]);
        $labelPersona = Persona::factory()->create(['type' => PersonaType::Label]);

        $this->get(route('persona.show', ['persona' => $artistPersona->slug]))
            ->assertSee('profile-artist-badge');

        $this->get(route('persona.show', ['persona' => $labelPersona->slug]))
            ->assertDontSee('profile-artist-badge');
    }

    public function test_the_role_assign_command_gives_a_role_to_an_account(): void
    {
        $user = User::factory()->create(['email' => 'boss@example.com']);

        $this->artisan('role:assign', ['email' => 'boss@example.com', 'role' => 'super_admin'])
            ->assertSuccessful();

        $this->assertTrue($user->refresh()->hasUserRole(UserRole::SuperAdmin));
    }

    public function test_the_role_assign_command_refuses_an_unknown_role(): void
    {
        $user = User::factory()->create(['email' => 'boss@example.com']);

        $this->artisan('role:assign', ['email' => 'boss@example.com', 'role' => 'wizard'])
            ->assertFailed();

        $this->assertFalse($user->refresh()->hasUserRole(UserRole::SuperAdmin));
    }

    public function test_the_role_assign_command_refuses_an_unknown_account(): void
    {
        $this->artisan('role:assign', ['email' => 'nobody@example.com', 'role' => 'super_admin'])
            ->assertFailed();
    }
}
