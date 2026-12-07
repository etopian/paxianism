<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\CommunityRole;
use App\Models\Community;
use App\Models\CommunityMember;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CommunityMember>
 */
class CommunityMemberFactory extends Factory
{
    protected $model = CommunityMember::class;

    public function definition(): array
    {
        return [
            'community_id' => Community::factory(),
            'user_id' => User::factory(),
            'role' => CommunityRole::Member->value,
            'joined_at' => now(),
        ];
    }

    public function owner(): self
    {
        return $this->state(fn () => ['role' => CommunityRole::Owner->value]);
    }

    public function admin(): self
    {
        return $this->state(fn () => ['role' => CommunityRole::Admin->value]);
    }

    public function moderator(): self
    {
        return $this->state(fn () => ['role' => CommunityRole::Moderator->value]);
    }
}
