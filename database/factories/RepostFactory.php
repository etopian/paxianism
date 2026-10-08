<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Repost;
use App\Models\Track;
use App\Models\User;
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
        $user = User::factory();
        $track = Track::factory();

        // Ensure the user is not the track owner (model layer
        // self-repost guard fires otherwise). Set created_at
        // explicitly because the model has timestamps = false and
        // Eloquent doesn't read the DB default back.
        return [
            'user_id' => $user,
            'track_id' => $track,
            'created_at' => now(),
        ];
    }
}
