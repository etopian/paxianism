<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\PersonaRole;
use App\Models\Persona;
use App\Models\PersonaMember;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PersonaMember>
 */
class PersonaMemberFactory extends Factory
{
    protected $model = PersonaMember::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'persona_id' => Persona::factory(),
            'user_id' => User::factory(),
            'role' => PersonaRole::Editor,
            'status' => PersonaMember::STATUS_ACTIVE,
            'joined_at' => now(),
        ];
    }

    public function owner(): static
    {
        return $this->state(fn (): array => ['role' => PersonaRole::Owner]);
    }

    public function role(PersonaRole $role): static
    {
        return $this->state(fn (): array => ['role' => $role]);
    }
}
