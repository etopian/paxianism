<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\CommunityPost;
use App\Models\CommunityPostVote;
use App\Models\Persona;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CommunityPostVote>
 */
class CommunityPostVoteFactory extends Factory
{
    protected $model = CommunityPostVote::class;

    public function definition(): array
    {
        return [
            'post_id' => CommunityPost::factory(),
            'persona_id' => Persona::factory(),
            'value' => 1,
        ];
    }

    public function upvote(): self
    {
        return $this->state(fn () => ['value' => 1]);
    }

    public function downvote(): self
    {
        return $this->state(fn () => ['value' => -1]);
    }
}
