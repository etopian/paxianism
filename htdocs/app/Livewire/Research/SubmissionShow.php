<?php

declare(strict_types=1);

namespace App\Livewire\Research;

use App\Enums\Research\ManuscriptStatus;
use App\Livewire\Research\Actions\ReviseManuscript;
use App\Models\ResearchManuscript;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * The SUBMISSION DETAIL at `/research/submissions/{id}`.
 *
 * The author's view of one manuscript: its state, the citations
 * with their verification state, the reviews that were written
 * about it, and -- when the editors asked for changes -- the
 * form that files the revision.
 *
 * The revision is a NEW VERSION, never an edit in place: the
 * manuscript's text is frozen while it is under review, and the
 * revision history is published with the accepted article.
 *
 * @property-read ResearchManuscript $manuscript
 * @property-read list<array<string, mixed>> $citations
 * @property-read list<array<string, mixed>> $problemCitations
 * @property-read array{used: bool, tools: list<array{name: string, version: string, purpose: string}>, statement: string} $disclosure
 * @property-read bool $canRevise
 */
#[Layout('layouts.landing')]
#[Title('Submission')]
class SubmissionShow extends Component
{
    /**
     * The manuscript the page shows.
     *
     * It is LOCKED: the browser may not hand a different
     * manuscript to the component.
     */
    #[Locked]
    public ResearchManuscript $manuscript;

    /**
     * The body of the revision (markdown).
     */
    public string $revisionBody = '';

    /**
     * The abstract of the revision.
     */
    public string $revisionAbstract = '';

    /**
     * The title of the revision.
     */
    public string $revisionTitle = '';

    /**
     * The author's note about what changed.
     */
    public string $revisionNote = '';

    /**
     * Whether the revision form is open.
     */
    public bool $showRevisionForm = false;

    /**
     * Mount the page.
     */
    public function mount(ResearchManuscript $manuscript): void
    {
        if (! Gate::forUser(auth()->user())->allows('view', $manuscript)) {
            abort(404);
        }

        $this->manuscript = $manuscript->load(['versions', 'reviews', 'user']);

        $this->revisionTitle = $manuscript->title;
        $this->revisionAbstract = $manuscript->abstract;
        $this->revisionBody = $manuscript->body_markdown;
    }

    /**
     * The citations of the manuscript.
     *
     * @return list<array<string, mixed>>
     */
    #[Computed]
    public function citations(): array
    {
        return $this->manuscript->citationRows();
    }

    /**
     * The citations that need the author's attention.
     *
     * @return list<array<string, mixed>>
     */
    #[Computed]
    public function problemCitations(): array
    {
        return $this->manuscript->problemCitations();
    }

    /**
     * The AI-authorship disclosure.
     *
     * @return array{used: bool, tools: list<array{name: string, version: string, purpose: string}>, statement: string}
     */
    #[Computed]
    public function disclosure(): array
    {
        return $this->manuscript->disclosure();
    }

    /**
     * Whether the author may file a revision right now.
     */
    #[Computed]
    public function canRevise(): bool
    {
        return Gate::forUser(Auth::user())->allows('update', $this->manuscript)
            && $this->manuscript->state === ManuscriptStatus::RevisionRequested;
    }

    /**
     * Open the revision form.
     */
    public function openRevisionForm(): void
    {
        if (! $this->canRevise) {
            return;
        }

        $this->showRevisionForm = true;
    }

    /**
     * Close the revision form.
     */
    public function closeRevisionForm(): void
    {
        $this->showRevisionForm = false;
    }

    /**
     * File the revision.
     */
    public function saveRevision(): void
    {
        $action = new ReviseManuscript;

        $action->execute($this->manuscript, [
            'title' => $this->revisionTitle,
            'abstract' => $this->revisionAbstract,
            'bodyMarkdown' => $this->revisionBody,
            'changeNote' => $this->revisionNote,
        ]);

        $this->showRevisionForm = false;
        $this->revisionNote = '';

        $this->manuscript->refresh()->load(['versions', 'reviews']);
    }

    /**
     * Render the page.
     */
    public function render(): View
    {
        return view('livewire.research.submission-show', [
            'manuscript' => $this->manuscript,
            'citations' => $this->citations,
            'problemCitations' => $this->problemCitations,
            'disclosure' => $this->disclosure,
            'canRevise' => $this->canRevise,
        ]);
    }
}
