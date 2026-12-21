<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Support\Research\Oai\OaiPmh;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * The OAI-PMH endpoint.
 *
 * The protocol the harvestERS speak: OpenAIRE, CORE, DOAJ, BASE
 * and the institutional repositories ask a repository "what do
 * you have?" and the repository answers with XML.
 *
 * The endpoint is PUBLIC (it is a harvesting API) and it lives
 * OUTSIDE the `auth` middleware group -- a harvester has no
 * session.
 *
 * The verbs it implements:
 *
 *   Identify          -- who are you?
 *   ListMetadataFormats -- what can you give me?
 *   ListSets          -- what collections do you have?
 *   ListIdentifiers   -- give me the identifiers.
 *   ListRecords       -- give me the identifiers and the metadata.
 *   GetRecord         -- give me one record.
 *
 * An unknown verb is an error the protocol defines: the
 * endpoint answers with the `badVerb` code rather than an HTTP
 * error, because a harvester expects a protocol answer.
 */
class OaiPmhController extends Controller
{
    /**
     * The endpoint.
     */
    public function __invoke(Request $request, OaiPmh $oai): Response
    {
        if (! config('research.oai.enabled', true)) {
            abort(404);
        }

        $verb = (string) $request->query('verb', '');

        return match ($verb) {
            'Identify' => $this->xml($this->identify($oai)),
            'ListMetadataFormats' => $this->xml($this->metadataFormats($oai)),
            'ListSets' => $this->xml($this->sets($oai)),
            'ListIdentifiers' => $this->xml($this->listIdentifiers($oai)),
            'ListRecords' => $this->xml($this->listRecords($request, $oai)),
            'GetRecord' => $this->xml($this->getRecord($request, $oai)),
            default => $this->xml($this->error('badVerb', 'The verb is not one this repository understands.')),
        };
    }

    /**
     * The Identify verb.
     *
     * @return array<string, mixed>
     */
    private function identify(OaiPmh $oai): array
    {
        return [
            'Identify' => $oai->identify(),
        ];
    }

    /**
     * The ListMetadataFormats verb.
     *
     * @return array<string, mixed>
     */
    private function metadataFormats(OaiPmh $oai): array
    {
        return [
            'ListMetadataFormats' => [
                'formats' => $oai->metadataFormats(),
            ],
        ];
    }

    /**
     * The ListSets verb.
     *
     * @return array<string, mixed>
     */
    private function sets(OaiPmh $oai): array
    {
        return [
            'ListSets' => [
                'sets' => $oai->sets(),
            ],
        ];
    }

    /**
     * The ListIdentifiers verb.
     *
     * @return array<string, mixed>
     */
    private function listIdentifiers(OaiPmh $oai): array
    {
        $records = $oai->records((int) config('research.oai.page_size', 50));

        return [
            'ListIdentifiers' => [
                'identifiers' => array_map(
                    static fn (array $record): array => $record['header'],
                    $records,
                ),
            ],
        ];
    }

    /**
     * The ListRecords verb.
     *
     * @return array<string, mixed>
     */
    private function listRecords(Request $request, OaiPmh $oai): array
    {
        $records = $oai->records((int) config('research.oai.page_size', 50));

        return [
            'ListRecords' => [
                'records' => $records,
            ],
        ];
    }

    /**
     * The GetRecord verb.
     *
     * @return array<string, mixed>
     */
    private function getRecord(Request $request, OaiPmh $oai): array
    {
        $identifier = (string) $request->query('identifier', '');

        $records = $oai->records(1000);

        foreach ($records as $record) {
            if (($record['header']['identifier'] ?? '') === $identifier) {
                return ['GetRecord' => ['record' => $record]];
            }
        }

        return $this->error('idDoesNotExist', 'No record with this identifier exists.');
    }

    /**
     * A protocol error.
     *
     * @return array<string, mixed>
     */
    private function error(string $code, string $message): array
    {
        return [
            'error' => [
                'code' => $code,
                'message' => $message,
            ],
        ];
    }

    /**
     * The XML answer.
     *
     * @param  array<string, mixed>  $payload
     */
    private function xml(array $payload): Response
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'.PHP_EOL;

        $xml .= '<OAI-PMH xmlns="http://www.openarchives.org/OAI/2.0/"'.PHP_EOL;
        $xml .= '         xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"'.PHP_EOL;
        $xml .= '         xsi:schemaLocation="http://www.openarchives.org/OAI/2.0/ http://www.openarchives.org/OAI/2.0/OAI-PMH.xsd">'.PHP_EOL;

        $xml .= $this->render($payload);

        $xml .= '</OAI-PMH>';

        return response($xml, 200, [
            'Content-Type' => 'text/xml; charset=UTF-8',
        ]);
    }

    /**
     * The body of the XML answer.
     *
     * @param  array<string, mixed>  $payload
     */
    private function render(array $payload): string
    {
        $xml = '';

        foreach ($payload as $key => $value) {
            if ($key === 'error') {
                $xml .= '  <error code="'.e((string) $value['code']).'">'.e((string) $value['message']).'</error>'.PHP_EOL;

                continue;
            }

            if ($key === 'Identify') {
                $xml .= '  <Identify>'.PHP_EOL;

                foreach ($value as $name => $item) {
                    if ($item === null) {
                        continue;
                    }

                    $xml .= '    <'.$name.'>'.e((string) $item).'</'.$name.'>'.PHP_EOL;
                }

                $xml .= '  </Identify>'.PHP_EOL;

                continue;
            }

            if ($key === 'ListMetadataFormats') {
                $xml .= '  <ListMetadataFormats>'.PHP_EOL;

                foreach ($value['formats'] as $format) {
                    $xml .= '    <metadataFormat>'.PHP_EOL;
                    $xml .= '      <metadataPrefix>'.e((string) $format['metadataPrefix']).'</metadataPrefix>'.PHP_EOL;
                    $xml .= '      <schema>'.e((string) $format['schema']).'</schema>'.PHP_EOL;
                    $xml .= '      <metadataNamespace>'.e((string) $format['metadataNamespace']).'</metadataNamespace>'.PHP_EOL;
                    $xml .= '    </metadataFormat>'.PHP_EOL;
                }

                $xml .= '  </ListMetadataFormats>'.PHP_EOL;

                continue;
            }

            if ($key === 'ListSets') {
                $xml .= '  <ListSets>'.PHP_EOL;

                foreach ($value['sets'] as $set) {
                    $xml .= '    <set>'.PHP_EOL;
                    $xml .= '      <setSpec>'.e((string) $set['spec']).'</setSpec>'.PHP_EOL;
                    $xml .= '      <setName>'.e((string) $set['name']).'</setName>'.PHP_EOL;
                    $xml .= '    </set>'.PHP_EOL;
                }

                $xml .= '  </ListSets>'.PHP_EOL;

                continue;
            }

            if ($key === 'ListIdentifiers') {
                $xml .= '  <ListIdentifiers>'.PHP_EOL;

                foreach ($value['identifiers'] as $header) {
                    $xml .= '    <header'.($header['setSpec'] ?? null ? ' setSpec="'.e((string) $header['setSpec']).'"' : '').'>'.PHP_EOL;
                    $xml .= '      <identifier>'.e((string) $header['identifier']).'</identifier>'.PHP_EOL;
                    $xml .= '      <datestamp>'.e((string) ($header['datestamp'] ?? '')).'</datestamp>'.PHP_EOL;
                    $xml .= '    </header>'.PHP_EOL;
                }

                $xml .= '  </ListIdentifiers>'.PHP_EOL;

                continue;
            }

            if ($key === 'ListRecords') {
                $xml .= '  <ListRecords>'.PHP_EOL;

                foreach ($value['records'] as $record) {
                    $xml .= $this->renderRecord($record);
                }

                $xml .= '  </ListRecords>'.PHP_EOL;

                continue;
            }

            if ($key === 'GetRecord') {
                $xml .= '  <GetRecord>'.PHP_EOL;
                $xml .= $this->renderRecord($value['record']);
                $xml .= '  </GetRecord>'.PHP_EOL;

                continue;
            }
        }

        return $xml;
    }

    /**
     * One record of the answer.
     *
     * @param  array<string, mixed>  $record
     */
    private function renderRecord(array $record): string
    {
        $xml = '    <record>'.PHP_EOL;

        $xml .= '      <header'.($record['header']['setSpec'] ?? null ? ' setSpec="'.e((string) $record['header']['setSpec']).'"' : '').'>'.PHP_EOL;
        $xml .= '        <identifier>'.e((string) ($record['header']['identifier'] ?? '')).'</identifier>'.PHP_EOL;
        $xml .= '        <datestamp>'.e((string) ($record['header']['datestamp'] ?? '')).'</datestamp>'.PHP_EOL;
        $xml .= '      </header>'.PHP_EOL;

        $metadata = $record['metadata'] ?? [];

        $xml .= '      <metadata>'.PHP_EOL;
        $xml .= '        <oai_dc:dc xmlns:oai_dc="http://www.openarchives.org/OAI/2.0/oai_dc/" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance" xsi:schemaLocation="http://www.openarchives.org/OAI/2.0/oai_dc/ http://www.openarchives.org/OAI/2.0/oai_dc.xsd">'.PHP_EOL;

        foreach ((array) ($metadata['creators'] ?? []) as $creator) {
            $xml .= '          <dc:creator>'.e((string) $creator).'</dc:creator>'.PHP_EOL;
        }

        foreach ((array) ($metadata['subjects'] ?? []) as $subject) {
            $xml .= '          <dc:subject>'.e((string) $subject).'</dc:subject>'.PHP_EOL;
        }

        foreach ([
            'title' => 'dc:title',
            'description' => 'dc:description',
            'publisher' => 'dc:publisher',
            'date' => 'dc:date',
            'type' => 'dc:type',
            'format' => 'dc:format',
            'identifier' => 'dc:identifier',
            'source' => 'dc:source',
            'language' => 'dc:language',
            'relation' => 'dc:relation',
            'rights' => 'dc:rights',
        ] as $key => $tag) {
            $value = $metadata[$key] ?? null;

            if ($value === null || $value === '') {
                continue;
            }

            $xml .= '          <'.$tag.'>'.e((string) $value).'</'.$tag.'>'.PHP_EOL;
        }

        $xml .= '        </oai_dc:dc>'.PHP_EOL;
        $xml .= '      </metadata>'.PHP_EOL;
        $xml .= '    </record>'.PHP_EOL;

        return $xml;
    }
}
