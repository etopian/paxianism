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
            // Eloquent does NOT read the column defaults back after
            // an INSERT, so the factory mirrors them explicitly (a
            // row created by the factory would otherwise report the
            // flag as `null`).
            'is_trending' => false,
            'trending_position' => null,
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
     * An album in the curated "Hear what's trending" row.
     *
     * The position is the place in the list; the callers that need
     * a specific order pass their own.
     */
    public function trending(?int $position = null): static
    {
        return $this->state(fn (): array => [
            'is_album' => true,
            'is_trending' => true,
            'trending_position' => $position,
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
