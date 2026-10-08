<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Listen;
use App\Models\Track;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Listen>
 */
class ListenFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'track_id' => Track::factory(),
            'user_id' => User::factory(),
            'session_token' => null,
            'played_at' => now(),
        ];
    }
}
