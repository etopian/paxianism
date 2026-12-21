<?php

declare(strict_types=1);

namespace App\Livewire\Research;

use App\Models\ResearchManuscript;
use App\Support\Research\ResearchRubrics;
use App\Support\SearchEngine;
use App\Support\Seo;
use App\Support\SeoContext;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * The JOURNAL INDEX at `/research`.
 *
 * The front door of the scholarly publishing engine: the
 * masthead, the tracks the journal runs, and the published
 * articles.
 *
 * The articles are the published ones only -- an unpublished
 * manuscript is its author's business and the editors'.
 *
 * The page number travels in the URL (`?page=N`), so every page
 * has its own address and can be shared (see "Pagination" in
 * AGENTS.md).
 *
 * @property-read LengthAwarePaginator<int, ResearchManuscript>|Collection<int, ResearchManuscript> $articles
 * @property-read array<string, array{name: string, description: string}> $disciplines
 * @property-read int $articleCount
 * @property-read bool $isSearching
 */
#[Layout('layouts.landing')]
#[Title('Research')]
class Index extends Component
{
    use WithPagination;

    /**
     * The articles a page holds.
     */
    private const PER_PAGE = 12;

    /**
     * The track the list is filtered by.
     *
     * It travels in the URL (`?discipline=computing`), so a
     * filtered list can be shared and reloaded.
     */
    #[Url(as: 'discipline', except: '')]
    public string $discipline = '';

    /**
     * The search query.
     *
     * It travels in the URL (`?q=...`), like every other search
     * on the platform.
     */
    #[Url(as: 'q', except: '')]
    public string $query = '';

    /**
     * The longest query we search for. A longer one is truncated
     * instead of being passed on: the query ends up in a search
     * pattern (and in the URL), so an unbounded string means an
     * unbounded scan.
     */
    private const MAX_QUERY_LENGTH = 100;

    /**
     * How many SEARCH results are answered with. The listing
     * (no query) is paginated instead.
     */
    private const RESULT_LIMIT = 25;

    /**
     * The published articles.
     *
     * Without a query it is the paginated listing; with one it
     * is the matching articles (a capped collection, like the
     * other search pages).
     *
     * @return LengthAwarePaginator<int, ResearchManuscript>|Collection<int, ResearchManuscript>
     */
    #[Computed]
    public function articles(): LengthAwarePaginator|Collection
    {
        $query = mb_substr(trim($this->query), 0, self::MAX_QUERY_LENGTH);

        if ($query !== '') {
            return $this->search()->researchArticles($query, self::RESULT_LIMIT);
        }

        $builder = ResearchManuscript::query()
            ->published()
            ->with('user:id,name,username');

        if ($this->discipline !== '' && array_key_exists($this->discipline, $this->disciplines())) {
            $builder->where('discipline', $this->discipline);
        }

        return $builder
            ->latest('published_at')
            ->latest('id')
            ->paginate(self::PER_PAGE);
    }

    /**
     * The search service.
     *
     * It is resolved lazily: Livewire instantiates a full-page
     * component with `new static`, so a constructor dependency
     * would never be injected.
     */
    private ?SearchEngine $search = null;

    /**
     * The search service.
     */
    private function search(): SearchEngine
    {
        return $this->search ??= app(SearchEngine::class);
    }

    /**
     * Whether the list is a search result rather than the
     * paginated listing.
     */
    #[Computed]
    public function isSearching(): bool
    {
        return mb_substr(trim($this->query), 0, self::MAX_QUERY_LENGTH) !== '';
    }

    /**
     * A filter that changes the RESULT SET resets the page.
     */
    public function updatedQuery(): void
    {
        $this->resetPage();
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
     * How many articles the journal has published.
     */
    #[Computed]
    public function articleCount(): int
    {
        return (int) Cache::remember(
            'research:article-count',
            now()->addMinutes(10),
            static fn (): int => ResearchManuscript::query()->published()->count(),
        );
    }

    /**
     * The same, for a track.
     */
    #[Computed]
    public function disciplineCount(string $discipline): int
    {
        return ResearchManuscript::query()
            ->published()
            ->where('discipline', $discipline)
            ->count();
    }

    /**
     * Filter the list by a track.
     */
    public function setDiscipline(string $discipline): void
    {
        // An unknown track is ignored -- the field is public, so
        // it is untrusted input.
        if ($discipline !== '' && ! array_key_exists($discipline, $this->disciplines())) {
            return;
        }

        $this->discipline = $discipline;

        // A filter that changes the RESULT SET resets the page.
        $this->resetPage();
    }

    /**
     * Render the page.
     */
    public function render(): View
    {
        app(SeoContext::class)->set(Seo::forStaticPage(
            (string) config('research.journal.name'),
            __(':journal -- open-access, AI-reviewed scholarly publishing.', [
                'journal' => (string) config('research.journal.name'),
            ]),
            route('research.index'),
        ));

        return view('livewire.research.index', [
            'articles' => $this->articles,
            'disciplines' => $this->disciplines,
            'articleCount' => $this->articleCount,
            'isSearching' => $this->isSearching,
        ]);
    }
}
