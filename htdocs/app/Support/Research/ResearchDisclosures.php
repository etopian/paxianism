<?php

declare(strict_types=1);

namespace App\Support\Research;

/**
 * The AI-AUTHORSHIP DISCLOSURE.
 *
 * A manuscript says plainly which AI tools took part in its
 * writing, and who is accountable for it:
 *
 *   {
 *     "used": true,
 *     "tools": [
 *       {"name": "Claude", "version": "4.5", "purpose": "drafting"},
 *       {"name": "GitHub Copilot", "version": "", "purpose": "coding"}
 *     ],
 *     "statement": "The analysis and every conclusion are the author's own work."
 *   }
 *
 * The disclosure is stored as a JSON column and read through this
 * class, so the shape is defined in exactly one place.
 */
final class ResearchDisclosures
{
    /**
     * The purposes a tool may have taken part in.
     *
     * The list is closed on purpose: the purposes are what the
     * journal's readers need to know, and a free-text purpose
     * would be a bag of one-off words.
     *
     * @return list<string>
     */
    public static function purposes(): array
    {
        return [
            'drafting',
            'coding',
            'editing',
            'analysis',
            'translation',
            'literature',
            'other',
        ];
    }

    /**
     * The label of a purpose.
     */
    public static function purposeLabel(string $purpose): string
    {
        return match ($purpose) {
            'drafting' => __('Drafting'),
            'coding' => __('Coding'),
            'editing' => __('Editing'),
            'analysis' => __('Analysis'),
            'translation' => __('Translation'),
            'literature' => __('Literature review'),
            'other' => __('Other'),
            default => __('Other'),
        };
    }

    /**
     * The normalised disclosure of a manuscript.
     *
     * @param  array<string, mixed>|null  $disclosure
     * @return array{used: bool, tools: list<array{name: string, version: string, purpose: string}>, statement: string}
     */
    public static function normalize(?array $disclosure): array
    {
        $tools = [];

        foreach (is_array($disclosure['tools'] ?? null) ? $disclosure['tools'] : [] as $tool) {
            if (! is_array($tool)) {
                continue;
            }

            $name = trim((string) ($tool['name'] ?? ''));

            if ($name === '') {
                continue;
            }

            $purpose = strtolower(trim((string) ($tool['purpose'] ?? 'other')));

            $tools[] = [
                'name' => $name,
                'version' => trim((string) ($tool['version'] ?? '')),
                'purpose' => in_array($purpose, self::purposes(), true) ? $purpose : 'other',
            ];
        }

        return [
            // The disclosure says a tool was used when it lists
            // one -- the flag alone is not enough, because the
            // flag is a checkbox and the list is the truth.
            'used' => $tools !== [] || (bool) ($disclosure['used'] ?? false),
            'tools' => $tools,
            'statement' => trim((string) ($disclosure['statement'] ?? '')),
        ];
    }

    /**
     * A one-line summary of the disclosure.
     *
     * @param  array<string, mixed>|null  $disclosure
     */
    public static function summary(?array $disclosure): string
    {
        $normalized = self::normalize($disclosure);

        if (! $normalized['used']) {
            return __('No AI tools were used in the preparation of this manuscript.');
        }

        $tools = array_map(
            static fn (array $tool): string => $tool['name'] === ''
                ? $tool['name']
                : $tool['name'].($tool['version'] !== '' ? ' '.$tool['version'] : ''),
            $normalized['tools'],
        );

        if ($tools === []) {
            return __('AI tools were used in the preparation of this manuscript.');
        }

        return __('AI tools used: :tools.', ['tools' => implode(', ', $tools)]);
    }
}
