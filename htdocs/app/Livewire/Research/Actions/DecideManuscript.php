<?php

declare(strict_types=1);

namespace App\Livewire\Research\Actions;

use App\Enums\Research\EditorialDecision;
use App\Enums\Research\ManuscriptStatus;
use App\Models\ResearchManuscript;
use App\Support\Research\ResearchDoi;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * The EDITORIAL DECISION.
 *
 * The decision belongs to the editors: they accept a manuscript,
 * send it back for revisions or reject it. The decision and its
 * note are part of the published transparency record -- a reader
 * sees not only WHAT the reviewers said but what the editors DID
 * about it.
 *
 * The three outcomes:
 *
 *   accept / minor_revision -- the manuscript is accepted. It may
 *       be published straight away.
 *   major_revision -- it goes back to its author, who may file a
 *       revision (see `ReviseManuscript`).
 *   reject -- it is closed.
 *
 * The decision never publishes by itself: publishing is its own
 * action, so an editor can accept a manuscript and publish it
 * later.
 */
class DecideManuscript
{
    /**
     * The rules a decision has to satisfy.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'decision' => ['required', 'string', 'in:accept,minor_revision,major_revision,reject'],
            'note' => ['nullable', 'string', 'max:5000'],
        ];
    }

    /**
     * Record a decision.
     *
     * @param  array<string, mixed>  $data
     */
    public function execute(ResearchManuscript $manuscript, array $data): EditorialDecision
    {
        $user = Auth::user();

        if ($user === null) {
            throw ValidationException::withMessages([
                'decision' => [__('You must be signed in to decide on a manuscript.')],
            ]);
        }

        // The rule lives in the policy: only the editors decide.
        Gate::forUser($user)->authorize('decide', $manuscript);

        $validator = Validator::make($data, $this->rules());

        $validator->validate();

        $decision = EditorialDecision::from((string) $data['decision']);

        // A published manuscript is a fact by now -- it cannot
        // be decided on again.
        if ($manuscript->isPublished()) {
            throw ValidationException::withMessages([
                'decision' => [__('A published manuscript cannot be decided on again.')],
            ]);
        }

        $manuscript->decision = $decision;
        $manuscript->decision_note = trim((string) ($data['note'] ?? ''));
        $manuscript->decided_at = Carbon::now();
        $manuscript->decided_by = $user->id;

        $manuscript->state = match (true) {
            $decision === EditorialDecision::Reject => ManuscriptStatus::Rejected,
            $decision->requestsRevision() => ManuscriptStatus::RevisionRequested,
            default => ManuscriptStatus::Accepted,
        };

        $manuscript->save();

        return $decision;
    }

    /**
     * PUBLISH a manuscript.
     *
     * A published manuscript has a DOI, a date and a permanent
     * URL -- and it is free for everybody to read (the license
     * is CC-BY 4.0 by default).
     */
    public function publish(ResearchManuscript $manuscript): ResearchManuscript
    {
        $user = Auth::user();

        if ($user === null) {
            throw ValidationException::withMessages([
                'title' => [__('You must be signed in to publish a manuscript.')],
            ]);
        }

        Gate::forUser($user)->authorize('publish', $manuscript);

        // Only an ACCEPTED manuscript may be published.
        if ($manuscript->state !== ManuscriptStatus::Accepted) {
            throw ValidationException::withMessages([
                'title' => [__('Only an accepted manuscript can be published.')],
            ]);
        }

        if ($manuscript->doi === null || $manuscript->doi === '') {
            $manuscript->doi = ResearchDoi::forSlug($manuscript->slug);
        }

        $manuscript->state = ManuscriptStatus::Published;
        $manuscript->published_at = Carbon::now();
        $manuscript->save();

        return $manuscript;
    }
}
