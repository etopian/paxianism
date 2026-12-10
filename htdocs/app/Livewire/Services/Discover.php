<?php

declare(strict_types=1);

namespace App\Livewire\Services;

use App\Models\Service;
use App\Support\SearchEngine;
use App\Support\Seo;
use App\Support\SeoContext;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * The SERVICES DIRECTORY at `/services` --
 * the dedicated services section, with its
 * own search (services ONLY; the general
 * search page stays untouched).
 *
 * Two modes share one page:
 *
 *  - NO query: every PUBLIC service of an
 *    unblocked persona, newest first,
 *    paginated.
 *  - a query: the matching services, via
 *    `SearchEngine::services()` (the
 *    Typesense index with the database
 *    fallback). The result is a capped
 *    collection, not a paginator -- the
 *    general search page behaves the same
 *    way.
 *
 * Layout: `layouts.landing` -- the
 * directory is a public page.
 *
 * @property-read LengthAwarePaginator<int, Service>|Collection<int, Service> $services
 */
#[Layout('layouts.landing')]
#[Title('Services')]
class Discover extends Component
{
    use WithPagination;

    /**
     * Search query, bound to ?q= in the URL.
     */
    #[Url(as: 'q', except: '')]
    public string $query = '';

    private const PER_PAGE = 12;

    /**
     * The longest query we search for. A
     * longer one is truncated instead of
     * being passed on: the query ends up in
     * a search pattern (and in the URL), so
     * an unbounded string means an
     * unbounded scan.
     */
    private const MAX_QUERY_LENGTH = 100;

    /**
     * How many SEARCH results to answer
     * with. The directory listing (no
     * query) is paginated instead.
     */
    private const RESULT_LIMIT = 25;

    /**
     * The search service, resolved lazily:
     * Livewire instantiates a full-page
     * component with `new static`, so a
     * constructor dependency would never be
     * injected.
     */
    private ?SearchEngine $search = null;

    private function search(): SearchEngine
    {
        return $this->search ??= app(SearchEngine::class);
    }

    /**
     * The (trimmed, length-capped) query.
     */
    private function searchQuery(): string
    {
        return mb_substr(trim($this->query), 0, self::MAX_QUERY_LENGTH);
    }

    /**
     * Whether the page is in SEARCH mode.
     */
    #[Computed]
    public function searching(): bool
    {
        return $this->searchQuery() !== '';
    }

    /**
     * The trimmed, capped query, for the
     * "services matching ..." summary line.
     */
    public function searchQueryDisplay(): string
    {
        return $this->searchQuery();
    }

    /**
     * The services on the page: the paginated
     * directory when there is no query, the
     * capped search results otherwise.
     *
     * @return LengthAwarePaginator<int, Service>|Collection<int, Service>
     */
    #[Computed]
    public function services(): LengthAwarePaginator|Collection
    {
        $q = $this->searchQuery();

        if ($q === '') {
            return Service::query()
                ->public()
                ->whereHas('persona', fn ($builder) => $builder->whereNull('blocked_at'))
                ->with('persona:id,name,slug,avatar_path,type')
                ->latest('created_at')
                ->paginate(self::PER_PAGE);
        }

        return $this->search()->services($q, self::RESULT_LIMIT);
    }

    /**
     * A NEW SEARCH starts at the first page: the
     * results of the old search are gone, so
     * page 7 of them would be an empty list.
     */
    public function updatedQuery(): void
    {
        $this->resetPage();
    }

    public function render(): View
    {
        // The directory is one of the site's
        // fixed public pages (it is in the
        // sitemap's static part).
        app(SeoContext::class)->set(Seo::forStaticPage(
            'Services',
            'Services offered by the artists of '.(string) config('app.name', 'Paxianism')
                .': mixing, mastering, session playing, artwork and more.',
            '/services',
        ));

        return view('livewire.services.discover');
    }
}
