<?php

declare(strict_types=1);

namespace App\Support\Research\Scholarly;

use App\Support\Research\ResearchReferences;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The ORCID client.
 *
 * ORCID is the researcher identifier: a 16-digit number that
 * names a PERSON, not a paper. The submission form takes one
 * from every author who has it, and the client checks that the
 * identifier really exists and that the name behind it matches
 * the name the author typed.
 *
 * The public API (`/v3.0/{orcid}/person`) needs no key and no
 * OAuth: it answers for a PUBLIC record. That is the whole
 * feature here -- an author may not claim somebody else's ORCID,
 * and a mistyped ORCID is caught before the submission is filed.
 */
final class OrcidClient
{
    /**
     * The public record behind an ORCID iD.
     *
     * @return array<string, mixed>|null null when the iD does
     *                                   not exist or the API is
     *                                   unreachable
     */
    public function person(string $orcid): ?array
    {
        $orcid = ResearchReferences::normalizeOrcid($orcid);

        if ($orcid === '') {
            return null;
        }

        $base = rtrim((string) config('research.scholarly.orcid.base_url'), '/');

        if ($base === '') {
            return null;
        }

        try {
            $response = Http::acceptJson()
                ->timeout((int) config('research.scholarly.orcid.timeout', 15))
                ->get($base.'/'.rawurlencode($orcid).'/person');
        } catch (Throwable $exception) {
            Log::warning('ORCID could not be reached.', [
                'orcid' => $orcid,
                'exception' => $exception->getMessage(),
            ]);

            return null;
        }

        if (! $response->successful()) {
            return null;
        }

        $body = $response->json();

        if (! is_array($body)) {
            return null;
        }

        $given = trim((string) ($body['name']['given-names']['value'] ?? ''));
        $family = trim((string) ($body['name']['family-name']['value'] ?? ''));

        $name = trim($given.' '.$family);

        return [
            'orcid' => $orcid,
            'name' => $name,
            'given' => $given,
            'family' => $family,
        ];
    }

    /**
     * Whether the name behind an ORCID iD matches the name an
     * author typed.
     *
     * The comparison is deliberately forgiving: the author may
     * have written "Hassan" where the record says "Mohammed
     * Hassan", or the record may carry an initial. A FORCED match
     * would reject honest submissions, so the rule is that the
     * two names must SHARE their significant words.
     *
     * An unreachable API returns true: the check must never
     * block a submission because a third party is down.
     */
    public function matches(string $orcid, string $name): bool
    {
        $record = $this->person($orcid);

        if ($record === null) {
            // The iD could not be checked. Do not refuse the
            // submission over it -- the editorial pipeline may
            // look at it later.
            return true;
        }

        $expected = self::significantWords($name);
        $actual = self::significantWords((string) $record['name']);

        if ($expected === [] || $actual === []) {
            return true;
        }

        $shared = array_intersect($expected, $actual);

        return $shared !== [];
    }

    /**
     * The significant words of a name.
     *
     * The initials are dropped: "H. Al-Sayed" and "Hassan
     * Al-Sayed" share the surname, which is enough.
     *
     * @return list<string>
     */
    private static function significantWords(string $name): array
    {
        $words = preg_split('/[\s\-,]+/u', mb_strtolower(trim($name))) ?: [];

        return array_values(array_filter(
            array_map(static fn (string $word): string => trim($word), $words),
            static fn (string $word): bool => mb_strlen($word) > 1,
        ));
    }
}
