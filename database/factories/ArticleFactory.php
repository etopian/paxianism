<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Article;
use App\Models\Track;
use App\Models\User;
use App\Support\ArticleMarkdownRenderer;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Article>
 */
class ArticleFactory extends Factory
{
    protected $model = Article::class;

    public function definition(): array
    {
        $title = fake()->sentence(4);
        $body = $this->paragraphsAsString(3);

        return [
            'user_id' => User::factory(),
            'track_id' => null,
            'slug' => Str::slug($title).'-'.fake()->unique()->numberBetween(1000, 999999),
            'title' => $title,
            'body_markdown' => $body,
            'body_html' => app(ArticleMarkdownRenderer::class)
                ->render($body),
            'cover_image_path' => null,
            'is_public' => true,
            'reposts_count' => 0,
            'comments_count' => 0,
        ];
    }

    public function textOnly(): self
    {
        return $this->state(function () {
            $body = $this->paragraphsAsString(4);

            return [
                'body_markdown' => $body,
                'body_html' => app(ArticleMarkdownRenderer::class)
                    ->render($body),
            ];
        });
    }

    /**
     * `fake()->paragraphs($n, true)` returns a
     * single concatenated string when
     * `$asText` is true. PHPStan can't see
     * the conditional return type from the
     * Faker signature, so we wrap it with an
     * explicit return type.
     */
    private function paragraphsAsString(int $count): string
    {
        /** @var string $result */
        $result = fake()->paragraphs($count, true);

        return $result;
    }

    public function imageOnly(): self
    {
        $md = "![First](https://example.com/img1.jpg)\n\n![Second](https://example.com/img2.jpg)\n\n![Third](https://example.com/img3.jpg)";

        return $this->state(fn () => [
            'body_markdown' => $md,
            'body_html' => app(ArticleMarkdownRenderer::class)
                ->render($md),
        ]);
    }

    public function withImages(): self
    {
        return $this->state(fn () => [
            'body_markdown' => fake()->paragraph()."\n\n![Image](https://example.com/img.jpg)\n\n".fake()->paragraph(),
            'body_html' => app(ArticleMarkdownRenderer::class)
                ->render(fake()->paragraph()."\n\n![Image](https://example.com/img.jpg)\n\n".fake()->paragraph()),
        ]);
    }

    public function pinnedToTrack(): self
    {
        return $this->state(fn () => [
            'track_id' => Track::factory(),
        ]);
    }
}
