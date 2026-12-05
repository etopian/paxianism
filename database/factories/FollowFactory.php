<?php

namespace Database\Factories;

use App\Models\Follow;
use App\Models\Persona;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Follow>
 */
class FollowFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * `follower_id` and `followed_id` are both required to be set; the
     * model refuses to create a follow where they are equal.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'follower_persona_id' => Persona::factory(),
            'followed_persona_id' => Persona::factory(),
        ];
    }
}
