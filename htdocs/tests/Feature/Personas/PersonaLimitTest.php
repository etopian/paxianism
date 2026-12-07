<?php

declare(strict_types=1);

namespace Tests\Feature\Personas;

use App\Actions\Personas\CreatePersona;
use App\Enums\PersonaRole;
use App\Enums\UserRole;
use App\Livewire\Admin\Users as AdminUsers;
use App\Livewire\Personas\Index;
use App\Models\PersonaMember;
use App\Models\User;
use Database\Seeders\LaratrustSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Support\PersonaTest;
use Tests\TestCase;

/**
 * The persona allowance of an account.
 *
 * The column `users.personas_limit` says how many personas an
 * account may OWN. The default is 5; 0 means unlimited (the same
 * convention as the audio storage limit).
 */
class PersonaLimitTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(LaratrustSeeder::class);
    }

    private function artist(): User
    {
        $user = User::factory()->create();
        $user->addRole(UserRole::Artist->value);

        return $user->refresh();
    }

    /**
     * An account with the given role.
     */
    private function makeUserWithRole(UserRole $role): User
    {
        $user = User::factory()->create();
        $user->addRole($role->value);

        return $user->refresh();
    }

    public function test_the_default_allowance_is_five(): void
    {
        $user = User::factory()->create();

        $this->assertSame(5, $user->personaLimit());
    }

    public function test_the_allowance_counts_the_personas_the_account_owns(): void
    {
        $user = $this->artist();

        // The factory gives every account one default persona.
        $this->assertSame(1, $user->ownedPersonasCount());
        $this->assertSame(4, $user->personasRemaining());
    }

    public function test_a_persona_the_account_only_manages_is_not_counted(): void
    {
        $user = $this->artist();
        $other = PersonaTest::personaOf(User::factory()->create());

        $other->memberships()->create([
            'user_id' => $user->id,
            'role' => PersonaRole::Editor,
            'status' => PersonaMember::STATUS_ACTIVE,
            'joined_at' => now(),
        ]);

        $this->assertSame(1, $user->ownedPersonasCount());
    }

    public function test_a_limit_of_zero_means_unlimited(): void
    {
        $user = $this->artist();
        $user->forceFill(['personas_limit' => 0])->save();

        $this->assertSame(0, $user->fresh()->personaLimit());
        $this->assertTrue($user->fresh()->canCreatePersona());
    }

    public function test_the_action_refuses_to_go_over_the_allowance(): void
    {
        $user = $this->artist();
        $user->forceFill(['personas_limit' => 2])->save();
        $user = $user->fresh();

        // The account already owns one persona (the default one).
        (new CreatePersona)->handle($user, ['name' => 'Second']);

        $this->assertSame(2, $user->ownedPersonasCount());
        $this->assertFalse($user->canCreatePersona());

        $this->expectException(ValidationException::class);

        (new CreatePersona)->handle($user, ['name' => 'Third']);
    }

    public function test_the_create_button_is_hidden_when_the_allowance_is_used_up(): void
    {
        $user = $this->artist();
        $user->forceFill(['personas_limit' => 1])->save();
        $user = $user->fresh();

        $this->assertFalse($user->canCreatePersona());

        $this->actingAs($user)
            ->get(route('personas.index'))
            ->assertOk()
            ->assertDontSee('personas-create-button', false)
            ->assertSee('personas-allowance', false);
    }

    public function test_the_index_says_how_many_personas_are_left(): void
    {
        $user = $this->artist();

        $this->actingAs($user)
            ->get(route('personas.index'))
            ->assertOk()
            ->assertSee('personas-allowance', false)
            ->assertSee(trans_choice(
                'You can create :count more persona.|You can create :count more personas.',
                4,
                ['count' => 4],
            ), false)
            ->assertSee(__('(of :limit in total)', ['limit' => 5]), false);
    }

    public function test_the_index_says_when_the_allowance_is_used_up(): void
    {
        $user = $this->artist();
        $user->forceFill(['personas_limit' => 1])->save();

        $this->actingAs($user->fresh())
            ->get(route('personas.index'))
            ->assertOk()
            ->assertSee(__('You have reached the limit of :count personas.', ['count' => 1]), false);
    }

    public function test_the_create_is_refused_from_the_form_as_well(): void
    {
        $user = $this->artist();
        $user->forceFill(['personas_limit' => 1])->save();

        Livewire::actingAs($user->fresh())
            ->test(Index::class)
            ->call('openCreateModal')
            ->assertSet('showCreateModal', false);
    }

    public function test_an_unlimited_account_may_create_as_many_as_it_wants(): void
    {
        $user = $this->artist();
        $user->forceFill(['personas_limit' => 0])->save();
        $user = $user->fresh();

        for ($i = 0; $i < 6; $i++) {
            (new CreatePersona)->handle($user, ['name' => 'Persona '.$i]);
        }

        $this->assertSame(7, $user->ownedPersonasCount());
        $this->assertTrue($user->canCreatePersona());
    }

    public function test_the_admin_can_change_the_limit_in_the_edit_dialog(): void
    {
        $admin = $this->makeUserWithRole(UserRole::Admin);
        $target = $this->makeUserWithRole(UserRole::Listener);

        Livewire::actingAs($admin)
            ->test(AdminUsers::class)
            ->call('editAccount', $target->id)
            ->assertSet('editPersonasLimit', '5')
            ->set('editPersonasLimit', '12')
            ->call('saveAccount')
            ->assertHasNoErrors();

        $this->assertSame(12, $target->refresh()->personas_limit);
    }

    public function test_the_edit_dialog_refuses_a_nonsense_limit(): void
    {
        $admin = $this->makeUserWithRole(UserRole::Admin);
        $target = $this->makeUserWithRole(UserRole::Listener);

        Livewire::actingAs($admin)
            ->test(AdminUsers::class)
            ->call('editAccount', $target->id)
            ->set('editPersonasLimit', '-4')
            ->call('saveAccount')
            ->assertHasErrors(['editPersonasLimit']);

        // The limit is untouched: the column defaults to 5.
        $this->assertSame(5, $target->refresh()->personas_limit);
    }

    public function test_the_edit_dialog_shows_the_field(): void
    {
        $admin = $this->makeUserWithRole(UserRole::Admin);
        $target = $this->makeUserWithRole(UserRole::Listener);

        Livewire::actingAs($admin)
            ->test(AdminUsers::class)
            ->call('editAccount', $target->id)
            ->assertSee('admin-account-personas-limit-input', false);
    }
}
