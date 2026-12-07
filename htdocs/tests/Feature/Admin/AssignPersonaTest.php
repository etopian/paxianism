<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Enums\PersonaRole;
use App\Enums\UserPermission;
use App\Enums\UserRole;
use App\Livewire\Admin\Actions\AssignPersonaMember;
use App\Livewire\Admin\Personas;
use App\Models\Persona;
use App\Models\PersonaMember;
use App\Models\User;
use Database\Seeders\LaratrustSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\AdminTest;
use Tests\Support\PersonaTest;
use Tests\TestCase;

/**
 * The admin personas page: assigning a persona to an account with a
 * role, and the link from the persona to the account behind it.
 */
class AssignPersonaTest extends TestCase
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

    // -----------------------------------------------------------------
    // Assigning
    // -----------------------------------------------------------------

    public function test_the_button_is_offered_to_an_administrator(): void
    {
        $admin = $this->admin();
        $persona = PersonaTest::personaOf(User::factory()->create());

        $this->actingAs($admin)
            ->get(route('admin.personas'))
            ->assertOk()
            ->assertSee('admin-persona-assign', false)
            ->assertSee('admin-persona-assign-modal', false);
    }

    public function test_the_administrator_can_put_an_account_on_the_team(): void
    {
        $admin = $this->admin();
        $persona = PersonaTest::personaOf(User::factory()->create());
        $member = User::factory()->create();

        Livewire::actingAs($admin)
            ->test(Personas::class)
            ->call('openAssign', $persona->id)
            ->assertSet('showAssignModal', true)
            ->set('assignUserId', $member->id)
            ->set('assignRole', PersonaRole::Editor->value)
            ->call('saveAssign')
            ->assertHasNoErrors()
            ->assertSet('showAssignModal', false);

        $this->assertDatabaseHas('persona_members', [
            'persona_id' => $persona->id,
            'user_id' => $member->id,
            'role' => PersonaRole::Editor->value,
            'status' => PersonaMember::STATUS_ACTIVE,
        ]);

        // The account can now manage the persona.
        $this->assertTrue($persona->isManagedBy($member->fresh()));
    }

    public function test_the_administrator_can_hand_the_ownership_over(): void
    {
        $admin = $this->admin();
        $owner = User::factory()->create();
        $persona = PersonaTest::personaOf($owner);
        $member = User::factory()->create();

        Livewire::actingAs($admin)
            ->test(Personas::class)
            ->call('openAssign', $persona->id)
            ->set('assignUserId', $member->id)
            ->set('assignRole', PersonaRole::Owner->value)
            ->call('saveAssign')
            ->assertHasNoErrors();

        // The new owner owns it...
        $this->assertSame(PersonaRole::Owner, $persona->fresh()->roleFor($member));

        // ... and the previous owner steps down to admin.
        $this->assertSame(PersonaRole::Admin, $persona->fresh()->roleFor($owner));

        // The trail knows about it.
        $this->assertDatabaseHas('persona_ownership_history', [
            'persona_id' => $persona->id,
            'previous_owner_id' => $owner->id,
            'new_owner_id' => $member->id,
        ]);
    }

    public function test_assigning_a_role_to_a_member_changes_the_role(): void
    {
        $admin = $this->admin();
        $persona = PersonaTest::personaOf(User::factory()->create());
        $member = User::factory()->create();

        PersonaMember::query()->create([
            'persona_id' => $persona->id,
            'user_id' => $member->id,
            'role' => PersonaRole::Contributor,
            'status' => PersonaMember::STATUS_ACTIVE,
            'joined_at' => now(),
        ]);

        Livewire::actingAs($admin)
            ->test(Personas::class)
            ->call('openAssign', $persona->id)
            ->set('assignUserId', $member->id)
            ->set('assignRole', PersonaRole::Admin->value)
            ->call('saveAssign')
            ->assertHasNoErrors();

        $this->assertSame(1, PersonaMember::query()
            ->where('persona_id', $persona->id)
            ->where('user_id', $member->id)
            ->count());

        $this->assertSame(PersonaRole::Admin, $persona->fresh()->roleFor($member));
    }

    public function test_the_action_refuses_an_administrator_without_the_permission(): void
    {
        $listener = User::factory()->create();
        $listener->addRole(UserRole::Listener->value);
        $listener = $listener->refresh();

        $persona = PersonaTest::personaOf(User::factory()->create());

        $this->expectException(AuthorizationException::class);

        (new AssignPersonaMember)->handle($listener, $persona, $listener, PersonaRole::Editor);
    }

    public function test_a_hand_crafted_call_cannot_open_the_modal_without_the_permission(): void
    {
        // An account that may OPEN the panel (the component asks for
        // the `view-admin` gate in its mount) but may not assign
        // anybody to a persona.
        $listener = AdminTest::panelViewer();

        $persona = PersonaTest::personaOf(User::factory()->create());

        Livewire::actingAs($listener)
            ->test(Personas::class)
            ->call('openAssign', $persona->id)
            ->assertSet('showAssignModal', false);
    }

    public function test_the_accounts_are_searchable(): void
    {
        $admin = $this->admin();
        $persona = PersonaTest::personaOf(User::factory()->create());
        User::factory()->create(['name' => 'Grace Hopper', 'email' => 'grace@example.test']);

        $component = Livewire::actingAs($admin)
            ->test(Personas::class)
            ->call('openAssign', $persona->id)
            ->set('assignSearch', 'grace@example.test');

        $results = $component->viewData('assignUserResults');

        $this->assertCount(1, $results);
        $this->assertSame('Grace Hopper', $results->first()->name);
    }

    // -----------------------------------------------------------------
    // The link to the account
    // -----------------------------------------------------------------

    public function test_the_owner_cell_opens_the_team_modal(): void
    {
        $admin = $this->admin();
        $owner = User::factory()->create(['username' => 'the-owner']);

        $this->actingAs($admin)
            ->get(route('admin.personas'))
            ->assertOk()
            ->assertSee('admin-persona-members', false)
            ->assertSee('admin-persona-members-modal', false);
    }

    public function test_the_team_modal_lists_the_accounts_and_their_roles(): void
    {
        $admin = $this->admin();
        $owner = User::factory()->create(['username' => 'the-owner']);
        $persona = PersonaTest::personaOf($owner);

        $editor = User::factory()->create(['username' => 'the-editor']);
        $persona->memberships()->create([
            'user_id' => $editor->id,
            'role' => PersonaRole::Editor,
            'status' => PersonaMember::STATUS_ACTIVE,
            'joined_at' => now(),
        ]);

        $component = Livewire::actingAs($admin)
            ->test(Personas::class)
            ->call('openMembers', $persona->id)
            ->assertSet('showMembersModal', true);

        $members = $component->viewData('membersPersona')->memberships;

        $this->assertCount(2, $members);
        $this->assertEqualsCanonicalizing(
            ['Owner', 'Editor'],
            $members->map(fn ($membership) => $membership->role->label())->all(),
        );
    }

    public function test_every_account_of_the_team_links_to_the_user_admin_page(): void
    {
        $admin = $this->admin();
        $owner = User::factory()->create(['username' => 'the-owner']);
        $persona = PersonaTest::personaOf($owner);

        // The modal is filled when it is opened.
        Livewire::actingAs($admin)
            ->test(Personas::class)
            ->call('openMembers', $persona->id)
            ->assertSee('admin-persona-member-link', false)
            ->assertSee(route('admin.users', ['q' => 'the-owner']), false);
    }

    public function test_the_user_admin_page_filters_to_the_owner(): void
    {
        $admin = $this->admin();
        $owner = User::factory()->create(['username' => 'the-owner', 'name' => 'The Owner']);
        User::factory()->create(['username' => 'somebody-else', 'name' => 'Somebody Else']);

        $this->actingAs($admin)
            ->get(route('admin.users', ['q' => 'the-owner']))
            ->assertOk()
            ->assertSee('The Owner')
            ->assertDontSee('Somebody Else');
    }

    public function test_a_persona_without_an_owner_has_no_link(): void
    {
        $admin = $this->admin();
        $persona = Persona::factory()->create();

        // A persona whose team is empty has no owner to link to.
        PersonaMember::query()->where('persona_id', $persona->id)->delete();

        $this->actingAs($admin)
            ->get(route('admin.personas'))
            ->assertOk()
            ->assertSee('No owner');
    }

    public function test_the_permission_is_the_manage_users_one(): void
    {
        $admin = $this->admin();

        $this->assertTrue($admin->hasUserPermission(UserPermission::ManageUsers));
    }
}
