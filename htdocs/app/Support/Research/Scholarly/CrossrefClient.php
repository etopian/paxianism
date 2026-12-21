<?php

declare(strict_types=1);

namespace App\Support\Research\Scholarly;

use App\Support\Research\ResearchReferences;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The Crossref client.
 *
 * Crossref is the DOI REGISTRY: it is the authority on whether a
 * DOI exists and what it points at. The verifier asks it first
 * for a DOI, because a Crossref record is the more authoritative
 * of the two answers.
 *
 * It is a FREE API and needs no key. The polite pool works the
 * same way it does for OpenAlex: a `mailto` in the request.
 *
 * A failure is treated as "nothing found" -- exactly like in the
 * OpenAlex client. A scholarly API being down must not stop a
 * manuscript's pipeline.
 */
final class CrossrefClient
{
    /**
     * The work behind a DOI.
     *
     * @return array<string, mixed>|null
     */
    public function workByDoi(string $doi): ?array
    {
        $doi = ResearchReferences::normalizeDoi($doi);

        if ($doi === '') {
            return null;
        }

        $response = $this->get('/works/'.self::encodeDoi($doi));

        if ($response === null) {
            return null;
        }

        // Crossref wraps the work in a `message` object.
        $work = $response['message'] ?? null;

        if (! is_array($work)) {
            return null;
        }

        // An empty message is not a work: the DOI does not
        // exist. The registry answers a missing DOI with an empty
        // body rather than an error, so the emptiness has to be
        // read as "not found" -- otherwise every unknown DOI
        // would look like a reference to a work with no title.
        if (trim((string) ($work['DOI'] ?? '')) === '' && trim((string) ($work['title'][0] ?? '')) === '') {
            return null;
        }

        return $this->normalize($work);
    }

    /**
     * The works whose bibliographic details match a query.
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
            'query.bibliographic' => $title,
            'rows' => (string) max(1, min(20, $limit)),
        ]);

        if ($response === null || ! is_array($response['message']['items'] ?? null)) {
            return [];
        }

        $works = [];

        foreach ($response['message']['items'] as $item) {
            if (! is_array($item)) {
                continue;
            }

            $works[] = $this->normalize($item);
        }

        return $works;
    }

    /**
     * The DOI in the shape the registry's URL wants.
     *
     * The slash of the DOI is KEPT: the registry's path is
     * `/works/{doi}`, and a DOI with an encoded slash is a
     * different path for it.
     */
    private static function encodeDoi(string $doi): string
    {
        return str_replace('%2F', '/', rawurlencode($doi));
    }

    /**
     * A GET against the API, or null when it cannot be reached.
     *
     * @param  array<string, string>  $query
     * @return array<string, mixed>|null
     */
    private function get(string $path, array $query = []): ?array
    {
        $base = rtrim((string) config('research.scholarly.crossref.base_url'), '/');

        if ($base === '') {
            return null;
        }

        $parameters = $query;

        $mailto = trim((string) config('research.scholarly.crossref.mailto'));

        if ($mailto !== '') {
            $parameters['mailto'] = $mailto;
        }

        try {
            $response = Http::acceptJson()
                ->timeout((int) config('research.scholarly.crossref.timeout', 15))
                ->get($base.$path, $parameters);
        } catch (Throwable $exception) {
            Log::warning('Crossref could not be reached.', [
                'path' => $path,
                'exception' => $exception->getMessage(),
            ]);

            return null;
        }

        if (! $response->successful()) {
            Log::info('Crossref answered with a non-success status.', [
                'path' => $path,
                'status' => $response->status(),
            ]);

            return null;
        }

        $body = $response->json();

        return is_array($body) ? $body : null;
    }

    /**
     * A Crossref work in the shape the verifier reads.
     *
     * @param  array<string, mixed>  $work
     * @return array<string, mixed>
     */
    private function normalize(array $work): array
    {
        $authors = [];

        foreach (is_array($work['author'] ?? null) ? $work['author'] : [] as $author) {
            if (! is_array($author)) {
                continue;
            }

            $name = trim((string) ($author['name'] ?? ''));

            if ($name === '') {
                // Crossref splits the name into two parts.
                $given = trim((string) ($author['given'] ?? ''));
                $family = trim((string) ($author['family'] ?? ''));

                $name = trim($given.' '.$family);
            }

            if ($name !== '') {
                $authors[] = $name;
            }
        }

        $title = $work['title'][0] ?? null;
        $container = $work['container-title'][0] ?? null;

        // The publication year is spread over several shapes
        // ("issued", "published-print", "published-online"), each
        // of them a list of date parts.
        $year = null;

        foreach (['issued', 'published-print', 'published-online', 'created'] as $key) {
            $parts = $work[$key]['date-parts'][0] ?? null;

            if (is_array($parts) && isset($parts[0]) && is_numeric($parts[0])) {
                $year = (int) $parts[0];
                break;
            }
        }

        return [
            'source' => 'crossref',
            'id' => (string) ($work['DOI'] ?? ''),
            'doi' => ResearchReferences::normalizeDoi($work['DOI'] ?? null),
            'title' => is_string($title) ? trim($title) : '',
            'authors' => $authors,
            'year' => $year,
            'container' => is_string($container) ? $container : '',
            'type' => (string) ($work['type'] ?? ''),
            'url' => (string) ($work['URL'] ?? ''),
        ];
    }
}
