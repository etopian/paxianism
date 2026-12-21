<?php

declare(strict_types=1);

namespace App\Support\Research\Oai;

use App\Models\ResearchManuscript;
use Illuminate\Support\Carbon;

/**
 * The OAI-PMH endpoint.
 *
 * OAI-PMH is the protocol the harvestERS speak: OpenAIRE,
 * CORE, DOAJ, BASE, the institutional repositories. They ask a
 * repository "what do you have?" and the repository answers with
 * XML.
 *
 * The engine implements the verbs a harvester needs:
 *
 *   Identify       -- who are you?
 *   ListMetadataFormats -- what can you give me?
 *   ListSets       -- what collections do you have?
 *   ListIdentifiers -- give me the identifiers.
 *   ListRecords    -- give me the identifiers AND the metadata.
 *   GetRecord      -- give me one record.
 *
 * The metadata format is `oai_dc` -- the Dublin Core one -- which
 * every harvester understands. The repository holds exactly ONE
 * set: the journal itself.
 */
final class OaiPmh
{
    /**
     * The repository's identity.
     *
     * @return array<string, mixed>
     */
    public function identify(): array
    {
        $earliest = $this->earliestDatestamp();

        return [
            'repositoryName' => (string) config('research.oai.repository_name'),
            'baseURL' => $this->baseUrl(),
            'protocolVersion' => '2.0',
            'adminEmail' => (string) config('research.oai.admin_email'),
            'earliestDatestamp' => $earliest?->toAtomString(),
            'deletedRecord' => 'no',
            'granularity' => 'YYYY-MM-DDThh:mm:ssZ',
        ];
    }

    /**
     * The metadata formats the endpoint offers.
     *
     * @return list<array{metadataPrefix: string, schema: string, metadataNamespace: string}>
     */
    public function metadataFormats(): array
    {
        $formats = [];

        foreach ((array) config('research.oai.formats', []) as $prefix => $schema) {
            $formats[] = [
                'metadataPrefix' => (string) $prefix,
                'schema' => (string) $schema,
                'metadataNamespace' => 'http://www.openarchives.org/OAI/2.0/oai_dc/',
            ];
        }

        return $formats;
    }

    /**
     * The sets (the collections) the repository holds.
     *
     * @return list<array{spec: string, name: string, description: string}>
     */
    public function sets(): array
    {
        return [[
            'spec' => 'iqra',
            'name' => (string) config('research.journal.name'),
            'description' => (string) config('research.journal.name').' -- the published articles.',
        ]];
    }

    /**
     * The published articles, as records.
     *
     * @return list<array<string, mixed>>
     */
    public function records(int $limit = 50, ?Carbon $from = null, ?Carbon $until = null): array
    {
        $query = ResearchManuscript::query()->published();

        if ($from !== null) {
            $query->where('published_at', '>=', $from);
        }

        if ($until !== null) {
            $query->where('published_at', '<=', $until);
        }

        return array_values($query
            ->orderBy('published_at')
            ->orderBy('id')
            ->limit(max(1, $limit))
            ->get()
            ->map(fn (ResearchManuscript $manuscript): array => $this->record($manuscript))
            ->all());
    }

    /**
     * One article, as a record.
     *
     * @return array<string, mixed>|null
     */
    public function record(ResearchManuscript $manuscript): ?array
    {
        if (! $manuscript->isPublished()) {
            return null;
        }

        $authors = $manuscript->authorNames();

        return [
            'header' => [
                'identifier' => 'oai:'.$this->baseUrl().':'.$manuscript->id,
                'datestamp' => ($manuscript->published_at ?? $manuscript->updated_at)?->toAtomString(),
                'setSpec' => 'iqra',
            ],
            'metadata' => [
                'title' => $manuscript->title,
                'creators' => $authors,
                'subjects' => $manuscript->keywords ?? [],
                'description' => $manuscript->abstract,
                'publisher' => (string) config('research.journal.publisher'),
                'date' => $manuscript->published_at?->toAtomString(),
                'type' => 'Text',
                'format' => 'text/html',
                'identifier' => (string) $manuscript->doi,
                'source' => (string) config('research.journal.name'),
                'language' => 'en',
                'relation' => route('research.show', ['manuscript' => $manuscript->slug]),
                'rights' => (string) config('research.journal.license.url'),
            ],
        ];
    }

    /**
     * The base URL of the repository.
     */
    public function baseUrl(): string
    {
        return rtrim((string) config('research.oai.base_url'), '/').route('research.oai', [], false);
    }

    /**
     * The earliest datestamp the endpoint answers for.
     */
    private function earliestDatestamp(): ?Carbon
    {
        $configured = trim((string) config('research.oai.earliest_datestamp'));

        if ($configured !== '') {
            try {
                return Carbon::parse($configured);
            } catch (\Throwable) {
                // A malformed value is ignored -- the endpoint
                // simply answers for everything.
            }
        }

        $earliest = ResearchManuscript::query()
            ->published()
            ->min('published_at');

        return $earliest !== null ? Carbon::parse($earliest) : null;
    }
}
