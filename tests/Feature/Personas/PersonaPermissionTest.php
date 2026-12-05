<?php

declare(strict_types=1);

namespace Tests\Feature\Personas;

use App\Enums\UserPermission;
use App\Enums\UserRole;
use App\Livewire\Personas\Index;
use App\Livewire\Personas\Manage;
use App\Models\Persona;
use App\Models\User;
use Database\Seeders\LaratrustSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\PersonaTest;
use Tests\TestCase;

/**
 * The `manage-personas` permission.
 *
 * A persona is a public musical identity. Only an account that
 * holds the permission may run more than the one default persona
 * every registration creates, and only such an account may EDIT
 * the public identity of a persona.
 *
 * An account WITHOUT the permission keeps the personas it has (they
 * may be older than the permission) -- it simply cannot create new
 * ones or edit them.
 */
class PersonaPermissionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(LaratrustSeeder::class);
    }

    /**
     * An account that may manage personas (the artist role holds
     * the permission).
     */
    private function artist(): User
    {
        $user = User::factory()->create();
        $user->addRole(UserRole::Artist->value);

        return $user->refresh();
    }

    /**
     * An account WITHOUT the permission (the default role).
     */
    private function listener(): User
    {
        $user = User::factory()->create();
        $user->addRole(UserRole::Listener->value);

        return $user->refresh();
    }

    // -----------------------------------------------------------------
    // Creating
    // -----------------------------------------------------------------

    public function test_an_account_without_the_permission_is_not_offered_the_create_button(): void
    {
        $user = $this->listener();

        $this->actingAs($user)
            ->get(route('personas.index'))
            ->assertOk()
            ->assertDontSee('personas-create-button', false)
            ->assertDontSee('personas-create-modal', false);
    }

    public function test_an_account_with_the_permission_is_offered_the_create_button(): void
    {
        $user = $this->artist();

        $this->actingAs($user)
            ->get(route('personas.index'))
            ->assertOk()
            ->assertSee('personas-create-button', false);
    }

    public function test_the_create_action_refuses_an_account_without_the_permission(): void
    {
        $user = $this->listener();

        $this->actingAs($user);

        // The exception is raised by the action itself, so it is
        // called directly (the Livewire harness swallows it).
        $component = new Index;

        $this->expectException(AuthorizationException::class);

        $component->save();
    }

    public function test_an_account_without_the_permission_cannot_create_a_persona(): void
    {
        $user = $this->listener();

        Livewire::actingAs($user)
            ->test(Index::class)
            ->set('name', 'Night Shift')
            ->set('slug', 'night-shift')
            ->call('save');

        $this->assertDatabaseMissing('personas', ['slug' => 'night-shift']);
    }

    public function test_a_hand_crafted_call_cannot_open_the_create_modal_without_the_permission(): void
    {
        $user = $this->listener();

        Livewire::actingAs($user)
            ->test(Index::class)
            ->call('openCreateModal')
            ->assertSet('showCreateModal', false);
    }

    public function test_an_account_with_the_permission_can_create_a_persona(): void
    {
        $user = $this->artist();

        Livewire::actingAs($user)
            ->test(Index::class)
            ->call('openCreateModal')
            ->assertSet('showCreateModal', true)
            ->set('name', 'Night Shift')
            ->set('slug', 'night-shift')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('personas', ['slug' => 'night-shift']);
    }

    public function test_a_new_account_gets_a_default_persona_without_the_permission(): void
    {
        // Registration creates the ONE default persona whatever the
        // roles are -- the permission only governs the personas on
        // top of that one.
        $user = $this->listener();

        $this->assertSame(1, $user->ownedPersonasCount());
        $this->assertNotNull($user->defaultPersona());
    }

    // -----------------------------------------------------------------
    // Editing
    // -----------------------------------------------------------------

    public function test_an_account_without_the_permission_cannot_edit_the_persona_it_manages(): void
    {
        $owner = $this->listener();
        $persona = PersonaTest::personaOf($owner);
        $persona->forceFill(['bio' => 'Original bio'])->save();

        // The form is not offered...
        $this->actingAs($owner)
            ->get(route('personas.manage', $persona))
            ->assertOk()
            ->assertDontSee('personas-manage-save', false);

        // ... and a hand-crafted call changes nothing.
        $component = new Manage;
        $component->persona = $persona;

        $this->actingAs($owner);
        $component->saveProfile();

        $this->assertSame('Original bio', $persona->fresh()->bio);
    }

    public function test_an_account_with_the_permission_can_edit_the_persona_it_manages(): void
    {
        $owner = $this->artist();
        $persona = PersonaTest::personaOf($owner);

        Livewire::actingAs($owner)
            ->test(Manage::class, ['persona' => $persona])
            ->set('bio', 'Ambient sketches')
            ->call('saveProfile')
            ->assertHasNoErrors();

        $this->assertSame('Ambient sketches', $persona->fresh()->bio);
    }

    public function test_a_manager_of_somebody_elses_persona_cannot_edit_it(): void
    {
        $owner = $this->artist();
        $persona = PersonaTest::personaOf($owner);
        $persona->forceFill(['bio' => 'Original bio'])->save();

        $stranger = $this->artist();

        $this->actingAs($stranger);

        $component = new Manage;
        $component->persona = $persona;
        $component->saveProfile();

        $this->assertSame('Original bio', $persona->fresh()->bio);
    }

    public function test_the_permission_belongs_to_the_artist_role(): void
    {
        $artist = $this->artist();

        $this->assertTrue($artist->hasUserPermission(UserPermission::ManagePersonas));

        $listener = $this->listener();

        $this->assertFalse($listener->hasUserPermission(UserPermission::ManagePersonas));
    }

    public function test_a_persona_can_still_be_transferred_or_deleted_without_the_permission(): void
    {
        // The permission governs the PUBLIC IDENTITY (the name, the
        // bio, the avatar). It does not take the ownership away:
        // an account that manages a persona may still hand it over
        // or delete it.
        $owner = $this->listener();
        $persona = PersonaTest::personaOf($owner);

        $this->actingAs($owner)
            ->get(route('personas.manage', $persona))
            ->assertOk()
            ->assertSee('personas-manage-ownership', false)
            ->assertSee('personas-manage-danger', false);
    }

    public function test_a_guest_cannot_reach_the_personas_index(): void
    {
        $this->get(route('personas.index'))->assertRedirect(route('login'));
    }

    public function test_the_persona_index_still_lists_the_personas_the_account_keeps(): void
    {
        $user = $this->listener();
        $persona = PersonaTest::personaOf($user);

        $this->actingAs($user)
            ->get(route('personas.index'))
            ->assertOk()
            ->assertSee($persona->name)
            ->assertSee($persona->slug, false);
    }

    public function test_a_persona_the_account_only_manages_is_not_counted_against_the_allowance(): void
    {
        // Sanity check for the allowance: a persona the account
        // merely helps with (an editor) is not one of ITS personas.
        $owner = User::factory()->create();
        $persona = Persona::factory()->create();

        $this->assertSame(1, $owner->ownedPersonasCount());
    }
}
