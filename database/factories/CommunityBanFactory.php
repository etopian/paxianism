<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Community;
use App\Models\CommunityBan;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CommunityBan>
 */
class CommunityBanFactory extends Factory
{
    protected $model = CommunityBan::class;

    public function definition(): array
    {
        return [
            'community_id' => Community::factory(),
            'user_id' => User::factory(),
            'banned_by' => User::factory(),
            'reason' => fake()->sentence(),
            'expires_at' => null,
            'created_at' => now(),
        ];
    }

    public function temporary(int $days = 7): self
    {
        return $this->state(fn () => [
            'expires_at' => now()->addDays($days),
        ]);
    }

    public function expired(): self
    {
        return $this->state(fn () => [
            'expires_at' => now()->subDay(),
        ]);
    }
}
