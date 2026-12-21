<?php

declare(strict_types=1);

namespace App\Livewire\Research\Actions;

use App\Enums\Research\ManuscriptStatus;
use App\Jobs\Research\VerifyCitations;
use App\Models\ResearchManuscript;
use App\Models\ResearchVersion;
use App\Support\Throttle;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * REVISE a research manuscript.
 *
 * A revision is a NEW VERSION, never an edit in place: the
 * manuscript's text is frozen while it is under review, so the
 * only way to change it is to file a revision -- and the revision
 * history is published with the accepted article.
 *
 * The revision:
 *
 *   1. writes a new version (the snapshot plus the author's note
 *      about what changed);
 *   2. moves the manuscript back into the pipeline
 *      (`under_review`);
 *   3. queues the citation verification again -- the new text
 *      may carry new references, and the references are verified
 *      afresh.
 */
class ReviseManuscript
{
    /**
     * The rules a revision has to satisfy.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'abstract' => ['required', 'string', 'max:'.(int) config('research.submission.max_abstract_length', 3000)],
            'bodyMarkdown' => ['required', 'string', 'max:'.(int) config('research.submission.max_body_length', 200000)],
            'changeNote' => ['required', 'string', 'max:2000'],
        ];
    }

    /**
     * File a revision.
     *
     * @param  array<string, mixed>  $data
     */
    public function execute(ResearchManuscript $manuscript, array $data): ResearchVersion
    {
        $userId = Auth::id();

        if ($userId === null) {
            throw ValidationException::withMessages([
                'title' => [__('You must be signed in to revise a manuscript.')],
            ]);
        }

        // The rule lives in the policy: only the author, and
        // only while the manuscript may be revised.
        Gate::forUser(Auth::user())->authorize('update', $manuscript);

        Throttle::hit('research-revision:'.$userId, (int) config('research.submission.revision_rate_limit', 10), 60);

        $validator = Validator::make($data, $this->rules());

        $validator->validate();

        $manuscript->title = (string) $data['title'];
        $manuscript->abstract = (string) $data['abstract'];
        $manuscript->body_markdown = (string) $data['bodyMarkdown'];

        // The manuscript goes back into the pipeline.
        $manuscript->state = ManuscriptStatus::UnderReview;
        $manuscript->citations_verified_at = null;
        $manuscript->reviews_completed_at = null;

        $manuscript->save();

        // The version: the snapshot of what the author sent this
        // time, with the author's own note about the changes.
        $next = ((int) $manuscript->versions()->max('version')) + 1;

        $version = ResearchVersion::create([
            'research_manuscript_id' => $manuscript->id,
            'version' => $next,
            'title' => $manuscript->title,
            'abstract' => $manuscript->abstract,
            'body_markdown' => $manuscript->body_markdown,
            'body_html' => $manuscript->body_html,
            'change_note' => trim((string) $data['changeNote']),
            'user_id' => $userId,
        ]);

        // The references of the new text are verified afresh.
        VerifyCitations::dispatch($manuscript->id);

        return $version;
    }
}
