<?php

declare(strict_types=1);

namespace Tests\Feature\Personas;

use App\Enums\PersonaRole;
use App\Models\Persona;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The persona factory hands out a persona -- and the persona needs
 * an OWNER (a membership row), otherwise everything that falls back
 * through `persona_members` (the storage quota, the follower
 * notifications, the active persona) misses it.
 */
class PersonaFactoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_for_user_makes_the_account_the_owner(): void
    {
        $user = User::factory()->create();

        $persona = Persona::factory()->forUser($user)->create();

        $this->assertSame(
            $user->id,
            $persona->created_by,
            'The persona must record the account that owns it.',
        );

        $this->assertTrue(
            $user->personas()->whereKey($persona->id)->exists(),
            'The account must manage the persona it was given.',
        );

        $this->assertDatabaseHas('persona_members', [
            'persona_id' => $persona->id,
            'user_id' => $user->id,
        ]);

        $this->assertDatabaseHas('persona_ownership_history', [
            'persona_id' => $persona->id,
            'new_owner_id' => $user->id,
        ]);
    }

    public function test_for_user_does_not_invent_another_account(): void
    {
        $user = User::factory()->create();

        $before = User::query()->count();

        Persona::factory()->forUser($user)->create();

        $this->assertSame(
            $before,
            User::query()->count(),
            'The factory must not create a stranger to own the persona.',
        );
    }

    public function test_a_bare_persona_still_gets_an_owner(): void
    {
        $persona = Persona::factory()->create();

        $this->assertNotNull($persona->created_by);

        $this->assertDatabaseHas('persona_members', [
            'persona_id' => $persona->id,
        ]);
    }

    public function test_managed_by_an_owner_makes_that_account_the_owner(): void
    {
        $user = User::factory()->create();

        $persona = Persona::factory()->managedBy($user, PersonaRole::Owner)->create();

        $this->assertSame($user->id, $persona->created_by);

        $this->assertDatabaseHas('persona_members', [
            'persona_id' => $persona->id,
            'user_id' => $user->id,
            'role' => PersonaRole::Owner->value,
        ]);

        $this->assertDatabaseHas('persona_ownership_history', [
            'persona_id' => $persona->id,
            'new_owner_id' => $user->id,
        ]);
    }

    public function test_a_manager_joins_a_persona_that_keeps_its_owner(): void
    {
        $manager = User::factory()->create();

        $persona = Persona::factory()->managedBy($manager, PersonaRole::Admin)->create();

        $this->assertDatabaseHas('persona_members', [
            'persona_id' => $persona->id,
            'user_id' => $manager->id,
            'role' => PersonaRole::Admin->value,
        ]);

        // The persona still has an owner of its own -- a manager is
        // not an owner.
        $this->assertDatabaseHas('persona_members', [
            'persona_id' => $persona->id,
            'role' => PersonaRole::Owner->value,
        ]);
    }
}
