<?php

namespace Database\Factories;

use App\Models\Persona;
use App\Models\Playlist;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Playlist>
 */
class PlaylistFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'persona_id' => Persona::factory(),
            'title' => fake()->sentence(3),
            'description' => fake()->boolean(40) ? fake()->paragraph() : null,
            'is_public' => true,
            'is_album' => false,
            'release_date' => null,
            'tracks_count' => 0,
        ];
    }

    /**
     * An album: a release with a cover and a release date.
     */
    public function album(): static
    {
        return $this->state(fn (): array => [
            'is_album' => true,
            'release_date' => fake()->dateTimeBetween('-2 years', 'now')->format('Y-m-d'),
        ]);
    }

    /**
     * Indicate that the playlist is private.
     */
    public function private(): static
    {
        return $this->state(fn (): array => [
            'is_public' => false,
        ]);
    }
}
