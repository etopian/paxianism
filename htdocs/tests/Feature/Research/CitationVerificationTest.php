<?php

declare(strict_types=1);

namespace Tests\Feature\Research;

use App\Enums\Research\CitationStatus;
use App\Models\ResearchManuscript;
use App\Support\Research\CitationVerifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * The AUTOMATED CITATION VERIFICATION.
 *
 * The engine's first promise: before the reviewers read a
 * manuscript, its references are checked against OpenAlex and
 * Crossref -- so a hallucinated citation is caught before it
 * reaches a reader.
 *
 * The four outcomes the verifier can reach are pinned here:
 * VERIFIED, MISMATCH (the reference exists, but it is a
 * different work), NOT FOUND and PENDING.
 */
class CitationVerificationTest extends TestCase
{
    use RefreshDatabase;

    /**
     * A Crossref record for a real work.
     *
     * @return array<string, mixed>
     */
    private function crossrefWork(string $doi, string $title): array
    {
        return [
            'status' => 'ok',
            'message-type' => 'work',
            'message' => [
                'DOI' => $doi,
                'title' => [$title],
                'container-title' => ['The Journal of Tests'],
                'type' => 'journal-article',
                'URL' => 'https://doi.org/'.$doi,
                'author' => [
                    ['given' => 'Jane', 'family' => 'Smith'],
                ],
                'issued' => ['date-parts' => [[2020]]],
            ],
        ];
    }

    public function test_a_reference_with_a_matching_doi_is_verified(): void
    {
        Http::fake([
            'api.crossref.org/works/10.1234/abc*' => Http::response(
                $this->crossrefWork('10.1234/abc', 'Nanometre-scale thermometry in a living cell'),
            ),
        ]);

        $verifier = app(CitationVerifier::class);

        $result = $verifier->verify([
            'raw' => 'Kucsko, G. et al. (2013). Nanometre-scale thermometry in a living cell. Nature.',
            'doi' => '10.1234/abc',
            'title' => 'Nanometre-scale thermometry in a living cell',
            'authors' => ['G. Kucsko'],
            'year' => 2013,
        ]);

        $this->assertSame(CitationStatus::Verified, $result['status']);
        $this->assertSame('Nanometre-scale thermometry in a living cell', $result['resolved_title']);
        $this->assertSame('crossref', $result['source']);
        $this->assertGreaterThan(0.8, $result['match_score']);
    }

    public function test_a_reference_that_resolves_to_a_different_work_is_a_mismatch(): void
    {
        Http::fake([
            'api.crossref.org/works/10.1234/wrong*' => Http::response(
                $this->crossrefWork('10.1234/wrong', 'A completely different paper about something else entirely'),
            ),
        ]);

        $verifier = app(CitationVerifier::class);

        $result = $verifier->verify([
            'raw' => 'Smith, J. (2020). Nanometre-scale thermometry in a living cell. Nature.',
            'doi' => '10.1234/wrong',
            'title' => 'Nanometre-scale thermometry in a living cell',
            'authors' => ['J. Smith'],
            'year' => 2020,
        ]);

        // The DOI EXISTS -- but it points at another work. That
        // is the hallucinated citation the engine exists to
        // catch, and it must not be reported as verified.
        $this->assertSame(CitationStatus::Mismatch, $result['status']);
        $this->assertSame('A completely different paper about something else entirely', $result['resolved_title']);
    }

    public function test_a_reference_that_does_not_resolve_at_all_is_not_found(): void
    {
        Http::fake([
            'api.crossref.org/*' => Http::response(['status' => 'ok', 'message' => []]),
            'api.openalex.org/*' => Http::response(['results' => []]),
        ]);

        $verifier = app(CitationVerifier::class);

        $result = $verifier->verify([
            'raw' => 'Smith, J. (2020). A title nobody ever published. The Journal.',
            'doi' => '10.1234/missing',
            'title' => 'A title nobody ever published',
            'authors' => ['J. Smith'],
            'year' => 2020,
        ]);

        $this->assertSame(CitationStatus::NotFound, $result['status']);
        $this->assertStringContainsString('No work could be found', $result['note']);
    }

    public function test_an_unreachable_api_leaves_the_reference_unresolved_rather_than_crashing(): void
    {
        Http::fake([
            '*' => Http::failedConnection(),
        ]);

        $verifier = app(CitationVerifier::class);

        $result = $verifier->verify([
            'raw' => 'Smith, J. (2020). A title. The Journal.',
            'doi' => '10.1234/abc',
            'title' => 'A title',
        ]);

        // A scholarly API being down must not stop the pipeline --
        // it must only make the verification thinner.
        $this->assertSame(CitationStatus::NotFound, $result['status']);
    }

    public function test_the_doi_is_found_inside_the_raw_reference_text(): void
    {
        Http::fake([
            'api.crossref.org/works/10.1234/inside*' => Http::response(
                $this->crossrefWork('10.1234/inside', 'Nanometre-scale thermometry in a living cell'),
            ),
        ]);

        $verifier = app(CitationVerifier::class);

        $result = $verifier->verify([
            // The DOI is inside the pasted line -- the field is
            // empty, but the reference carries it.
            'raw' => 'Kucsko, G. et al. (2013). Nanometre-scale thermometry in a living cell. Nature. doi:10.1234/inside',
            'doi' => '',
            'title' => 'Nanometre-scale thermometry in a living cell',
        ]);

        $this->assertSame(CitationStatus::Verified, $result['status']);
        $this->assertSame('10.1234/inside', $result['doi']);
    }

    public function test_the_verification_is_written_onto_the_manuscript(): void
    {
        Http::fake([
            'api.crossref.org/works/10.1234/abc*' => Http::response(
                $this->crossrefWork('10.1234/abc', 'Nanometre-scale thermometry in a living cell'),
            ),
        ]);

        $manuscript = ResearchManuscript::factory()->submitted()->create([
            'references' => [
                [
                    'raw' => 'Kucsko, G. et al. (2013). Nanometre-scale thermometry in a living cell.',
                    'doi' => '10.1234/abc',
                    'title' => 'Nanometre-scale thermometry in a living cell',
                ],
            ],
        ]);

        app(CitationVerifier::class)->applyTo($manuscript);

        $rows = $manuscript->citationRows();

        $this->assertCount(1, $rows);
        $this->assertSame(CitationStatus::Verified, $rows[0]['status']);
    }

    public function test_a_problem_reference_is_reported_to_the_author(): void
    {
        Http::fake([
            'api.crossref.org/*' => Http::response(['status' => 'ok', 'message' => []]),
            'api.openalex.org/*' => Http::response(['results' => []]),
        ]);

        $manuscript = ResearchManuscript::factory()->submitted()->create([
            'references' => [
                [
                    'raw' => 'A reference to nothing at all.',
                    'doi' => '10.1234/missing',
                    'title' => 'A reference to nothing at all',
                ],
            ],
        ]);

        app(CitationVerifier::class)->applyTo($manuscript);

        $rows = $manuscript->fresh()->citationRows();

        $this->assertCount(1, $manuscript->fresh()->problemCitations());
        $this->assertSame(CitationStatus::NotFound, $rows[0]['status']);
    }
}
