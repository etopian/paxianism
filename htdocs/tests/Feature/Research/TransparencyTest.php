<?php

declare(strict_types=1);

namespace Tests\Feature\Research;

use App\Enums\Research\CitationStatus;
use App\Enums\Research\ManuscriptStatus;
use App\Enums\Research\ReviewerPersona;
use App\Models\ResearchManuscript;
use App\Models\ResearchReview;
use App\Models\ResearchVersion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The RADICAL REVIEW TRANSPARENCY.
 *
 * The promise of the engine: beneath an accepted article, the
 * whole record of how it got there is published -- the AI peer
 * review reports, the model versions, the scoring rubrics, the
 * revision history and the AI-authorship disclosure.
 *
 * None of it is behind a login: an accepted article is free for
 * the world to read, and so is the record of how it got there.
 */
class TransparencyTest extends TestCase
{
    use RefreshDatabase;

    /**
     * A published article with its versions, reviews and
     * citations.
     */
    private function publishedArticle(): ResearchManuscript
    {
        $manuscript = ResearchManuscript::factory()->published()->create([
            'title' => 'Nanometre-scale thermometry in a living cell',
            'abstract' => 'We measured the temperature of living cells at the nanometre scale.',
            'keywords' => ['thermometry', 'cells'],
            'authors' => [
                ['name' => 'G. Kucsko', 'email' => '', 'affiliation' => 'A University', 'orcid' => '', 'corresponding' => true],
                ['name' => 'P. C. Maurer', 'email' => '', 'affiliation' => 'A University', 'orcid' => '', 'corresponding' => false],
            ],
            'references' => [
                [
                    'raw' => 'Kucsko, G. et al. (2013). Nanometre-scale thermometry in a living cell. Nature.',
                    'doi' => '10.1038/nature12373',
                    'title' => 'Nanometre-scale thermometry in a living cell',
                    'authors' => ['G. Kucsko'],
                    'year' => 2013,
                    'status' => CitationStatus::Verified->value,
                    'source' => 'crossref',
                    'match_score' => 0.97,
                    'resolved_title' => 'Nanometre-scale thermometry in a living cell',
                    'resolved_authors' => ['G. Kucsko', 'P. C. Maurer'],
                    'resolved_year' => 2013,
                    'resolved_container' => 'Nature',
                    'note' => 'Verified against crossref.',
                ],
                [
                    'raw' => 'A reference to a work that does not exist.',
                    'doi' => '10.9999/missing',
                    'title' => 'A reference to a work that does not exist',
                    'authors' => ['A. Nobody'],
                    'year' => 2019,
                    'status' => CitationStatus::NotFound->value,
                    'source' => '',
                    'match_score' => 0.0,
                    'resolved_title' => '',
                    'resolved_authors' => [],
                    'resolved_year' => null,
                    'resolved_container' => '',
                    'note' => 'No work could be found for this DOI.',
                ],
            ],
            'ai_disclosure' => [
                'used' => true,
                'tools' => [['name' => 'Claude', 'version' => '4.5', 'purpose' => 'drafting']],
                'statement' => 'The analysis is the author\'s own work.',
            ],
        ]);

        $version = ResearchVersion::factory()->create([
            'research_manuscript_id' => $manuscript->id,
            'version' => 1,
            'change_note' => null,
        ]);

        ResearchVersion::factory()->create([
            'research_manuscript_id' => $manuscript->id,
            'version' => 2,
            'change_note' => 'A control group was added.',
        ]);

        foreach (ReviewerPersona::cases() as $persona) {
            ResearchReview::factory()->create([
                'research_manuscript_id' => $manuscript->id,
                'research_version_id' => $version->id,
                'persona' => $persona->value,
                'model' => 'gpt-4o-mini',
                'rubric_version' => 'general-science-1.0',
                'overall_score' => 4.0,
            ]);
        }

        return $manuscript->fresh();
    }

    public function test_the_published_article_is_public(): void
    {
        $manuscript = $this->publishedArticle();

        $this->get(route('research.show', ['manuscript' => $manuscript->slug]))
            ->assertOk()
            ->assertSee('Nanometre-scale thermometry in a living cell');
    }

    public function test_the_reviews_are_published_beneath_the_article(): void
    {
        $manuscript = $this->publishedArticle();

        $response = $this->get(route('research.show', ['manuscript' => $manuscript->slug]))
            ->assertOk();

        // Every persona's report is published.
        foreach (ReviewerPersona::cases() as $persona) {
            $response->assertSee('data-test="research-review-'.$persona->value.'"', false);
        }

        // With the model that wrote them and the rubric they were
        // scored against -- a score without the criteria it was
        // measured against means nothing.
        $response->assertSee('data-test="research-review-model"', false);
        $response->assertSee('gpt-4o-mini');
        $response->assertSee('general-science-1.0');
    }

    public function test_the_revision_history_is_published(): void
    {
        $manuscript = $this->publishedArticle();

        $response = $this->get(route('research.show', ['manuscript' => $manuscript->slug]))
            ->assertOk();

        $response->assertSee('data-test="research-versions-section"', false);
        $response->assertSee('data-test="research-version-1"', false);
        $response->assertSee('data-test="research-version-2"', false);

        // And the author's own note about what changed.
        $response->assertSee('A control group was added.');
    }

    public function test_the_citations_are_published_with_their_verification_state(): void
    {
        $manuscript = $this->publishedArticle();

        $response = $this->get(route('research.show', ['manuscript' => $manuscript->slug]))
            ->assertOk();

        $response->assertSee('data-test="research-citations-section"', false);
        $response->assertSee('Verified');
        $response->assertSee('Not found');
    }

    public function test_the_disclosure_is_published(): void
    {
        $manuscript = $this->publishedArticle();

        $response = $this->get(route('research.show', ['manuscript' => $manuscript->slug]))
            ->assertOk();

        $response->assertSee('data-test="research-disclosure-section"', false);
        $response->assertSee('Claude');
        $response->assertSee('The analysis is the author\'s own work.');
    }

    public function test_the_license_and_the_doi_are_shown(): void
    {
        $manuscript = $this->publishedArticle();

        $response = $this->get(route('research.show', ['manuscript' => $manuscript->slug]))
            ->assertOk();

        $response->assertSee('data-test="research-license"', false);
        $response->assertSee(config('research.journal.license.name'));
        $response->assertSee($manuscript->doi);
    }

    public function test_the_google_scholar_and_highwire_tags_are_rendered_on_the_server(): void
    {
        $manuscript = $this->publishedArticle();

        $html = (string) $this->get(route('research.show', ['manuscript' => $manuscript->slug]))
            ->assertOk()
            ->getContent();

        // The `citation_*` family Google Scholar and the Highwire
        // Press indexes read.
        $this->assertStringContainsString('<meta name="citation_title" content="Nanometre-scale thermometry in a living cell">', $html);
        $this->assertStringContainsString('<meta name="citation_journal_title"', $html);
        $this->assertStringContainsString('<meta name="citation_doi" content="'.$manuscript->doi.'">', $html);
        $this->assertStringContainsString('<meta name="citation_publication_date"', $html);
        $this->assertStringContainsString('<meta name="citation_license"', $html);

        // One `citation_author` per author.
        $this->assertSame(2, substr_count($html, '<meta name="citation_author"'));

        // The Dublin Core family the harvestERS read.
        $this->assertStringContainsString('<meta name="dc.creator"', $html);
        $this->assertStringContainsString('<meta name="dc.rights"', $html);
    }

    public function test_the_structured_data_is_a_scholarly_article(): void
    {
        $manuscript = $this->publishedArticle();

        $html = (string) $this->get(route('research.show', ['manuscript' => $manuscript->slug]))
            ->assertOk()
            ->getContent();

        preg_match('/<script type="application\/ld\+json">(.*?)<\/script>/s', $html, $matches);

        $this->assertNotEmpty($matches, 'the structured data block is missing');

        $jsonld = json_decode($matches[1], true);

        $this->assertSame('ScholarlyArticle', $jsonld['@type']);
        $this->assertSame('Nanometre-scale thermometry in a living cell', $jsonld['headline']);
        $this->assertTrue($jsonld['isAccessibleForFree']);
        $this->assertCount(2, $jsonld['author']);
    }

    public function test_an_unpublished_manuscript_is_a_404_for_a_stranger(): void
    {
        $manuscript = ResearchManuscript::factory()->underReview()->create();

        $this->get(route('research.show', ['manuscript' => $manuscript->slug]))
            ->assertNotFound();
    }

    public function test_an_unpublished_manuscript_is_visible_to_its_author(): void
    {
        $user = User::factory()->create();

        $manuscript = ResearchManuscript::factory()->underReview()->create([
            'user_id' => $user->id,
        ]);

        $this->actingAs($user)
            ->get(route('research.show', ['manuscript' => $manuscript->slug]))
            ->assertOk();
    }

    public function test_the_journal_index_lists_the_published_articles(): void
    {
        $this->publishedArticle();

        ResearchManuscript::factory()->underReview()->create([
            'title' => 'An unpublished manuscript',
        ]);

        $response = $this->get(route('research.index'))->assertOk();

        $response->assertSee('Nanometre-scale thermometry in a living cell');

        // An unpublished manuscript is NOT listed.
        $response->assertDontSee('An unpublished manuscript');
    }

    public function test_the_journal_index_can_be_filtered_by_track(): void
    {
        $this->publishedArticle();

        ResearchManuscript::factory()->published()->create([
            'title' => 'A computing paper',
            'discipline' => 'computing',
        ]);

        $response = $this->get(route('research.index', ['discipline' => 'computing']))->assertOk();

        $response->assertSee('A computing paper');
        $response->assertDontSee('Nanometre-scale thermometry in a living cell');
    }

    public function test_the_journal_index_can_be_searched(): void
    {
        $this->publishedArticle();

        ResearchManuscript::factory()->published()->create([
            'title' => 'A completely unrelated paper about bees',
        ]);

        $response = $this->get(route('research.index', ['q' => 'thermometry']))->assertOk();

        // The search finds the matching article...
        $response->assertSee('Nanometre-scale thermometry in a living cell');

        // ...and leaves the others out.
        $response->assertDontSee('A completely unrelated paper about bees');
    }

    public function test_the_search_falls_back_to_the_database_when_the_engine_is_unreachable(): void
    {
        $this->publishedArticle();

        // The engine is switched off -- the search must still
        // answer, through the database.
        config(['scout.driver' => 'null']);

        $response = $this->get(route('research.index', ['q' => 'thermometry']))->assertOk();

        $response->assertSee('Nanometre-scale thermometry in a living cell');
    }

    public function test_the_state_of_a_manuscript_is_shown_on_the_submission_detail(): void
    {
        $user = User::factory()->create();

        $manuscript = ResearchManuscript::factory()->create([
            'user_id' => $user->id,
            'state' => ManuscriptStatus::RevisionRequested->value,
        ]);

        $this->actingAs($user)
            ->get(route('research.submissions.show', ['manuscript' => $manuscript->slug]))
            ->assertOk()
            ->assertSee('data-test="research-revision-open"', false);
    }
}
