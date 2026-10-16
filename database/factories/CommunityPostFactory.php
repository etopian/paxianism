<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\CommunityPostKind;
use App\Models\Community;
use App\Models\CommunityPost;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CommunityPost>
 */
class CommunityPostFactory extends Factory
{
    protected $model = CommunityPost::class;

    public function definition(): array
    {
        return [
            'community_id' => Community::factory(),
            'user_id' => User::factory(),
            'title' => fake()->sentence(6),
            'body' => fake()->paragraphs(2, true),
            'kind' => CommunityPostKind::Text->value,
            'link_url' => null,
            'pinned_track_id' => null,
            'pinned_article_id' => null,
            'flair' => null,
            'is_pinned' => false,
            'is_locked' => false,
        ];
    }

    public function text(): self
    {
        return $this->state(fn () => [
            'kind' => CommunityPostKind::Text->value,
            'body' => fake()->paragraphs(2, true),
            'link_url' => null,
        ]);
    }

    public function link(?string $url = null): self
    {
        return $this->state(fn () => [
            'kind' => CommunityPostKind::Link->value,
            'body' => null,
            'link_url' => $url ?? fake()->url(),
        ]);
    }

    public function pinned(): self
    {
        return $this->state(fn () => ['is_pinned' => true]);
    }

    public function locked(): self
    {
        return $this->state(fn () => ['is_locked' => true]);
    }

    public function removed(): self
    {
        return $this->state(fn () => [
            'removed_at' => now(),
            'removed_by' => User::factory(),
        ]);
    }
}
