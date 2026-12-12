<?php

declare(strict_types=1);

namespace Tests\Feature\Personas;

use App\Enums\PersonaRole;
use App\Enums\UserRole;
use App\Livewire\Personas\Manage;
use App\Models\Persona;
use App\Models\PersonaMember;
use App\Models\User;
use Database\Seeders\LaratrustSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\PersonaTest;
use Tests\TestCase;

class PersonaManagePageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(LaratrustSeeder::class);
    }

    /**
     * An account that may edit a persona: the `manage-personas`
     * permission (the artist role holds it).
     */
    private function artist(): User
    {
        $user = User::factory()->create();
        $user->addRole(UserRole::Artist->value);

        return $user->refresh();
    }

    public function test_an_owner_can_open_the_manage_page_of_their_persona(): void
    {
        $owner = User::factory()->create();
        $persona = PersonaTest::personaOf($owner);

        $this->actingAs($owner)
            ->get(route('personas.manage', $persona))
            ->assertOk()
            ->assertSee('personas-manage-profile', false)
            ->assertSee('personas-manage-team', false)
            ->assertSee('personas-manage-ownership', false);
    }

    public function test_the_manage_page_fills_the_profile_form_with_the_persona_values(): void
    {
        $owner = User::factory()->create();
        $persona = PersonaTest::personaOf($owner);
        $persona->forceFill(['bio' => 'Night recordings', 'location' => 'Berlin'])->save();

        Livewire::actingAs($owner)
            ->test(Manage::class, ['persona' => $persona])
            ->assertSet('name', $persona->name)
            ->assertSet('slug', $persona->slug)
            ->assertSet('bio', 'Night recordings')
            ->assertSet('location', 'Berlin');
    }

    public function test_a_non_manager_gets_a_404_on_the_manage_page(): void
    {
        $owner = User::factory()->create();
        $persona = PersonaTest::personaOf($owner);
        $stranger = User::factory()->create();

        $this->actingAs($stranger)
            ->get(route('personas.manage', $persona))
            ->assertNotFound();

        Livewire::actingAs($stranger)
            ->test(Manage::class, ['persona' => $persona])
            ->assertNotFound();
    }

    public function test_a_guest_is_redirected_to_the_login_screen(): void
    {
        $persona = Persona::factory()->create();

        $this->get(route('personas.manage', $persona))
            ->assertRedirect(route('login'));
    }

    public function test_the_owner_can_save_the_public_profile_of_the_persona(): void
    {
        $owner = $this->artist();
        $persona = PersonaTest::personaOf($owner);

        Livewire::actingAs($owner)
            ->test(Manage::class, ['persona' => $persona])
            ->set('bio', '  Ambient sketches  ')
            ->set('location', 'Lisbon')
            ->call('saveProfile')
            ->assertHasNoErrors();

        $this->assertSame('Ambient sketches', $persona->fresh()->bio);
        $this->assertSame('Lisbon', $persona->fresh()->location);
    }

    public function test_a_stranger_cannot_save_the_profile_even_by_calling_the_action(): void
    {
        $owner = User::factory()->create();
        $persona = PersonaTest::personaOf($owner);
        $persona->forceFill(['bio' => 'Original bio'])->save();
        $stranger = User::factory()->create();

        // Not a member: the component is never mounted for them,
        // and the action layer silently refuses the write anyway.
        $this->actingAs($stranger);

        $component = new Manage;
        $component->persona = $persona;

        $component->saveProfile();

        $this->assertSame('Original bio', $persona->fresh()->bio);
    }

    public function test_the_owner_sees_the_member_list(): void
    {
        $owner = User::factory()->create();
        $persona = PersonaTest::personaOf($owner);
        $member = User::factory()->create();
        $persona->memberships()->create([
            'user_id' => $member->id,
            'role' => PersonaRole::Editor,
            'status' => PersonaMember::STATUS_ACTIVE,
        ]);

        $this->actingAs($owner)
            ->get(route('personas.manage', $persona))
            ->assertOk()
            ->assertSee('personas-member-row', false)
            // The needle has to be escaped the same way the view
            // escapes it: a factory name with an apostrophe ("Ms.
            // Abigale O'Connell") is rendered as O&#039;Connell.
            ->assertSee($member->name);
    }
}
