<?php

declare(strict_types=1);

namespace App\Jobs\Research;

use App\Enums\Research\ReviewerPersona;
use App\Models\ResearchManuscript;
use App\Models\ResearchReview;
use App\Models\ResearchVersion;
use App\Support\Research\Ai\AiClientInterface;
use App\Support\Research\Ai\PeerReviewer;
use App\Support\Research\ResearchRubrics;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The PEER REVIEW job.
 *
 * A manuscript is reviewed by THREE reviewer personas -- the
 * methodology, the literature and the clarity one -- and each of
 * them writes its OWN report. Three independent lenses produce
 * three independent reports, and a reader can see where the
 * reviewers disagreed.
 *
 * The personas run as three SEPARATE jobs, so the queue's
 * concurrency decides how many reviews run at the same time --
 * which is what "in parallel" means for a queue.
 *
 * Every report carries the model that wrote it and the rubric it
 * was scored against, because a score without the criteria it
 * was measured against is meaningless. Both are published with
 * the report.
 *
 * WITHOUT an AI provider there is no reviewer: the job leaves
 * the manuscript waiting, and the editors see that it is waiting
 * for a reviewer. The manuscript is never lost.
 */
class RunPeerReview implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    /**
     * The manuscript to review.
     */
    public function __construct(public readonly int $manuscriptId) {}

    /**
     * The number of times the job may be attempted.
     */
    public int $tries = 1;

    /**
     * The number of seconds the job may run.
     */
    public int $timeout = 600;

    /**
     * Run the review.
     */
    public function handle(): void
    {
        $manuscript = ResearchManuscript::withoutGlobalScopes()->find($this->manuscriptId);

        if ($manuscript === null) {
            return;
        }

        // The citations have to be verified BEFORE the review:
        // a reviewer cannot tell a hallucinated citation from a
        // real one, so the manuscript waits for the verifier.
        if ($manuscript->citations_verified_at === null) {
            Log::info('The peer review waits for the citation verification.', [
                'manuscript_id' => $manuscript->id,
            ]);

            return;
        }

        $version = $manuscript->currentVersion();

        if (! $version instanceof ResearchVersion) {
            return;
        }

        // The client is resolved THROUGH the container, so a
        // deployment (or a test) that binds its own client wins
        // over the configured default.
        $reviewer = new PeerReviewer(
            app(AiClientInterface::class),
            app(ResearchRubrics::class),
        );

        if (! $reviewer->isAvailable()) {
            Log::info('There is no reviewer available for this manuscript.', [
                'manuscript_id' => $manuscript->id,
            ]);

            return;
        }

        $completed = 0;

        foreach (ReviewerPersona::cases() as $persona) {
            // A persona that already reviewed THIS version is not
            // asked again: the job may be re-run.
            $existing = ResearchReview::query()
                ->where('research_manuscript_id', $manuscript->id)
                ->where('research_version_id', $version->id)
                ->where('persona', $persona->value)
                ->exists();

            if ($existing) {
                $completed++;

                continue;
            }

            try {
                $report = $reviewer->review($manuscript, $version, $persona);
            } catch (Throwable $exception) {
                Log::warning('A reviewer could not finish its report.', [
                    'manuscript_id' => $manuscript->id,
                    'persona' => $persona->value,
                    'exception' => $exception->getMessage(),
                ]);

                continue;
            }

            if ($report === null) {
                continue;
            }

            ResearchReview::create([
                ...$report,
                'research_manuscript_id' => $manuscript->id,
                'research_version_id' => $version->id,
            ]);

            $completed++;
        }

        // The review is finished when every persona has a report.
        if ($completed === count(ReviewerPersona::cases())) {
            $manuscript->reviews_completed_at = Carbon::now();
            $manuscript->save();
        }
    }
}
