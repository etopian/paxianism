<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\PersonaRole;
use App\Models\Persona;
use App\Models\PersonaInvitation;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<PersonaInvitation>
 */
class PersonaInvitationFactory extends Factory
{
    protected $model = PersonaInvitation::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'persona_id' => Persona::factory(),
            'invited_by' => User::factory(),
            'invited_user_id' => null,
            'invited_email' => fake()->unique()->safeEmail(),
            'role' => PersonaRole::Editor,
            'token' => Str::random(48),
            'status' => PersonaInvitation::STATUS_PENDING,
            'expires_at' => now()->addDays(PersonaInvitation::LIFETIME_DAYS),
        ];
    }

    public function expired(): static
    {
        return $this->state(fn (): array => ['expires_at' => now()->subDay()]);
    }

    public function accepted(): static
    {
        return $this->state(fn (): array => ['status' => PersonaInvitation::STATUS_ACCEPTED]);
    }
}
