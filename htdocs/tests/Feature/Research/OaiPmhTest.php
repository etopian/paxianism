<?php

declare(strict_types=1);

namespace Tests\Feature\Research;

use App\Models\ResearchManuscript;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The OAI-PMH endpoint.
 *
 * The protocol the harvestERS speak: OpenAIRE, CORE, DOAJ, BASE
 * and the institutional repositories ask a repository "what do
 * you have?" and the repository answers with XML.
 *
 * The endpoint is PUBLIC -- it is a harvesting API and a
 * harvester has no session.
 */
class OaiPmhTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_endpoint_is_public(): void
    {
        $this->get(route('research.oai', ['verb' => 'Identify']))
            ->assertOk()
            ->assertHeader('Content-Type', 'text/xml; charset=UTF-8');
    }

    public function test_the_identify_verb_answers_with_the_repositorys_identity(): void
    {
        $response = $this->get(route('research.oai', ['verb' => 'Identify']))->assertOk();

        $xml = $response->getContent();

        $this->assertStringContainsString('<OAI-PMH', $xml);
        $this->assertStringContainsString('<Identify>', $xml);
        $this->assertStringContainsString('<repositoryName>', $xml);
        $this->assertStringContainsString('<protocolVersion>2.0</protocolVersion>', $xml);
        $this->assertStringContainsString('<adminEmail>', $xml);
    }

    public function test_the_list_records_verb_carries_the_published_articles(): void
    {
        $manuscript = ResearchManuscript::factory()->published()->create([
            'title' => 'Nanometre-scale thermometry in a living cell',
            'doi' => '10.5555/iqra/thermometry',
        ]);

        $response = $this->get(route('research.oai', ['verb' => 'ListRecords']))->assertOk();

        $xml = $response->getContent();

        $this->assertStringContainsString('<ListRecords>', $xml);
        $this->assertStringContainsString('Nanometre-scale thermometry in a living cell', $xml);
        $this->assertStringContainsString('10.5555/iqra/thermometry', $xml);

        // The Dublin Core metadata the harvestERS read.
        $this->assertStringContainsString('<dc:title>', $xml);
        $this->assertStringContainsString('<dc:creator>', $xml);
        $this->assertStringContainsString('<dc:rights>', $xml);

        // Only the published articles are harvested.
        ResearchManuscript::factory()->underReview()->create([
            'title' => 'An unpublished manuscript',
        ]);

        $xml = $this->get(route('research.oai', ['verb' => 'ListRecords']))->assertOk()->getContent();

        $this->assertStringNotContainsString('An unpublished manuscript', $xml);
    }

    public function test_the_list_identifiers_verb_carries_the_identifiers(): void
    {
        ResearchManuscript::factory()->published()->create();

        $xml = $this->get(route('research.oai', ['verb' => 'ListIdentifiers']))->assertOk()->getContent();

        $this->assertStringContainsString('<ListIdentifiers>', $xml);
        $this->assertStringContainsString('<identifier>oai:', $xml);
        $this->assertStringContainsString('<datestamp>', $xml);
    }

    public function test_the_get_record_verb_answers_with_one_record(): void
    {
        $manuscript = ResearchManuscript::factory()->published()->create([
            'title' => 'A single record',
        ]);

        $identifier = 'oai:'.rtrim((string) config('research.oai.base_url'), '/').route('research.oai', [], false).':'.$manuscript->id;

        $xml = $this->get(route('research.oai', ['verb' => 'GetRecord', 'identifier' => $identifier]))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('<GetRecord>', $xml);
        $this->assertStringContainsString('A single record', $xml);
    }

    public function test_the_metadata_formats_verb_answers_with_the_dublin_core_format(): void
    {
        $xml = $this->get(route('research.oai', ['verb' => 'ListMetadataFormats']))->assertOk()->getContent();

        $this->assertStringContainsString('<metadataPrefix>oai_dc</metadataPrefix>', $xml);
        $this->assertStringContainsString('<schema>http://www.openarchives.org/OAI/2.0/oai_dc.xsd</schema>', $xml);
    }

    public function test_the_sets_verb_answers_with_the_journal(): void
    {
        $xml = $this->get(route('research.oai', ['verb' => 'ListSets']))->assertOk()->getContent();

        $this->assertStringContainsString('<setSpec>iqra</setSpec>', $xml);
        $this->assertStringContainsString(config('research.journal.name'), $xml);
    }

    public function test_an_unknown_verb_answers_with_the_protocol_error(): void
    {
        $xml = $this->get(route('research.oai', ['verb' => 'Nonsense']))->assertOk()->getContent();

        // The protocol says a bad verb is a protocol answer, not
        // an HTTP error: a harvester expects one.
        $this->assertStringContainsString('<error code="badVerb">', $xml);
    }
}
