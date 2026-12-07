<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\PersonaRole;
use App\Enums\PersonaType;
use App\Models\Persona;
use App\Models\PersonaMember;
use App\Models\PersonaOwnershipHistory;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Persona>
 */
class PersonaFactory extends Factory
{
    protected $model = Persona::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->name(),
            'type' => PersonaType::Artist,
            'bio' => null,
            'location' => null,
            'avatar_path' => null,
            'banner_path' => null,
            'is_verified' => false,
            // Eloquent does NOT read the column defaults back after an
            // INSERT, so the counter caches are spelled out here.
            'tracks_count' => 0,
            'followers_count' => 0,
            'following_count' => 0,
            'created_by' => null,
        ];
    }

    /**
     * EVERY persona in the app has an owner (the registration and
     * the migration both wire one in), so a bare factory persona
     * gets a fresh account as its owner too. Without this the
     * persona has no member row and storage-quota lookups that
     * fall back through `persona_members` would miss its tracks.
     */
    public function configure(): static
    {
        return $this->afterCreating(function (Persona $persona): void {
            // The factory was told WHO owns the persona (forUser /
            // managedBy stamp the owner on the row), so that
            // account is attached by their own hook -- a fresh
            // stranger must not claim the persona first.
            if ($persona->created_by !== null) {
                return;
            }

            if (PersonaMember::query()->where('persona_id', $persona->id)->exists()) {
                return;
            }

            self::attachOwner($persona, User::factory()->create());
        });
    }

    /**
     * Give the persona an OWNER, exactly like `CreatePersona` does
     * (membership row + first ownership-trail entry).
     *
     * `Persona::factory()->forUser($user)->create()` is the usual
     * way to give an existing account a second identity.
     */
    public function forUser(User $user, bool $makeDefault = false): static
    {
        return $this->state(['created_by' => $user->id])
            ->afterCreating(function (Persona $persona) use ($user, $makeDefault): void {
                if (PersonaMember::query()->where('persona_id', $persona->id)->exists()) {
                    return;
                }

                self::attachOwner($persona, $user, $makeDefault);
            });
    }

    /**
     * Wire an owner into a persona: membership row + the first
     * ownership-trail entry (+ the default pointer when asked for).
     * Shared by `forUser` and the automatic owner a BARE persona gets.
     */
    private static function attachOwner(Persona $persona, User $user, bool $makeDefault = false): void
    {
        $persona->forceFill(['created_by' => $user->id])->saveQuietly();

        PersonaMember::create([
            'persona_id' => $persona->id,
            'user_id' => $user->id,
            'role' => PersonaRole::Owner,
            'status' => PersonaMember::STATUS_ACTIVE,
            'joined_at' => now(),
        ]);

        PersonaOwnershipHistory::create([
            'persona_id' => $persona->id,
            'previous_owner_id' => null,
            'new_owner_id' => $user->id,
            'transferred_at' => now(),
        ]);

        if ($makeDefault || $user->default_persona_id === null) {
            $user->forceFill(['default_persona_id' => $persona->id])->save();
        }
    }

    /**
     * Give the persona a manager with the given role (an owner by
     * default) without going through the action.
     */
    public function managedBy(User $user, PersonaRole $role = PersonaRole::Owner): static
    {
        // A MANAGER (any role but the owner) joins the persona's
        // team -- the persona still gets the automatic owner from
        // the factory's own hook, so it is never left without one.
        if ($role !== PersonaRole::Owner) {
            return $this->afterCreating(function (Persona $persona) use ($user, $role): void {
                PersonaMember::query()->updateOrCreate(
                    ['persona_id' => $persona->id, 'user_id' => $user->id],
                    [
                        'role' => $role,
                        'status' => PersonaMember::STATUS_ACTIVE,
                        'joined_at' => now(),
                    ],
                );
            });
        }

        // The owner: the account IS the creator of the persona, so
        // the row says so and the factory's own hook does not
        // invent a stranger owner.
        return $this->state(['created_by' => $user->id])
            ->afterCreating(function (Persona $persona) use ($user): void {
                self::attachOwner($persona, $user);
            });
    }

    public function verified(): static
    {
        return $this->state(fn (): array => ['is_verified' => true]);
    }

    public function band(): static
    {
        return $this->state(fn (): array => ['type' => PersonaType::Band]);
    }
}
