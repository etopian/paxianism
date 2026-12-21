<?php

declare(strict_types=1);

namespace App\Support\Research\Ai;

use App\Enums\Research\ReviewerPersona;
use App\Models\ResearchManuscript;
use App\Models\ResearchVersion;
use App\Support\Research\ResearchRubrics;

/**
 * The PEER REVIEWER.
 *
 * It is the bridge between the rubric and the model: it builds
 * the prompt, calls the model, reads the structured answer and
 * turns it into the scores and the report the review row holds.
 *
 * The answer is VALIDATED before it is stored: a review that
 * does not carry a score for every criterion, or that carries a
 * score outside the 1-5 scale, is discarded. A review with a
 * missing criterion would make the weighted total a lie.
 */
final class PeerReviewer
{
    public function __construct(
        private readonly AiClientInterface $client,
        private readonly ResearchRubrics $rubrics,
    ) {}

    /**
     * Whether a reviewer is available right now.
     */
    public function isAvailable(): bool
    {
        return $this->client->isAvailable();
    }

    /**
     * The model the reviews are written by.
     */
    public function model(): string
    {
        return $this->client->model();
    }

    /**
     * Review ONE version of a manuscript as ONE persona.
     *
     * @return array{
     *     persona: string,
     *     model: string,
     *     rubric_version: string,
     *     rubric: array<string, mixed>,
     *     scores: array<string, int>,
     *     overall_score: float,
     *     recommendation: string,
     *     summary: string,
     *     strengths: list<string>,
     *     weaknesses: list<string>,
     *     questions: list<string>
     * }|null null when there is no reviewer available, or when
     *                the model's answer was not usable
     */
    public function review(
        ResearchManuscript $manuscript,
        ResearchVersion $version,
        ReviewerPersona $persona,
    ): ?array {
        if (! $this->client->isAvailable()) {
            return null;
        }

        $rubric = $this->rubrics->rubric($manuscript->discipline);

        $prompt = $this->rubrics->prompt(
            $persona,
            $rubric,
            $version->title,
            $version->abstract,
            $version->body_markdown,
        );

        $answer = $this->client->structured(
            $prompt['system'],
            $prompt['user'],
            $this->schema($rubric),
        );

        if ($answer === null) {
            return null;
        }

        return $this->normalize($answer, $rubric, $persona);
    }

    /**
     * The JSON schema the answer must have.
     *
     * @param  array{version: string, criteria: list<array{key: string, label: string, description: string, weight: int}>}  $rubric
     * @return array<string, mixed>
     */
    private function schema(array $rubric): array
    {
        $properties = [];

        foreach ($rubric['criteria'] as $criterion) {
            $key = $criterion['key'];

            if ($key === '') {
                continue;
            }

            $properties[$key] = [
                'type' => 'integer',
                'minimum' => 1,
                'maximum' => 5,
                'description' => $criterion['description'],
            ];
        }

        return [
            'type' => 'object',
            'properties' => [
                'scores' => [
                    'type' => 'object',
                    'properties' => $properties,
                    'required' => array_keys($properties),
                ],
                'recommendation' => [
                    'type' => 'string',
                    'enum' => ['accept', 'minor_revision', 'major_revision', 'reject'],
                ],
                'summary' => ['type' => 'string'],
                'strengths' => ['type' => 'array', 'items' => ['type' => 'string']],
                'weaknesses' => ['type' => 'array', 'items' => ['type' => 'string']],
                'questions' => ['type' => 'array', 'items' => ['type' => 'string']],
            ],
            'required' => ['scores', 'recommendation', 'summary'],
        ];
    }

    /**
     * The validated answer, in the shape the review row holds.
     *
     * @param  array<string, mixed>  $answer
     * @param  array{version: string, criteria: list<array{key: string, label: string, description: string, weight: int}>}  $rubric
     * @return array{persona: string, model: string, rubric_version: string, rubric: array{version: string, criteria: list<array{key: string, label: string, description: string, weight: int}>}, scores: array<string, int>, overall_score: float, recommendation: string, summary: string, strengths: list<string>, weaknesses: list<string>, questions: list<string>}|null
     */
    private function normalize(array $answer, array $rubric, ReviewerPersona $persona): ?array
    {
        $rawScores = $answer['scores'] ?? null;

        if (! is_array($rawScores)) {
            return null;
        }

        $scores = [];

        // EVERY criterion must carry a score inside the scale.
        // A missing criterion would make the weighted total a
        // lie, so the whole answer is discarded.
        foreach ($rubric['criteria'] as $criterion) {
            $key = $criterion['key'];

            if ($key === '') {
                continue;
            }

            $score = $rawScores[$key] ?? null;

            if (! is_numeric($score)) {
                return null;
            }

            $score = (int) $score;

            if ($score < 1 || $score > 5) {
                return null;
            }

            $scores[$key] = $score;
        }

        if ($scores === []) {
            return null;
        }

        $recommendation = (string) ($answer['recommendation'] ?? 'major_revision');

        if (! in_array($recommendation, ['accept', 'minor_revision', 'major_revision', 'reject'], true)) {
            $recommendation = 'major_revision';
        }

        $summary = trim((string) ($answer['summary'] ?? ''));

        if ($summary === '') {
            return null;
        }

        $criteria = array_map(
            static fn (array $criterion): array => [
                'key' => (string) $criterion['key'],
                'weight' => max(1, (int) $criterion['weight']),
            ],
            $rubric['criteria'],
        );

        return [
            'persona' => $persona->value,
            'model' => $this->client->model(),
            'rubric_version' => $rubric['version'],
            'rubric' => $rubric,
            'scores' => $scores,
            'overall_score' => $this->rubrics->weightedScore($scores, $criteria),
            'recommendation' => $recommendation,
            'summary' => $summary,
            'strengths' => $this->strings($answer['strengths'] ?? []),
            'weaknesses' => $this->strings($answer['weaknesses'] ?? []),
            'questions' => $this->strings($answer['questions'] ?? []),
        ];
    }

    /**
     * The string entries of a list.
     *
     * @return list<string>
     */
    private function strings(mixed $values): array
    {
        if (! is_array($values)) {
            return [];
        }

        $strings = [];

        foreach ($values as $value) {
            if (! is_scalar($value)) {
                continue;
            }

            $string = trim((string) $value);

            if ($string !== '') {
                $strings[] = $string;
            }
        }

        return $strings;
    }
}
