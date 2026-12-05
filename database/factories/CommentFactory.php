<?php

namespace Database\Factories;

use App\Models\Comment;
use App\Models\Persona;
use App\Models\Track;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Comment>
 */
class CommentFactory extends Factory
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
            'track_id' => Track::factory(),
            'body' => fake()->sentence(),
        ];
    }
}
