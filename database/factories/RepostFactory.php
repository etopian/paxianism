<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Persona;
use App\Models\Repost;
use App\Models\Track;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Repost>
 */
class RepostFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        // The reposter must not be the publishing persona (the model
        // layer self-repost guard fires otherwise). Set created_at
        // explicitly because the model has timestamps = false and
        // Eloquent doesn't read the DB default back.
        return [
            'persona_id' => Persona::factory(),
            'track_id' => Track::factory(),
            'created_at' => now(),
        ];
    }
}
