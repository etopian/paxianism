<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\CommunityPostKind;
use App\Models\Community;
use App\Models\CommunityPost;
use App\Models\Persona;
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
            'persona_id' => Persona::factory(),
            'title' => fake()->sentence(6),
            'body' => fake()->paragraphs(2, true),
            'kind' => CommunityPostKind::Text->value,
            'link_url' => null,
            'image_path' => null,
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
            'image_path' => null,
        ]);
    }

    public function link(?string $url = null): self
    {
        return $this->state(fn () => [
            'kind' => CommunityPostKind::Link->value,
            'body' => null,
            'link_url' => $url ?? fake()->url(),
            'image_path' => null,
        ]);
    }

    /**
     * Mark the post as an image-kind post with a stored
     * image at `community-post-images/{id}.{ext}`. The
     * factory does NOT write the file to disk -- tests
     * that care about the file on disk should `put()`
     * the file themselves (or use `Storage::fake('public')`
     * and skip the on-disk assertion). The path is set
     * so the show page renders the `<img>` and the test
     * can assert against the rendered `src` without
     * needing a real file upload.
     *
     * Pin: the closure captures `$path` via
     * `$factory->withImage('foo/bar.jpg')`. The
     * `$this->state()` callback signature is
     * `function (array $attrs): array` -- it has no
     * access to the outer `$path` variable. We have
     * to capture it with `use ($path)` so the state
     * callback sees the argument the caller passed
     * in, not a freshly-defaulted "fake" path.
     */
    public function withImage(?string $path = null): self
    {
        $factory = $this;

        return $factory->state(function (array $attrs) use ($path): array {
            $id = $attrs['id'] ?? 'fake';
            $ext = 'jpg';
            $resolved = $path ?? "community-post-images/{$id}.{$ext}";

            return [
                'kind' => CommunityPostKind::Image->value,
                'body' => $attrs['body'] ?? fake()->sentence(8),
                'link_url' => null,
                'image_path' => $resolved,
            ];
        });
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
