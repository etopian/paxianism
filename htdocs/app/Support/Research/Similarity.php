<?php

declare(strict_types=1);

namespace App\Support\Research;

/**
 * The SIMILARITY comparison.
 *
 * Two things are compared with it:
 *
 *   - a submitted manuscript against the PUBLISHED articles, to
 *     catch a duplicate or a self-plagiarism before the pipeline
 *     starts;
 *   - a submitted reference against the record OpenAlex or
 *     Crossref returned, to tell a correct citation from a
 *     hallucinated one.
 *
 * The comparison is PORTABLE: it runs in PHP over the stored
 * text, so it works on the SQLite the application ships with and
 * needs no vector extension. A deployment that runs PostgreSQL
 * can swap the implementation for a vector search without
 * changing anything else.
 *
 * The measure is the JACCARD INDEX over the word trigrams of the
 * two texts: the share of the trigrams they have in common.
 * Trigrams (rather than single words) keep the order of the text
 * in the comparison, so a rearranged sentence is not a match.
 */
final class Similarity
{
    /**
     * The share of the trigrams two texts have in common.
     *
     * Two empty texts are NOT similar (there is nothing to
     * compare); two texts where only one is empty are not
     * similar either.
     */
    public static function between(string $a, string $b): float
    {
        $left = self::trigrams($a);
        $right = self::trigrams($b);

        if ($left === [] || $right === []) {
            return 0.0;
        }

        $shared = count(array_intersect($left, $right));
        $union = count($left + $right);

        return round($shared / $union, 4);
    }

    /**
     * The similarity of two titles.
     *
     * Titles are compared without their punctuation and their
     * case: "The Effect of X" and "the effect of x" are the same
     * title.
     */
    public static function titles(string $a, string $b): float
    {
        return self::between(self::normalize($a), self::normalize($b));
    }

    /**
     * The similarity of two author lists.
     *
     * The author lists are compared by their SURNAMES: two
     * author lists match when they carry the same surnames, no
     * matter in which order or with which initials.
     *
     * @param  array<int, mixed>  $a
     * @param  array<int, mixed>  $b
     */
    public static function authors(array $a, array $b): float
    {
        $left = self::surnames($a);
        $right = self::surnames($b);

        if ($left === [] || $right === []) {
            return 0.0;
        }

        $shared = count(array_intersect($left, $right));

        return round($shared / max(count($left), count($right)), 4);
    }

    /**
     * The similarity of two references.
     *
     * The TITLE carries the comparison (it is the part every
     * record carries in the same shape), and the authors are a
     * tie-breaker: a title that matches AND authors that match
     * is a certain match, a title that matches alone is a
     * probable one.
     *
     * @param  array<string, mixed>  $reference
     * @param  array<string, mixed>  $record
     */
    public static function reference(array $reference, array $record): float
    {
        $titleScore = self::titles(
            (string) ($reference['title'] ?? ''),
            (string) ($record['title'] ?? ''),
        );

        // A reference without a title is compared by its raw
        // text -- the author may have pasted the whole citation
        // into one field.
        if ($titleScore === 0.0 && ($reference['title'] ?? '') === '') {
            $titleScore = self::between(
                (string) ($reference['raw'] ?? ''),
                (string) ($record['title'] ?? ''),
            );
        }

        $authorScore = self::authors(
            is_array($reference['authors'] ?? null) ? $reference['authors'] : [],
            is_array($record['authors'] ?? null) ? $record['authors'] : [],
        );

        // The title dominates; the authors can lift it, never
        // sink it.
        return round(min(1.0, $titleScore + ($authorScore * 0.15)), 4);
    }

    /**
     * The trigrams of a text.
     *
     * @return list<string>
     */
    private static function trigrams(string $text): array
    {
        $words = preg_split('/\s+/u', self::normalize($text)) ?: [];

        $words = array_values(array_filter(
            $words,
            static fn (string $word): bool => $word !== '',
        ));

        if ($words === []) {
            return [];
        }

        // A single word is a single "trigram": the word itself.
        if (count($words) === 1) {
            return [$words[0]];
        }

        $trigrams = [];

        for ($i = 0, $count = count($words); $i < $count - 2; $i++) {
            $trigrams[] = $words[$i].' '.$words[$i + 1].' '.$words[$i + 2];
        }

        return array_values(array_unique($trigrams));
    }

    /**
     * The surnames of an author list.
     *
     * @param  array<int, mixed>  $authors
     * @return list<string>
     */
    private static function surnames(array $authors): array
    {
        $surnames = [];

        foreach ($authors as $author) {
            $name = is_array($author) ? (string) ($author['name'] ?? '') : (string) $author;

            $name = trim($name);

            if ($name === '') {
                continue;
            }

            // The surname is the LAST word of the name.
            $parts = preg_split('/\s+/u', $name) ?: [];

            $surname = mb_strtolower((string) end($parts));

            if ($surname !== '') {
                $surnames[] = $surname;
            }
        }

        return array_values(array_unique($surnames));
    }

    /**
     * The normalised form of a text: lowercase, without the
     * punctuation, with the spaces collapsed.
     */
    private static function normalize(string $text): string
    {
        $text = mb_strtolower(trim($text));

        $text = preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $text) ?? $text;

        return trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
    }
}
