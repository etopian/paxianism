<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Research\ReviewerPersona;
use Database\Factories\ResearchReviewFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One AI PEER REVIEW REPORT.
 *
 * A report is written by one reviewer persona about one version of
 * one manuscript. It carries:
 *
 *   - the SCORES, one per rubric criterion, and the weighted
 *     total;
 *   - the RECOMMENDATION (accept, minor revisions, major
 *     revisions, reject);
 *   - the summary, the strengths, the weaknesses and the
 *     questions -- the actionable feedback;
 *   - the MODEL that wrote it and the RUBRIC it scored against.
 *
 * The model and the rubric are stored WITH the report on purpose:
 * a score without the rubric it was measured against is
 * meaningless, and the whole promise of the engine is that a
 * reader can see how the numbers were produced. Both are
 * published beneath the accepted article.
 *
 * @property int $id
 * @property int $research_manuscript_id
 * @property int $research_version_id
 * @property ReviewerPersona $persona
 * @property string $model
 * @property string $rubric_version
 * @property array<string, mixed>|null $rubric
 * @property array<string, int> $scores
 * @property float $overall_score
 * @property string $recommendation
 * @property string $summary
 * @property array<int, string>|null $strengths
 * @property array<int, string>|null $weaknesses
 * @property array<int, string>|null $questions
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read ResearchManuscript $manuscript
 * @property-read ResearchVersion $version
 */
#[Fillable([
    'research_manuscript_id',
    'research_version_id',
    'persona',
    'model',
    'rubric_version',
    'rubric',
    'scores',
    'overall_score',
    'recommendation',
    'summary',
    'strengths',
    'weaknesses',
    'questions',
])]
class ResearchReview extends Model
{
    /** @use HasFactory<ResearchReviewFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'persona' => ReviewerPersona::class,
            'rubric' => 'array',
            'scores' => 'array',
            'strengths' => 'array',
            'weaknesses' => 'array',
            'questions' => 'array',
            'overall_score' => 'float',
        ];
    }

    /**
     * The manuscript the review is about.
     *
     * @return BelongsTo<ResearchManuscript, $this>
     */
    public function manuscript(): BelongsTo
    {
        return $this->belongsTo(ResearchManuscript::class, 'research_manuscript_id');
    }

    /**
     * The version the review was written against.
     *
     * @return BelongsTo<ResearchVersion, $this>
     */
    public function version(): BelongsTo
    {
        return $this->belongsTo(ResearchVersion::class, 'research_version_id');
    }

    /**
     * The score of one criterion, or null when the criterion is
     * not part of the rubric the review was scored against.
     */
    public function score(string $criterion): ?int
    {
        $value = $this->scores[$criterion] ?? null;

        return is_int($value) ? $value : null;
    }

    /**
     * The criteria of the rubric, in the rubric's order, with
     * the score this review gave them.
     *
     * @return list<array{key: string, label: string, description: string, weight: int, score: int|null, max: int}>
     */
    public function criteria(): array
    {
        $criteria = is_array($this->rubric) ? ($this->rubric['criteria'] ?? []) : [];

        if (! is_array($criteria)) {
            return [];
        }

        $rows = [];

        foreach ($criteria as $criterion) {
            if (! is_array($criterion)) {
                continue;
            }

            $key = (string) ($criterion['key'] ?? '');

            if ($key === '') {
                continue;
            }

            $rows[] = [
                'key' => $key,
                'label' => (string) ($criterion['label'] ?? $key),
                'description' => (string) ($criterion['description'] ?? ''),
                'weight' => (int) ($criterion['weight'] ?? 1),
                'score' => $this->score($key),
                'max' => 5,
            ];
        }

        return $rows;
    }
}
