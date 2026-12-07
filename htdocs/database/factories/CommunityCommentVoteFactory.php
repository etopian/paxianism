<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\CommunityComment;
use App\Models\CommunityCommentVote;
use App\Models\Persona;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CommunityCommentVote>
 */
class CommunityCommentVoteFactory extends Factory
{
    protected $model = CommunityCommentVote::class;

    public function definition(): array
    {
        return [
            'comment_id' => CommunityComment::factory(),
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
