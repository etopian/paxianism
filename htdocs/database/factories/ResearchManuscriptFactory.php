<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\Research\ManuscriptStatus;
use App\Models\ResearchManuscript;
use App\Models\User;
use App\Support\Research\ResearchDoi;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ResearchManuscript>
 */
class ResearchManuscriptFactory extends Factory
{
    /**
     * The model the factory builds.
     */
    protected $model = ResearchManuscript::class;

    /**
     * The default state of a manuscript.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $title = fake()->sentence(5);

        return [
            'user_id' => User::factory(),
            'slug' => $this->faker->unique()->slug(6),
            'title' => rtrim($title, '.'),
            'abstract' => fake()->paragraph(3),
            'body_markdown' => fake()->paragraphs(4, true),
            'discipline' => 'general-science',
            'keywords' => ['research', 'open-science'],
            'authors' => [
                [
                    'name' => fake()->name(),
                    'email' => fake()->safeEmail(),
                    'affiliation' => fake()->company(),
                    'orcid' => '',
                    'corresponding' => true,
                ],
            ],
            'references' => [],
            'ai_disclosure' => [
                'used' => false,
                'tools' => [],
                'statement' => '',
            ],
            'state' => ManuscriptStatus::Draft->value,
            'submitted_at' => null,
            'published_at' => null,
        ];
    }

    /**
     * The DOI of a published article is minted from its OWN
     * slug, so the DOI and the URL agree.
     */
    public function configure(): static
    {
        return $this->afterMaking(function (ResearchManuscript $manuscript): void {
            if ($manuscript->published_at === null) {
                return;
            }

            if ($manuscript->doi === null || $manuscript->doi === '') {
                $manuscript->doi = ResearchDoi::forSlug($manuscript->slug);
            }
        });
    }

    /**
     * A submitted manuscript.
     */
    public function submitted(): self
    {
        return $this->state(fn (): array => [
            'state' => ManuscriptStatus::Submitted->value,
            'submitted_at' => now(),
        ]);
    }

    /**
     * A manuscript under review.
     */
    public function underReview(): self
    {
        return $this->state(fn (): array => [
            'state' => ManuscriptStatus::UnderReview->value,
            'submitted_at' => now(),
            'citations_verified_at' => now(),
        ]);
    }

    /**
     * A PUBLISHED manuscript.
     *
     * The DOI and the date are set: a published article is a
     * fact, not a promise.
     */
    public function published(): self
    {
        return $this->state(fn (): array => [
            'state' => ManuscriptStatus::Published->value,
            'submitted_at' => now()->subDays(30),
            'published_at' => now(),
            'citations_verified_at' => now()->subDays(29),
            'reviews_completed_at' => now()->subDays(28),
        ]);
    }

    /**
     * An accepted manuscript -- ready to be published.
     */
    public function accepted(): self
    {
        return $this->state(fn (): array => [
            'state' => ManuscriptStatus::Accepted->value,
            'submitted_at' => now()->subDays(10),
            'citations_verified_at' => now()->subDays(9),
            'reviews_completed_at' => now()->subDays(8),
        ]);
    }
}
