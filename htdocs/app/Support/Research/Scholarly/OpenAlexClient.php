<?php

declare(strict_types=1);

namespace App\Support\Research\Scholarly;

use App\Support\Research\ResearchReferences;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The OpenAlex client.
 *
 * OpenAlex is the open work graph: it knows every published work
 * that carries a DOI and answers two questions the citation
 * verifier asks --
 *
 *   "what is this DOI?"   -> the work behind it.
 *   "what work is this?"  -> the works whose title matches.
 *
 * It is a FREE API and needs no key. The only thing it asks for
 * is a `mailto` (the "polite pool"): a caller who identifies
 * itself is answered faster and more reliably. The address comes
 * from the configuration.
 *
 * A failure is NOT an error the caller has to handle: the
 * verifier treats an unreachable API as "nothing found" and moves
 * on to the next reference. A scholarly API being down must never
 * stop a manuscript's pipeline -- it must only make the
 * verification thinner, and the thinning is visible in the
 * report.
 */
final class OpenAlexClient
{
    /**
     * The work behind a DOI.
     *
     * @return array<string, mixed>|null null when the DOI is
     *                                   unknown or the API is
     *                                   unreachable
     */
    public function workByDoi(string $doi): ?array
    {
        $doi = ResearchReferences::normalizeDoi($doi);

        if ($doi === '') {
            return null;
        }

        $response = $this->get('/works/doi:'.self::encodeDoi($doi));

        if ($response === null) {
            return null;
        }

        $id = $response['id'] ?? null;

        if (! is_string($id) || $id === '') {
            return null;
        }

        return $this->normalize($response);
    }

    /**
     * The works whose title matches a query.
     *
     * @return list<array<string, mixed>>
     */
    public function worksByTitle(string $title, int $limit = 5): array
    {
        $title = trim($title);

        if ($title === '') {
            return [];
        }

        $response = $this->get('/works', [
            'filter' => 'title.search:'.self::escapeFilter($title),
            'per-page' => (string) max(1, min(25, $limit)),
        ]);

        if ($response === null || ! is_array($response['results'] ?? null)) {
            return [];
        }
        $works = [];

        foreach ($response['results'] as $result) {
            if (! is_array($result)) {
                continue;
            }

            $works[] = $this->normalize($result);
        }

        return $works;
    }

    /**
     * A GET against the API, or null when it cannot be reached.
     *
     * @param  array<string, string>  $query
     * @return array<string, mixed>|null
     */
    private function get(string $path, array $query = []): ?array
    {
        $base = rtrim((string) config('research.scholarly.openalex.base_url'), '/');

        if ($base === '') {
            return null;
        }

        $parameters = $query;

        $mailto = trim((string) config('research.scholarly.openalex.mailto'));

        if ($mailto !== '') {
            $parameters['mailto'] = $mailto;
        }

        try {
            $response = Http::acceptJson()
                ->timeout((int) config('research.scholarly.openalex.timeout', 15))
                ->get($base.$path, $parameters);
        } catch (Throwable $exception) {
            Log::warning('OpenAlex could not be reached.', [
                'path' => $path,
                'exception' => $exception->getMessage(),
            ]);

            return null;
        }

        if (! $response->successful()) {
            // A 404 is a legitimate answer ("no such work"), not a
            // failure -- the verifier treats it as "not found".
            Log::info('OpenAlex answered with a non-success status.', [
                'path' => $path,
                'status' => $response->status(),
            ]);

            return null;
        }

        $body = $response->json();

        return is_array($body) ? $body : null;
    }

    /**
     * An OpenAlex work in the shape the verifier reads.
     *
     * @param  array<string, mixed>  $work
     * @return array<string, mixed>
     */
    private function normalize(array $work): array
    {
        $authors = [];

        foreach (is_array($work['authorships'] ?? null) ? $work['authorships'] : [] as $authorship) {
            if (! is_array($authorship)) {
                continue;
            }

            $name = $authorship['author']['display_name'] ?? null;

            if (is_string($name) && $name !== '') {
                $authors[] = $name;
            }
        }

        $container = $work['primary_location']['source']['display_name'] ?? null;

        return [
            'source' => 'openalex',
            'id' => (string) ($work['id'] ?? ''),
            'doi' => ResearchReferences::normalizeDoi($work['doi'] ?? null),
            'title' => trim((string) ($work['title'] ?? $work['display_name'] ?? '')),
            'authors' => $authors,
            'year' => isset($work['publication_year']) && is_numeric($work['publication_year'])
                ? (int) $work['publication_year']
                : null,
            'container' => is_string($container) ? $container : '',
            'type' => (string) ($work['type'] ?? ''),
            'url' => (string) ($work['id'] ?? ''),
        ];
    }

    /**
     * The DOI in the shape the API's URL wants.
     *
     * The slash of the DOI is KEPT: the work's path is
     * `/works/doi:{doi}`, and a DOI with an encoded slash is a
     * different path for it.
     */
    private static function encodeDoi(string $doi): string
    {
        return str_replace('%2F', '/', rawurlencode($doi));
    }

    /**
     * Escape a value that goes into a filter expression.
     *
     * The filter syntax separates its parts with a comma and a
     * colon; a title that carries one of them has to be quoted.
     */
    private static function escapeFilter(string $value): string
    {
        return str_replace([',', ':'], ['\\,', '\\:'], $value);
    }
}
