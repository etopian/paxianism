<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Enums\UserPermission;
use App\Enums\UserRole;
use App\Livewire\Admin\Actions\SetPersonaBlocked;
use App\Livewire\Admin\Personas as AdminPersonas;
use App\Models\Permission;
use App\Models\Persona;
use App\Models\Role;
use App\Models\Track;
use App\Models\User;
use Database\Seeders\LaratrustSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Livewire\Livewire;
use Tests\Support\PersonaTest;
use Tests\TestCase;

/**
 * The persona management page of the admin panel (`/admin/personas`)
 * and the `SetPersonaBlocked` action behind it.
 *
 * The page mirrors `/admin/users`: searchable, filterable, one
 * moderation action per row. The owner column shows the OWNING
 * ACCOUNT as plain text (this is an account surface -- the names are
 * never links). Blocking needs the `moderate-content` permission.
 */
class PersonasAdminTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // The four roles and the eight permissions.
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
        $this->get(route('admin.personas'))->assertRedirect(route('login'));
    }

    public function test_an_admin_sees_the_personas_with_their_owning_accounts(): void
    {
        $owner = $this->makeUserWithRole(UserRole::Listener);
        $persona = PersonaTest::personaOf($owner);
        Track::factory()->for($persona)->count(2)->create();

        $admin = $this->makeUserWithRole(UserRole::Admin);

        $response = $this->actingAs($admin)
            ->get(route('admin.personas'))
            ->assertOk();

        $response->assertSee('admin-personas-table', escape: false);
        $response->assertSee('admin-persona-row', escape: false);
        $response->assertSee($persona->name, false);
        $response->assertSee('/p/'.$persona->slug, false);

        // The owner column: the ACCOUNT behind the persona, as
        // plain text (never linked).
        $response->assertSee('data-test="admin-persona-owner"', escape: false);
        $response->assertSee($owner->name, false);
        $response->assertSee($owner->email, false);

        // The moderation action.
        $response->assertSee('data-test="admin-persona-toggle-blocked"', escape: false);

        // The sidebar carries the new destination.
        $response->assertSee('admin-nav-personas', escape: false);
    }

    public function test_the_search_finds_a_persona_by_name_slug_and_owner(): void
    {
        $owner = $this->makeUserWithRole(UserRole::Listener);
        $persona = PersonaTest::personaOf($owner);
        $other = $this->makeUserWithRole(UserRole::Listener);
        $otherPersona = PersonaTest::personaOf($other);

        $admin = $this->makeUserWithRole(UserRole::Admin);

        // By persona name.
        Livewire::actingAs($admin)
            ->test(AdminPersonas::class)
            ->set('search', $persona->name)
            ->assertSee($persona->name, false)
            ->assertDontSee($otherPersona->name, false);

        // By persona slug.
        Livewire::actingAs($admin)
            ->test(AdminPersonas::class)
            ->set('search', $persona->slug)
            ->assertSee($persona->name, false)
            ->assertDontSee($otherPersona->name, false);

        // By the OWNING account's email -- the moderation flow
        // usually starts from a report that names the account.
        Livewire::actingAs($admin)
            ->test(AdminPersonas::class)
            ->set('search', $owner->email)
            ->assertSee($persona->name, false)
            ->assertDontSee($otherPersona->name, false);
    }

    public function test_the_status_filter_separates_blocked_and_active(): void
    {
        $owner = $this->makeUserWithRole(UserRole::Listener);
        $persona = PersonaTest::personaOf($owner);
        $persona->forceFill(['blocked_at' => now()])->save();

        $admin = $this->makeUserWithRole(UserRole::Admin);

        // "Blocked" lists the blocked persona (the admin page is
        // where a blocked persona is reviewed).
        Livewire::actingAs($admin)
            ->test(AdminPersonas::class)
            ->set('status', 'blocked')
            ->assertSee($persona->name, false);

        // "Active" hides it.
        Livewire::actingAs($admin)
            ->test(AdminPersonas::class)
            ->set('status', 'active')
            ->assertDontSee($persona->name, false);
    }

    public function test_an_admin_can_block_and_unblock_a_persona(): void
    {
        $owner = $this->makeUserWithRole(UserRole::Listener);
        $persona = PersonaTest::personaOf($owner);

        $admin = $this->makeUserWithRole(UserRole::Admin);

        Livewire::actingAs($admin)
            ->test(AdminPersonas::class)
            ->call('toggleBlocked', $persona->id)
            ->assertHasNoErrors();

        $persona->refresh();
        $this->assertTrue($persona->isBlocked());
        $this->assertNotNull($persona->blocked_at);

        Livewire::actingAs($admin)
            ->test(AdminPersonas::class)
            ->call('toggleBlocked', $persona->id)
            ->assertHasNoErrors();

        $persona->refresh();
        $this->assertFalse($persona->isBlocked());
        $this->assertNull($persona->blocked_at);
    }

    public function test_blocking_is_idempotent_and_keeps_the_first_timestamp(): void
    {
        $persona = PersonaTest::personaOf(User::factory()->create());
        $persona->forceFill(['blocked_at' => '2026-01-01 08:00:00'])->save();

        $admin = $this->makeUserWithRole(UserRole::Admin);

        Auth::login($admin);

        (new SetPersonaBlocked)->handle($persona->refresh(), true);

        $persona->refresh();
        $this->assertSame('2026-01-01 08:00:00', $persona->blocked_at->toDateTimeString());
    }

    public function test_a_viewer_without_moderate_content_cannot_block(): void
    {
        // A custom role that opens the panel but cannot moderate.
        $role = Role::query()->create([
            'name' => 'panel-viewer',
            'display_name' => 'Panel viewer',
        ]);

        $permission = Permission::query()->where('name', UserPermission::ViewAdmin->value)->firstOrFail();
        $role->permissions()->attach($permission->id);

        $viewer = User::factory()->create();
        $viewer->addRole($role);

        $persona = PersonaTest::personaOf(User::factory()->create());

        // The page renders, but the block button is not there.
        $this->actingAs($viewer)
            ->get(route('admin.personas'))
            ->assertOk()
            ->assertDontSee('data-test="admin-persona-toggle-blocked"', escape: false);

        // And the action refuses on the server (a hidden button is
        // not an authorization check).
        $this->actingAs($viewer);
        Auth::login($viewer);

        $this->expectException(AuthorizationException::class);

        (new SetPersonaBlocked)->handle($persona, true);
    }

    public function test_a_guest_cannot_invoke_the_block_action(): void
    {
        $persona = PersonaTest::personaOf(User::factory()->create());

        $this->expectException(AuthorizationException::class);

        (new SetPersonaBlocked)->handle($persona, true);
    }
}
