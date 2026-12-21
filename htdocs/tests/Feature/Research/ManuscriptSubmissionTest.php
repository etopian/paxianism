<?php

declare(strict_types=1);

namespace Tests\Feature\Research;

use App\Enums\Research\ManuscriptStatus;
use App\Jobs\Research\VerifyCitations;
use App\Livewire\Research\SubmissionShow;
use App\Livewire\Research\Submit;
use App\Models\ResearchManuscript;
use App\Models\ResearchVersion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The SUBMISSION workflow.
 *
 * A manuscript is submitted by an ACCOUNT (the corresponding
 * author); the co-authors are named in the form and do not have
 * to have accounts at all.
 *
 * The submission writes the manuscript AND its first version, and
 * it queues the citation verification -- the peer review follows
 * it IN THE QUEUE, so the reviewers never read unverified
 * citations.
 */
class ManuscriptSubmissionTest extends TestCase
{
    use RefreshDatabase;

    /**
     * The data of a valid submission.
     *
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'title' => 'A study of the thermometry of living cells',
            'abstract' => 'We measured the temperature of living cells at the nanometre scale.',
            'bodyMarkdown' => "# Introduction\n\nThis is the body of the manuscript.\n\n## References\n\n1. Smith, J. (2020). A title. The Journal.",
            'discipline' => 'general-science',
            'keywords' => ['thermometry', 'cells'],
            'authors' => [
                [
                    'name' => 'Jane Smith',
                    'email' => 'jane@example.com',
                    'affiliation' => 'A University',
                    'orcid' => '',
                    'corresponding' => true,
                ],
            ],
            'references' => [
                [
                    'raw' => 'Smith, J. (2020). A title. The Journal.',
                    'doi' => '10.1234/abc',
                    'title' => 'A title',
                    'authors' => ['J. Smith'],
                    'year' => 2020,
                ],
            ],
            'disclosureUsed' => false,
            'disclosureTools' => [],
            'disclosureStatement' => '',
        ], $overrides);
    }

    public function test_a_manuscript_is_submitted_with_its_first_version(): void
    {
        Queue::fake();

        $user = User::factory()->create();

        $component = Livewire::actingAs($user)
            ->test(Submit::class)
            ->set('title', $this->payload()['title'])
            ->set('abstract', $this->payload()['abstract'])
            ->set('bodyMarkdown', $this->payload()['bodyMarkdown'])
            ->set('discipline', 'general-science')
            ->set('keywords', ['thermometry'])
            ->set('authors', $this->payload()['authors'])
            ->set('references', $this->payload()['references'])
            ->call('submit');

        $component->assertRedirect(route('research.submissions'));

        $manuscript = ResearchManuscript::query()->firstOrFail();

        $this->assertSame($user->id, $manuscript->user_id);
        $this->assertSame(ManuscriptStatus::Submitted, $manuscript->state);
        $this->assertNotNull($manuscript->submitted_at);
        $this->assertSame('general-science', $manuscript->discipline);

        // The FIRST VERSION is written with it -- the snapshot of
        // what was submitted.
        $this->assertSame(1, $manuscript->versions()->count());
        $this->assertSame(1, $manuscript->versions()->first()->version);
    }

    public function test_the_citation_verification_is_queued_on_submit(): void
    {
        Queue::fake();

        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(Submit::class)
            ->set('title', $this->payload()['title'])
            ->set('abstract', $this->payload()['abstract'])
            ->set('bodyMarkdown', $this->payload()['bodyMarkdown'])
            ->set('discipline', 'general-science')
            ->set('authors', $this->payload()['authors'])
            ->call('submit');

        $manuscript = ResearchManuscript::query()->firstOrFail();

        Queue::assertPushed(VerifyCitations::class, function (VerifyCitations $job) use ($manuscript): bool {
            return $job->manuscriptId === $manuscript->id;
        });
    }

    public function test_a_submission_without_a_body_is_refused(): void
    {
        Queue::fake();

        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(Submit::class)
            ->set('title', 'A title')
            ->set('abstract', 'An abstract.')
            ->set('bodyMarkdown', '')
            ->set('discipline', 'general-science')
            ->set('authors', $this->payload()['authors'])
            ->call('submit')
            ->assertHasErrors(['bodyMarkdown']);

        $this->assertSame(0, ResearchManuscript::query()->count());
    }

    public function test_a_submission_in_an_unknown_discipline_is_refused(): void
    {
        Queue::fake();

        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(Submit::class)
            ->set('title', $this->payload()['title'])
            ->set('abstract', $this->payload()['abstract'])
            ->set('bodyMarkdown', $this->payload()['bodyMarkdown'])
            ->set('discipline', 'not-a-discipline')
            ->set('authors', $this->payload()['authors'])
            ->call('submit')
            ->assertHasErrors(['discipline']);

        $this->assertSame(0, ResearchManuscript::query()->count());
    }

    public function test_an_orcid_that_belongs_to_somebody_else_is_refused(): void
    {
        Queue::fake();

        // The ORCID record answers with a DIFFERENT name -- the
        // author may not claim it.
        Http::fake([
            'pub.orcid.org/v3.0/*/person' => Http::response([
                'name' => [
                    'given-names' => ['value' => 'Josiah'],
                    'family-name' => ['value' => 'Carberry'],
                ],
            ]),
        ]);

        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(Submit::class)
            ->set('title', $this->payload()['title'])
            ->set('abstract', $this->payload()['abstract'])
            ->set('bodyMarkdown', $this->payload()['bodyMarkdown'])
            ->set('discipline', 'general-science')
            ->set('authors', [[
                'name' => 'Jane Smith',
                'email' => 'jane@example.com',
                'affiliation' => '',
                'orcid' => '0000-0002-1825-0097',
                'corresponding' => true,
            ]])
            ->call('submit')
            ->assertHasErrors(['authors.0.orcid']);

        $this->assertSame(0, ResearchManuscript::query()->count());
    }

    public function test_the_disclosure_is_stored_with_the_manuscript(): void
    {
        Queue::fake();

        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(Submit::class)
            ->set('title', $this->payload()['title'])
            ->set('abstract', $this->payload()['abstract'])
            ->set('bodyMarkdown', $this->payload()['bodyMarkdown'])
            ->set('discipline', 'general-science')
            ->set('authors', $this->payload()['authors'])
            ->set('disclosureUsed', true)
            ->set('disclosureTools', [[
                'name' => 'Claude',
                'version' => '4.5',
                'purpose' => 'drafting',
            ]])
            ->set('disclosureStatement', 'The analysis is my own work.')
            ->call('submit');

        $manuscript = ResearchManuscript::query()->firstOrFail();

        $disclosure = $manuscript->disclosure();

        $this->assertTrue($disclosure['used']);
        $this->assertSame('Claude', $disclosure['tools'][0]['name']);
        $this->assertSame('drafting', $disclosure['tools'][0]['purpose']);
        $this->assertSame('The analysis is my own work.', $disclosure['statement']);
    }

    public function test_the_submission_form_needs_an_account(): void
    {
        $this->get(route('research.submit'))->assertRedirect(route('login'));
    }

    public function test_the_submission_list_needs_an_account(): void
    {
        $this->get(route('research.submissions'))->assertRedirect(route('login'));
    }

    public function test_a_revision_writes_a_new_version_and_queues_the_verification_again(): void
    {
        Queue::fake();

        $user = User::factory()->create();

        $manuscript = ResearchManuscript::factory()->create([
            'user_id' => $user->id,
            'state' => ManuscriptStatus::RevisionRequested->value,
        ]);

        ResearchVersion::factory()->create([
            'research_manuscript_id' => $manuscript->id,
            'version' => 1,
        ]);

        Livewire::actingAs($user)
            ->test(SubmissionShow::class, ['manuscript' => $manuscript])
            ->set('revisionTitle', 'A revised study')
            ->set('revisionAbstract', 'A revised abstract.')
            ->set('revisionBody', 'A revised body.')
            ->set('revisionNote', 'A control group was added.')
            ->call('saveRevision');

        $manuscript = $manuscript->fresh();

        // The revision is a NEW VERSION, never an edit in place.
        $this->assertSame(2, $manuscript->versions()->count());
        $this->assertSame('A control group was added.', $manuscript->versions()->get()->last()->change_note);

        // And it goes back into the pipeline.
        $this->assertSame(ManuscriptStatus::UnderReview, $manuscript->state);
        $this->assertNull($manuscript->citations_verified_at);

        Queue::assertPushed(VerifyCitations::class);
    }

    public function test_a_manuscript_under_review_may_not_be_revised(): void
    {
        $user = User::factory()->create();

        $manuscript = ResearchManuscript::factory()->underReview()->create([
            'user_id' => $user->id,
        ]);

        ResearchVersion::factory()->create([
            'research_manuscript_id' => $manuscript->id,
        ]);

        Livewire::actingAs($user)
            ->test(SubmissionShow::class, ['manuscript' => $manuscript])
            ->set('revisionTitle', 'A revised study')
            ->set('revisionAbstract', 'A revised abstract.')
            ->set('revisionBody', 'A revised body.')
            ->set('revisionNote', 'A note.')
            ->call('saveRevision')
            ->assertForbidden();

        // The text is frozen while it is under review: the
        // reviewers score what was submitted.
        $this->assertSame(1, $manuscript->versions()->count());
    }

    public function test_another_accounts_manuscript_is_a_404(): void
    {
        $user = User::factory()->create();
        $stranger = User::factory()->create();

        $manuscript = ResearchManuscript::factory()->create([
            'user_id' => $stranger->id,
        ]);

        $this->actingAs($user)
            ->get(route('research.submissions.show', ['manuscript' => $manuscript->slug]))
            ->assertNotFound();
    }
}
