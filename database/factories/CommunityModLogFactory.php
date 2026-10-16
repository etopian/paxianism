<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\CommunityModAction;
use App\Models\Community;
use App\Models\CommunityModLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CommunityModLog>
 */
class CommunityModLogFactory extends Factory
{
    protected $model = CommunityModLog::class;

    public function definition(): array
    {
        return [
            'community_id' => Community::factory(),
            'actor_id' => User::factory(),
            'action' => CommunityModAction::PinPost->value,
            'target_type' => 'post',
            'target_id' => null,
            'reason' => null,
            'created_at' => now(),
        ];
    }

    public function forAction(CommunityModAction $action): self
    {
        return $this->state(fn () => ['action' => $action->value]);
    }
}
