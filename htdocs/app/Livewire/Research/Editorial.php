<?php

declare(strict_types=1);

namespace App\Livewire\Research;

use App\Enums\Research\EditorialDecision;
use App\Enums\Research\ManuscriptStatus;
use App\Livewire\Research\Actions\DecideManuscript;
use App\Models\ResearchManuscript;
use App\Support\Research\ResearchRubrics;
use Illuminate\Contracts\View\View;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * The EDITORIAL QUEUE at `/research/editorial`.
 *
 * The editors' desk: every manuscript in the pipeline, what
 * state it stands in, and what the pipeline has found so far
 * (the citations that do not resolve, the reviewers' scores).
 *
 * The decision (accept, request revisions, reject) and the
 * publishing are the two mutations of the desk. Both go through
 * the action behind them, which re-checks the permission on the
 * server -- the button being visible is not the check.
 *
 * @property-read LengthAwarePaginator<int, ResearchManuscript> $manuscripts
 * @property-read array<string, array{name: string, description: string}> $disciplines
 */
#[Layout('layouts.landing')]
#[Title('Editorial queue')]
class Editorial extends Component
{
    use WithPagination;

    /**
     * The manuscripts a page holds.
     */
    private const PER_PAGE = 15;

    /**
     * The state the queue is filtered by.
     *
     * It travels in the URL, so a filtered queue can be shared.
     */
    #[Url(as: 'state', except: '')]
    public string $state = '';

    /**
     * The manuscript the decision modal is open for.
     */
    #[Locked]
    public ?int $decidingManuscriptId = null;

    /**
     * The decision the editor is about to record.
     */
    public string $decision = EditorialDecision::MajorRevision->value;

    /**
     * The editor's note.
     */
    public string $decisionNote = '';

    /**
     * Mount the page: only the editors may open the desk.
     */
    public function mount(): void
    {
        if (! Gate::forUser(Auth::user())->allows('viewQueue', ResearchManuscript::class)) {
            abort(403);
        }
    }

    /**
     * The manuscripts in the queue.
     *
     * @return LengthAwarePaginator<int, ResearchManuscript>
     */
    #[Computed]
    public function manuscripts(): LengthAwarePaginator
    {
        $query = ResearchManuscript::query()
            ->with(['user:id,name,username', 'reviews', 'versions']);

        // The queue shows the manuscripts that are still in the
        // pipeline. The published ones have their own list.
        if ($this->state !== '' && ManuscriptStatus::tryFrom($this->state) !== null) {
            $query->where('state', $this->state);
        } else {
            $query->whereIn('state', [
                ManuscriptStatus::Submitted->value,
                ManuscriptStatus::UnderReview->value,
                ManuscriptStatus::RevisionRequested->value,
                ManuscriptStatus::Accepted->value,
                ManuscriptStatus::Rejected->value,
            ]);
        }

        return $query->latest('submitted_at')->latest('id')->paginate(self::PER_PAGE);
    }

    /**
     * The tracks the journal runs.
     *
     * @return array<string, array{name: string, description: string}>
     */
    #[Computed]
    public function disciplines(): array
    {
        return app(ResearchRubrics::class)->disciplines();
    }

    /**
     * The manuscript the decision modal is open for.
     */
    public function decidingManuscript(): ?ResearchManuscript
    {
        if ($this->decidingManuscriptId === null) {
            return null;
        }

        return ResearchManuscript::find($this->decidingManuscriptId);
    }

    /**
     * Open the decision modal.
     */
    public function openDecision(int $manuscriptId): void
    {
        $manuscript = ResearchManuscript::find($manuscriptId);

        if ($manuscript === null) {
            return;
        }

        // The rule lives in the policy.
        Gate::forUser(Auth::user())->authorize('decide', $manuscript);

        $this->decidingManuscriptId = $manuscript->id;
        $this->decision = EditorialDecision::MajorRevision->value;
        $this->decisionNote = '';
    }

    /**
     * Close the decision modal.
     */
    public function closeDecision(): void
    {
        $this->decidingManuscriptId = null;
        $this->decisionNote = '';
    }

    /**
     * Record the decision.
     */
    public function recordDecision(): void
    {
        $manuscript = $this->decidingManuscript();

        if ($manuscript === null) {
            return;
        }

        $action = new DecideManuscript;

        $action->execute($manuscript, [
            'decision' => $this->decision,
            'note' => $this->decisionNote,
        ]);

        $this->closeDecision();

        $this->resetPage();
    }

    /**
     * Publish an accepted manuscript.
     */
    public function publish(int $manuscriptId): void
    {
        $manuscript = ResearchManuscript::find($manuscriptId);

        if ($manuscript === null) {
            return;
        }

        $action = new DecideManuscript;

        $action->publish($manuscript);

        $this->resetPage();
    }

    /**
     * Filter the queue by a state.
     */
    public function setState(string $state): void
    {
        if ($state !== '' && ManuscriptStatus::tryFrom($state) === null) {
            return;
        }

        $this->state = $state;

        $this->resetPage();
    }

    /**
     * Render the page.
     */
    public function render(): View
    {
        return view('livewire.research.editorial', [
            'manuscripts' => $this->manuscripts,
            'disciplines' => $this->disciplines,
            'decidingManuscript' => $this->decidingManuscript(),
        ]);
    }
}
