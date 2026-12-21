<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\Research\ReviewerPersona;
use App\Models\ResearchReview;
use App\Models\ResearchVersion;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ResearchReview>
 */
class ResearchReviewFactory extends Factory
{
    /**
     * The model the factory builds.
     */
    protected $model = ResearchReview::class;

    /**
     * The default state of a review.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'research_version_id' => ResearchVersion::factory(),
            'persona' => ReviewerPersona::Methodology->value,
            'model' => 'test-model',
            'rubric_version' => 'general-science-1.0',
            'rubric' => [
                'version' => 'general-science-1.0',
                'criteria' => [
                    ['key' => 'methodology', 'label' => 'Methodological rigour', 'description' => 'Are the methods appropriate?', 'weight' => 3],
                    ['key' => 'evidence', 'label' => 'Evidence and reasoning', 'description' => 'Do the conclusions follow?', 'weight' => 3],
                ],
            ],
            'scores' => [
                'methodology' => 4,
                'evidence' => 3,
            ],
            'overall_score' => 3.5,
            'recommendation' => 'minor_revision',
            'summary' => fake()->sentence(12),
            'strengths' => ['The method is well chosen.'],
            'weaknesses' => ['The control group is missing.'],
            'questions' => ['How were the samples selected?'],
        ];
    }

    /**
     * The review hangs on a VERSION, and the version knows its
     * manuscript -- so the manuscript is read from the version
     * once it exists.
     */
    public function configure(): static
    {
        return $this->afterMaking(function (ResearchReview $review): void {
            $version = ResearchVersion::query()->find($review->research_version_id);

            if ($version instanceof ResearchVersion) {
                $review->research_manuscript_id = $version->research_manuscript_id;
            }
        });
    }
}
