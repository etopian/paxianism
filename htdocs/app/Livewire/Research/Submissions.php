<?php

declare(strict_types=1);

namespace App\Livewire\Research;

use App\Models\ResearchManuscript;
use App\Support\Research\ResearchRubrics;
use Illuminate\Contracts\View\View;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * The SUBMISSIONS of the signed-in account at
 * `/research/submissions`.
 *
 * The account's own workbench: every manuscript it submitted,
 * with the state it stands in and how far the pipeline has come
 * (the citations verified? the reviews written?).
 *
 * The published articles are also here -- they are the account's
 * own articles.
 *
 * @property-read LengthAwarePaginator<int, ResearchManuscript> $manuscripts
 * @property-read array<string, array{name: string, description: string}> $disciplines
 */
#[Layout('layouts.landing')]
#[Title('Your submissions')]
class Submissions extends Component
{
    use WithPagination;

    /**
     * The manuscripts a page holds.
     */
    private const PER_PAGE = 12;

    /**
     * Mount the page: the route's middleware requires an
     * account, and the policy answers the same question.
     */
    public function mount(): void
    {
        if (! Gate::forUser(Auth::user())->allows('viewAny', ResearchManuscript::class)) {
            abort(403);
        }
    }

    /**
     * The account's manuscripts.
     *
     * @return LengthAwarePaginator<int, ResearchManuscript>
     */
    #[Computed]
    public function manuscripts(): LengthAwarePaginator
    {
        return ResearchManuscript::query()
            ->where('user_id', Auth::id())
            ->with(['reviews', 'versions'])
            ->latest('created_at')
            ->paginate(self::PER_PAGE);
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
     * Render the page.
     */
    public function render(): View
    {
        return view('livewire.research.submissions', [
            'manuscripts' => $this->manuscripts,
            'disciplines' => $this->disciplines,
        ]);
    }
}
