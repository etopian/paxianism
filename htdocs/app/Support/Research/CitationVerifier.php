<?php

declare(strict_types=1);

namespace App\Support\Research;

use App\Enums\Research\CitationStatus;
use App\Models\ResearchManuscript;
use App\Support\Research\Scholarly\CrossrefClient;
use App\Support\Research\Scholarly\OpenAlexClient;

/**
 * The CITATION VERIFIER.
 *
 * It answers one question about one reference: does this
 * reference point at a real work -- and at the work the author
 * meant?
 *
 * The order of the questions:
 *
 *   1. Does the reference carry a DOI? Then ask Crossref (the
 *      DOI registry -- the authority) and OpenAlex about it.
 *   2. Does the reference carry a title? Then ask both for the
 *      works whose title matches.
 *   3. Did anything come back? Then compare it with the
 *      reference: the title decides, the authors break the tie.
 *
 * The outcome is one of the `CitationStatus` cases:
 *
 *   verified  -- the record was found and it matches.
 *   mismatch  -- the record was found and it is a DIFFERENT work
 *                (the hallucinated citation).
 *   not_found -- nothing was found at all.
 *
 * A reference the APIs cannot resolve is NOT silently dropped: it
 * is reported as `not_found` with the reason in its note, so the
 * author sees it and the editors see it too.
 */
final class CitationVerifier
{
    public function __construct(
        private readonly OpenAlexClient $openAlex,
        private readonly CrossrefClient $crossref,
    ) {}

    /**
     * Verify ONE reference.
     *
     * @param  array<string, mixed>  $reference
     * @return array<string, mixed> the reference with its
     *                              verification filled in
     */
    public function verify(array $reference): array
    {
        $reference = ResearchReferences::normalizeReferences([$reference])[0] ?? [];

        if ($reference === []) {
            return [];
        }

        $doi = $reference['doi'];
        $title = $reference['title'];

        // The raw text may carry the DOI even when the DOI field
        // is empty -- an author pastes "doi:10.1038/..." into
        // the reference line.
        if ($doi === '') {
            $doi = $this->extractDoi($reference['raw']);
        }

        $record = null;

        if ($doi !== '') {
            $record = $this->crossref->workByDoi($doi) ?? $this->openAlex->workByDoi($doi);
        }

        if ($record === null && $title !== '') {
            $record = $this->bestMatch($reference, $title);
        }

        if ($record === null) {
            return $this->unresolved($reference, $doi);
        }

        return $this->resolved($reference, $record, $doi);
    }

    /**
     * Verify a WHOLE reference list.
     *
     * @param  array<int, mixed>|null  $references
     * @return list<array<string, mixed>>
     */
    public function verifyAll(?array $references): array
    {
        $rows = ResearchReferences::normalizeReferences($references);

        $verified = [];

        foreach ($rows as $row) {
            $verified[] = $this->verify($row);
        }

        return $verified;
    }

    /**
     * Verify the references of a manuscript and WRITE them back.
     *
     * This is the one the pipeline uses: the verified rows are
     * stored on the manuscript, so the author and the editors see
     * them (and the published article publishes them).
     */
    public function applyTo(ResearchManuscript $manuscript): void
    {
        $manuscript->references = $this->verifyAll($manuscript->references);

        $manuscript->save();
    }

    /**
     * The record that fits the reference best.
     *
     * @param  array<string, mixed>  $reference
     * @return array<string, mixed>|null
     */
    private function bestMatch(array $reference, string $title): ?array
    {
        $candidates = array_merge(
            $this->crossref->worksByTitle($title),
            $this->openAlex->worksByTitle($title),
        );

        if ($candidates === []) {
            return null;
        }

        $best = null;
        $bestScore = 0.0;

        foreach ($candidates as $candidate) {
            $score = Similarity::reference($reference, $candidate);

            if ($score > $bestScore) {
                $best = $candidate;
                $bestScore = $score;
            }
        }

        return $best;
    }

    /**
     * The reference resolved to a record.
     *
     * @param  array<string, mixed>  $reference
     * @param  array<string, mixed>  $record
     * @return array<string, mixed>
     */
    private function resolved(array $reference, array $record, string $doi): array
    {
        $score = Similarity::reference($reference, $record);
        $threshold = (float) config('research.scholarly.match_threshold', 0.82);

        $matches = $score >= $threshold;

        return [
            ...$reference,
            'doi' => $doi !== '' ? $doi : $reference['doi'],
            'status' => $matches ? CitationStatus::Verified : CitationStatus::Mismatch,
            'match_score' => $score,
            'source' => (string) ($record['source'] ?? ''),
            'resolved_title' => (string) ($record['title'] ?? ''),
            'resolved_authors' => is_array($record['authors'] ?? null) ? $record['authors'] : [],
            'resolved_year' => $record['year'] ?? null,
            'resolved_container' => (string) ($record['container'] ?? ''),
            'note' => $matches
                ? __('Verified against :source.', ['source' => (string) ($record['source'] ?? '')])
                : __('The record found under this reference is a different work.'),
        ];
    }

    /**
     * The reference did not resolve.
     *
     * @param  array<string, mixed>  $reference
     * @return array<string, mixed>
     */
    private function unresolved(array $reference, string $doi): array
    {
        return [
            ...$reference,
            'doi' => $doi !== '' ? $doi : $reference['doi'],
            'status' => CitationStatus::NotFound,
            'match_score' => 0.0,
            'source' => '',
            'note' => $doi !== ''
                ? __('No work could be found for this DOI.')
                : __('No work could be found for this reference. Add a DOI or a title so it can be checked.'),
        ];
    }

    /**
     * The DOI inside a raw reference line.
     *
     * The reference of a manuscript is often pasted as one line
     * ("Smith, J. (2020). A title. Journal. doi:10.1234/abc"),
     * so the DOI has to be found inside the text.
     */
    private function extractDoi(string $raw): string
    {
        if (preg_match('#\b(10\.\d{4,9}/[^\s"\'<>,;]+)#', $raw, $matches) !== 1) {
            return '';
        }

        // A trailing period is punctuation, not part of the DOI.
        return ResearchReferences::normalizeDoi(rtrim($matches[1], '.'));
    }
}
