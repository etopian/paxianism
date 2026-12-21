<?php

declare(strict_types=1);

namespace Tests\Feature\Research;

use App\Enums\Research\ManuscriptStatus;
use App\Enums\Research\ReviewerPersona;
use App\Jobs\Research\RunPeerReview;
use App\Jobs\Research\VerifyCitations;
use App\Models\ResearchManuscript;
use App\Models\ResearchReview;
use App\Models\ResearchVersion;
use App\Support\Research\Ai\AiClientInterface;
use App\Support\Research\CitationVerifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * The MULTI-AGENT AI PEER REVIEW.
 *
 * A manuscript is reviewed by three personas -- the methodology,
 * the literature and the clarity one -- and each of them writes
 * its OWN report. The reports carry the model that wrote them
 * and the rubric they were scored against, because a score
 * without the criteria it was measured against means nothing.
 */
class PeerReviewTest extends TestCase
{
    use RefreshDatabase;

    /**
     * A fake AI client that answers with a valid report.
     */
    private function fakeAi(string $model = 'test-model-1'): void
    {
        $this->app->bind(AiClientInterface::class, fn (): AiClientInterface => new class($model) implements AiClientInterface
        {
            public function __construct(private readonly string $model) {}

            public function isAvailable(): bool
            {
                return true;
            }

            public function model(): string
            {
                return $this->model;
            }

            public function structured(string $system, string $user, array $schema): ?array
            {
                $scores = [];

                foreach (array_keys($schema['properties']['scores']['properties'] ?? []) as $key) {
                    $scores[$key] = 4;
                }

                return [
                    'scores' => $scores,
                    'recommendation' => 'minor_revision',
                    'summary' => 'A sound piece of work with a few gaps.',
                    'strengths' => ['The method is appropriate.'],
                    'weaknesses' => ['The control group is missing.'],
                    'questions' => ['How were the samples selected?'],
                ];
            }
        });
    }

    public function test_the_review_is_not_run_before_the_citations_are_verified(): void
    {
        Queue::fake();

        $this->fakeAi();

        $manuscript = ResearchManuscript::factory()->submitted()->create();

        $version = ResearchVersion::factory()->create([
            'research_manuscript_id' => $manuscript->id,
        ]);

        // The manuscript has NOT been verified yet -- the job
        // must wait, because a reviewer cannot tell a
        // hallucinated citation from a real one.
        (new RunPeerReview($manuscript->id))->handle();

        $this->assertSame(0, ResearchReview::query()->count());
        $this->assertNull($manuscript->fresh()->reviews_completed_at);
    }

    public function test_every_persona_writes_its_own_report(): void
    {
        $this->fakeAi();

        $manuscript = ResearchManuscript::factory()->underReview()->create();

        ResearchVersion::factory()->create([
            'research_manuscript_id' => $manuscript->id,
        ]);

        (new RunPeerReview($manuscript->id))->handle();

        // One report per persona -- three lenses, three reports.
        $this->assertSame(3, ResearchReview::query()->count());

        foreach (ReviewerPersona::cases() as $persona) {
            $this->assertSame(1, ResearchReview::query()
                ->where('persona', $persona->value)
                ->count());
        }

        $this->assertNotNull($manuscript->fresh()->reviews_completed_at);
    }

    public function test_a_report_carries_the_model_the_rubric_and_the_scores(): void
    {
        $this->fakeAi('my-model-v2');

        $manuscript = ResearchManuscript::factory()->underReview()->create([
            'discipline' => 'computing',
        ]);

        ResearchVersion::factory()->create([
            'research_manuscript_id' => $manuscript->id,
        ]);

        (new RunPeerReview($manuscript->id))->handle();

        $review = ResearchReview::query()->firstOrFail();

        // The model is recorded with the report -- a review
        // without the model that wrote it is not reproducible.
        $this->assertSame('my-model-v2', $review->model);

        // And so is the rubric it was scored against.
        $this->assertSame('computing-1.0', $review->rubric_version);
        $this->assertIsArray($review->rubric);
        $this->assertArrayHasKey('criteria', $review->rubric);

        // The scores cover every criterion of that rubric.
        $this->assertArrayHasKey('methodology', $review->scores);
        $this->assertArrayHasKey('reproducibility', $review->scores);

        // The weighted total is on the rubric's own scale.
        $this->assertEqualsWithDelta(4.0, $review->overall_score, 0.01);

        $this->assertSame('minor_revision', $review->recommendation);
        $this->assertNotEmpty($review->summary);
        $this->assertNotEmpty($review->strengths);
        $this->assertNotEmpty($review->weaknesses);
    }

    public function test_a_report_with_a_missing_criterion_is_discarded(): void
    {
        // The fake answers with a score for only ONE of the
        // criteria -- the review must not be stored, because its
        // weighted total would be a lie.
        $this->app->bind(AiClientInterface::class, fn (): AiClientInterface => new class implements AiClientInterface
        {
            public function isAvailable(): bool
            {
                return true;
            }

            public function model(): string
            {
                return 'test-model';
            }

            public function structured(string $system, string $user, array $schema): ?array
            {
                return [
                    'scores' => ['methodology' => 4],
                    'recommendation' => 'accept',
                    'summary' => 'A summary.',
                ];
            }
        });

        $manuscript = ResearchManuscript::factory()->underReview()->create();

        ResearchVersion::factory()->create([
            'research_manuscript_id' => $manuscript->id,
        ]);

        (new RunPeerReview($manuscript->id))->handle();

        $this->assertSame(0, ResearchReview::query()->count());
    }

    public function test_a_report_with_a_score_outside_the_scale_is_discarded(): void
    {
        $this->app->bind(AiClientInterface::class, fn (): AiClientInterface => new class implements AiClientInterface
        {
            public function isAvailable(): bool
            {
                return true;
            }

            public function model(): string
            {
                return 'test-model';
            }

            public function structured(string $system, string $user, array $schema): ?array
            {
                $scores = [];

                foreach (array_keys($schema['properties']['scores']['properties'] ?? []) as $key) {
                    $scores[$key] = 99;
                }

                return [
                    'scores' => $scores,
                    'recommendation' => 'accept',
                    'summary' => 'A summary.',
                ];
            }
        });

        $manuscript = ResearchManuscript::factory()->underReview()->create();

        ResearchVersion::factory()->create([
            'research_manuscript_id' => $manuscript->id,
        ]);

        (new RunPeerReview($manuscript->id))->handle();

        $this->assertSame(0, ResearchReview::query()->count());
    }

    public function test_without_an_ai_provider_the_manuscript_waits_and_is_not_lost(): void
    {
        // No AI key is configured, so the null client answers.
        $this->app->bind(AiClientInterface::class, fn (): AiClientInterface => new class implements AiClientInterface
        {
            public function isAvailable(): bool
            {
                return false;
            }

            public function model(): string
            {
                return 'none';
            }

            public function structured(string $system, string $user, array $schema): ?array
            {
                return null;
            }
        });

        $manuscript = ResearchManuscript::factory()->underReview()->create();

        ResearchVersion::factory()->create([
            'research_manuscript_id' => $manuscript->id,
        ]);

        (new RunPeerReview($manuscript->id))->handle();

        $this->assertSame(0, ResearchReview::query()->count());
        $this->assertNull($manuscript->fresh()->reviews_completed_at);
        $this->assertSame(ManuscriptStatus::UnderReview, $manuscript->fresh()->state);
    }

    public function test_a_persona_that_already_reviewed_the_version_is_not_asked_again(): void
    {
        $this->fakeAi();

        $manuscript = ResearchManuscript::factory()->underReview()->create();

        $version = ResearchVersion::factory()->create([
            'research_manuscript_id' => $manuscript->id,
        ]);

        // One report is already there.
        ResearchReview::factory()->create([
            'research_manuscript_id' => $manuscript->id,
            'research_version_id' => $version->id,
            'persona' => ReviewerPersona::Methodology->value,
        ]);

        (new RunPeerReview($manuscript->id))->handle();

        // The job may be re-run: the persona that already wrote
        // its report keeps it, and the other two write theirs.
        $this->assertSame(3, ResearchReview::query()->count());
        $this->assertSame(1, ResearchReview::query()
            ->where('persona', ReviewerPersona::Methodology->value)
            ->count());
    }

    public function test_the_verification_job_dispatches_the_peer_review_when_it_finishes(): void
    {
        Queue::fake();

        $manuscript = ResearchManuscript::factory()->submitted()->create();

        ResearchVersion::factory()->create([
            'research_manuscript_id' => $manuscript->id,
        ]);

        (new VerifyCitations($manuscript->id))->handle(app(CitationVerifier::class));

        // The pipeline's ORDER lives in the queue: the review is
        // dispatched at the END of the verification, never from
        // the submit action.
        Queue::assertPushed(RunPeerReview::class, function (RunPeerReview $job) use ($manuscript): bool {
            return $job->manuscriptId === $manuscript->id;
        });

        $this->assertNotNull($manuscript->fresh()->citations_verified_at);
        $this->assertSame(ManuscriptStatus::UnderReview, $manuscript->fresh()->state);
    }
}
