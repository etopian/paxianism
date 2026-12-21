<?php

declare(strict_types=1);

namespace App\Support\Research;

use App\Enums\Research\CitationStatus;

/**
 * The SHAPE of the JSON columns of a manuscript.
 *
 * A manuscript stores three structured lists -- the keywords, the
 * authors and the references -- as JSON columns. The browser
 * fills them, so they can hold anything: numbers, nested arrays,
 * nulls, a hundred authors.
 *
 * This class is the ONE place that knows what those columns look
 * like. The views, the jobs and the policies read the shapes
 * through it, so a column that holds something unexpected never
 * reaches a view as an array access on a string.
 *
 * @phpstan-type AuthorShape array{name: string, email: string, affiliation: string, orcid: string, corresponding: bool}
 */
final class ResearchReferences
{
    /**
     * The normalised author list of a manuscript.
     *
     * @param  array<int, mixed>|null  $authors
     * @return list<array{name: string, email: string, affiliation: string, orcid: string, corresponding: bool}>
     */
    public static function normalizeAuthors(?array $authors): array
    {
        $rows = [];

        foreach (is_array($authors) ? $authors : [] as $author) {
            if (! is_array($author)) {
                continue;
            }

            $name = trim((string) ($author['name'] ?? ''));

            if ($name === '') {
                continue;
            }

            $rows[] = [
                'name' => $name,
                'email' => trim((string) ($author['email'] ?? '')),
                'affiliation' => trim((string) ($author['affiliation'] ?? '')),
                'orcid' => self::normalizeOrcid($author['orcid'] ?? null),
                'corresponding' => (bool) ($author['corresponding'] ?? false),
            ];
        }

        return $rows;
    }

    /**
     * The names of the authors, in order.
     *
     * @param  array<int, mixed>|null  $authors
     * @return list<string>
     */
    public static function authorNames(?array $authors): array
    {
        return array_map(
            static fn (array $author): string => $author['name'],
            self::normalizeAuthors($authors),
        );
    }

    /**
     * The name of the corresponding author.
     *
     * The FIRST author flagged as corresponding wins; if nobody
     * is flagged, the first author is the corresponding one (the
     * submission always has one).
     *
     * @param  array<int, mixed>|null  $authors
     */
    public static function correspondingAuthor(?array $authors): ?string
    {
        $rows = self::normalizeAuthors($authors);

        foreach ($rows as $author) {
            if ($author['corresponding']) {
                return $author['name'];
            }
        }

        return $rows[0]['name'] ?? null;
    }

    /**
     * The normalised ORCID iD of an author.
     *
     * The ORCID iD is a 16-digit number with a check character:
     * "0000-0002-1825-0097". The URL form ("https://orcid.org/
     * 0000-0002-1825-0097") is accepted too and reduced to the
     * bare form.
     */
    public static function normalizeOrcid(mixed $orcid): string
    {
        $value = trim((string) ($orcid ?? ''));

        if ($value === '') {
            return '';
        }

        // A URL of the form https://orcid.org/0000-0002-1825-0097
        if (preg_match('#orcid\.org/(\d{4}-\d{4}-\d{4}-\d{3,4})#i', $value, $matches) === 1) {
            $value = $matches[1];
        }

        // The bare digits -- the form ORCID hands out.
        if (preg_match('/^(\d{4})-?(\d{4})-?(\d{4})-?(\d{3,4})$/', $value, $matches) === 1) {
            return $matches[1].'-'.$matches[2].'-'.$matches[3].'-'.str_pad($matches[4], 4, '0', STR_PAD_LEFT);
        }

        return '';
    }

    /**
     * The normalised reference list of a manuscript.
     *
     * @param  array<int, mixed>|null  $references
     * @return list<array<string, mixed>>
     */
    public static function normalizeReferences(?array $references): array
    {
        $rows = [];

        foreach (is_array($references) ? $references : [] as $reference) {
            if (! is_array($reference)) {
                continue;
            }

            $raw = trim((string) ($reference['raw'] ?? ''));

            // A reference without any text at all is not a
            // reference -- it is an empty row the browser sent.
            if ($raw === '' && trim((string) ($reference['title'] ?? '')) === '') {
                continue;
            }

            $rows[] = [
                'raw' => $raw,
                'doi' => self::normalizeDoi($reference['doi'] ?? null),
                'title' => trim((string) ($reference['title'] ?? '')),
                'authors' => self::referenceAuthors($reference['authors'] ?? null),
                'year' => self::referenceYear($reference['year'] ?? null),
                'status' => self::status($reference['status'] ?? null),
                'match_score' => isset($reference['match_score']) && is_numeric($reference['match_score'])
                    ? (float) $reference['match_score']
                    : null,
                'source' => trim((string) ($reference['source'] ?? '')),
                'resolved_title' => trim((string) ($reference['resolved_title'] ?? '')),
                'resolved_authors' => self::referenceAuthors($reference['resolved_authors'] ?? null),
                'resolved_year' => self::referenceYear($reference['resolved_year'] ?? null),
                'resolved_container' => trim((string) ($reference['resolved_container'] ?? '')),
                'note' => trim((string) ($reference['note'] ?? '')),
            ];
        }

        return $rows;
    }

    /**
     * The reference rows of a manuscript, ready for the views.
     *
     * @param  array<int, mixed>|null  $references
     * @return list<array<string, mixed>>
     */
    public static function rows(?array $references): array
    {
        return self::normalizeReferences($references);
    }

    /**
     * The normalised DOI of a reference.
     *
     * The DOIs are written in every shape there is: with the
     * resolver prefix ("https://doi.org/10.1038/nature12373"),
     * with the "doi:" prefix ("doi:10.1038/nature12373") and
     * bare ("10.1038/nature12373"). The engine stores the bare
     * form, which is what every API wants.
     */
    public static function normalizeDoi(mixed $doi): string
    {
        $value = trim((string) ($doi ?? ''));

        if ($value === '') {
            return '';
        }

        $value = preg_replace('#^https?://(dx\.)?doi\.org/#i', '', $value) ?? $value;
        $value = preg_replace('#^doi:\s*#i', '', $value) ?? $value;
        $value = trim($value);

        // A DOI is "10." followed by a registrant code and a
        // suffix. Anything else is not one.
        if (preg_match('#^10\.\d{4,9}/\S+$#', $value) !== 1) {
            return '';
        }

        return $value;
    }

    /**
     * The status of a reference.
     */
    public static function status(mixed $status): CitationStatus
    {
        if ($status instanceof CitationStatus) {
            return $status;
        }

        return CitationStatus::tryFrom((string) $status) ?? CitationStatus::Pending;
    }

    /**
     * The authors of a reference.
     *
     * A reference's authors are a plain list of names -- the
     * Crossref and OpenAlex records carry the full names.
     *
     * @return list<string>
     */
    private static function referenceAuthors(mixed $authors): array
    {
        if (! is_array($authors)) {
            return [];
        }

        $names = [];

        foreach ($authors as $author) {
            if (is_array($author)) {
                $name = trim((string) ($author['name'] ?? ''));
            } else {
                $name = trim((string) $author);
            }

            if ($name !== '') {
                $names[] = $name;
            }
        }

        return $names;
    }

    /**
     * The year of a reference.
     */
    private static function referenceYear(mixed $year): ?int
    {
        if (! is_numeric($year)) {
            return null;
        }

        $value = (int) $year;

        // A year outside this range is not a year (it is a typo
        // or a page number).
        if ($value < 1000 || $value > 3000) {
            return null;
        }

        return $value;
    }
}
