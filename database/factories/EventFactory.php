<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Event;
use App\Models\Persona;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Event>
 */
class EventFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $startsAt = fake()->dateTimeBetween('+1 day', '+6 months');

        return [
            'persona_id' => Persona::factory(),
            'title' => fake()->sentence(3),
            'venue' => fake()->company(),
            'city' => fake()->city(),
            'country' => fake()->country(),
            'starts_at' => $startsAt,
            'ends_at' => (clone $startsAt)->modify('+2 hours'),
            'description' => fake()->boolean(50) ? fake()->paragraph() : null,
            'ticket_url' => fake()->boolean(60) ? fake()->url() : null,
            'is_public' => true,
        ];
    }

    /**
     * An event that already happened.
     */
    public function past(): static
    {
        return $this->state(fn (): array => [
            'starts_at' => fake()->dateTimeBetween('-6 months', '-1 day'),
        ]);
    }

    /**
     * A private event -- a reminder for the artist, not an
     * announcement.
     */
    public function private(): static
    {
        return $this->state(fn (): array => [
            'is_public' => false,
        ]);
    }
}
