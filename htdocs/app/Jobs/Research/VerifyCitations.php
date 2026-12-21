<?php

declare(strict_types=1);

namespace App\Jobs\Research;

use App\Enums\Research\ManuscriptStatus;
use App\Models\ResearchManuscript;
use App\Support\Research\CitationVerifier;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The CITATION VERIFICATION job.
 *
 * It runs before the peer review and it is what makes the peer
 * review worth something: a reviewer (an AI or a human) cannot
 * tell a hallucinated citation from a real one, so the engine
 * checks the citations FIRST -- against OpenAlex and Crossref --
 * and only then lets the reviewers read the manuscript.
 *
 * The job is queued, so a manuscript with fifty references does
 * not hold the request that submitted it.
 *
 * The ORDER of the pipeline lives here: this job finishes and
 * THEN dispatches the peer review. The queue's own ordering is
 * what guarantees that the review never runs against unverified
 * citations.
 *
 * A failure is logged and the manuscript is left where it is --
 * the editors can re-run the job from the admin panel. The job
 * does NOT throw: a scholarly API being down must not put a
 * manuscript into a failed state that nobody notices.
 */
class VerifyCitations implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    /**
     * The manuscript to verify.
     */
    public function __construct(public readonly int $manuscriptId) {}

    /**
     * The number of times the job may be attempted.
     */
    public int $tries = 2;

    /**
     * The number of seconds the job may run.
     */
    public int $timeout = 300;

    /**
     * Run the verification.
     */
    public function handle(CitationVerifier $verifier): void
    {
        $manuscript = ResearchManuscript::withoutGlobalScopes()->find($this->manuscriptId);

        if ($manuscript === null) {
            return;
        }

        // A manuscript that is no longer in the pipeline (it was
        // withdrawn, or it is already published) is not verified.
        if (! $manuscript->state->isReviewable()) {
            return;
        }

        try {
            $verifier->applyTo($manuscript);
        } catch (Throwable $exception) {
            Log::warning('The citation verification could not be completed.', [
                'manuscript_id' => $manuscript->id,
                'exception' => $exception->getMessage(),
            ]);

            return;
        }

        $manuscript->citations_verified_at = Carbon::now();

        // The manuscript moves on: it is now waiting for the
        // reviewers.
        if ($manuscript->state === ManuscriptStatus::Submitted) {
            $manuscript->state = ManuscriptStatus::UnderReview;
        }

        $manuscript->save();

        // The pipeline's next step: the peer review. It is
        // dispatched HERE -- at the end of the verification --
        // so the queue's ordering guarantees the review never
        // runs against unverified citations.
        RunPeerReview::dispatch($manuscript->id);
    }
}
