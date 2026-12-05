<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\CommunityComment;
use App\Models\CommunityPost;
use App\Models\Persona;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CommunityComment>
 */
class CommunityCommentFactory extends Factory
{
    protected $model = CommunityComment::class;

    public function definition(): array
    {
        return [
            'post_id' => CommunityPost::factory(),
            'persona_id' => Persona::factory(),
            'parent_id' => null,
            'body' => fake()->paragraph(),
            'depth' => 1,
        ];
    }

    public function replyTo(CommunityComment $parent): self
    {
        return $this->state(fn () => [
            'post_id' => $parent->post_id,
            'parent_id' => $parent->id,
            'depth' => $parent->depth + 1,
        ]);
    }

    public function removed(): self
    {
        return $this->state(fn () => [
            'removed_at' => now(),
            'removed_by' => User::factory(),
        ]);
    }
}
