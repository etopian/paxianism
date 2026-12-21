<?php

declare(strict_types=1);

namespace App\Support\Research;

use App\Enums\Research\ReviewerPersona;

/**
 * The RUBRICS the reviewers score against.
 *
 * A rubric belongs to a DISCIPLINE (a track): the journal's
 * computer-science reviewers score a computer-science article
 * against the criteria that matter there, and the humanities
 * reviewers against theirs.
 *
 * The rubric lives in the configuration (`config/research.php`),
 * so a deployment tailors it without touching the code, and the
 * rubric that was used travels WITH the review report -- a score
 * without the criteria it was measured against means nothing.
 */
final class ResearchRubrics
{
    /**
     * The rubric of a discipline.
     *
     * An unknown discipline falls back to the first configured
     * one, so a manuscript whose discipline was renamed still
     * gets a rubric instead of an error.
     *
     * @return array{version: string, criteria: list<array{key: string, label: string, description: string, weight: int}>}
     */
    public function rubric(string $discipline): array
    {
        $disciplines = config('research.disciplines', []);

        $rubric = $disciplines[$discipline]['rubric'] ?? null;

        if (! is_array($rubric)) {
            $rubric = $this->firstRubric();
        }

        $criteria = [];

        foreach (is_array($rubric['criteria'] ?? null) ? $rubric['criteria'] : [] as $criterion) {
            if (! is_array($criterion)) {
                continue;
            }

            $key = trim((string) ($criterion['key'] ?? ''));

            if ($key === '') {
                continue;
            }

            $criteria[] = [
                'key' => $key,
                'label' => trim((string) ($criterion['label'] ?? $key)),
                'description' => trim((string) ($criterion['description'] ?? '')),
                'weight' => max(1, (int) ($criterion['weight'] ?? 1)),
            ];
        }

        return [
            'version' => (string) ($rubric['version'] ?? 'default-1.0'),
            'criteria' => $criteria,
        ];
    }

    /**
     * The disciplines the journal runs.
     *
     * @return array<string, array{name: string, description: string}>
     */
    public function disciplines(): array
    {
        $disciplines = [];

        foreach (config('research.disciplines', []) as $key => $discipline) {
            if (! is_array($discipline)) {
                continue;
            }

            $disciplines[(string) $key] = [
                'name' => (string) ($discipline['name'] ?? $key),
                'description' => (string) ($discipline['description'] ?? ''),
            ];
        }

        return $disciplines;
    }

    /**
     * The name of a discipline.
     */
    public function disciplineName(string $discipline): string
    {
        return $this->disciplines()[$discipline]['name'] ?? $discipline;
    }

    /**
     * The rubric of the FIRST configured discipline -- the
     * fallback for an unknown one.
     *
     * @return array{version: string, criteria: list<array{key: string, label: string, description: string, weight: int}>}
     */
    private function firstRubric(): array
    {
        foreach (config('research.disciplines', []) as $discipline) {
            if (is_array($discipline) && is_array($discipline['rubric'] ?? null)) {
                return [
                    'version' => (string) ($discipline['rubric']['version'] ?? 'default-1.0'),
                    'criteria' => $discipline['rubric']['criteria'] ?? [],
                ];
            }
        }

        return ['version' => 'default-1.0', 'criteria' => []];
    }

    /**
     * The weighted total of a set of scores.
     *
     * The scores are on a 1-5 scale (the rubric's criteria are
     * scored out of five). The weights are NORMALISED first, so
     * a rubric may weight its criteria however it likes.
     *
     * @param  array<string, int>  $scores
     * @param  list<array{key: string, weight: int}>  $criteria
     */
    public function weightedScore(array $scores, array $criteria): float
    {
        $total = 0.0;
        $weight = 0.0;

        foreach ($criteria as $criterion) {
            $key = $criterion['key'];
            $criterionWeight = max(1, $criterion['weight']);

            $score = $scores[$key] ?? null;

            if (! is_numeric($score)) {
                continue;
            }

            $total += ((float) $score) * $criterionWeight;
            $weight += $criterionWeight;
        }

        if ($weight <= 0.0) {
            return 0.0;
        }

        return round($total / $weight, 2);
    }

    /**
     * The PROMPT a reviewer persona is given for a manuscript.
     *
     * The prompt is built here -- not in the job -- so the exact
     * wording that produced a review is part of the review's
     * rubric payload, and a reader can see what the reviewer was
     * asked.
     *
     * @param  array<string, mixed>  $rubric
     * @return array{system: string, user: string}
     */
    public function prompt(ReviewerPersona $persona, array $rubric, string $title, string $abstract, string $body): array
    {
        $criteria = is_array($rubric['criteria'] ?? null) ? $rubric['criteria'] : [];

        $lines = [];

        foreach ($criteria as $criterion) {
            if (! is_array($criterion)) {
                continue;
            }

            $lines[] = sprintf(
                '- %s (%s): %s -- score it from 1 (poor) to 5 (excellent).',
                (string) ($criterion['label'] ?? $criterion['key'] ?? ''),
                (string) ($criterion['key'] ?? ''),
                (string) ($criterion['description'] ?? ''),
            );
        }

        $criteriaBlock = $lines === []
            ? '- General scholarly quality -- score it from 1 (poor) to 5 (excellent).'
            : implode("\n", $lines);

        $system = implode("\n", [
            'You are an anonymous peer reviewer for an open-access scholarly journal.',
            'Your remit for this review is: '.$persona->remit(),
            'Judge ONLY the criteria you are given. Be specific, be fair, and never invent sources.',
            'Answer with JSON only, no prose outside it, with exactly this shape:',
            '{"scores": {"<criterion key>": <1-5>}, "recommendation": "accept|minor_revision|major_revision|reject", "summary": "<2-4 sentences>", "strengths": ["..."], "weaknesses": ["..."], "questions": ["..."]}',
        ]);

        $user = implode("\n\n", [
            'TITLE: '.$title,
            'ABSTRACT: '.$abstract,
            'CRITERIA:',
            $criteriaBlock,
            'MANUSCRIPT:',
            $body,
        ]);

        return ['system' => $system, 'user' => $user];
    }
}
