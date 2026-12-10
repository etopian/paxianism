<?php

declare(strict_types=1);

namespace App\Livewire\Articles;

use App\Livewire\Actions\ToggleArticleRepost;
use App\Models\Article;
use App\Models\ArticleRepost;
use App\Models\Persona;
use App\Support\ActingPersona;
use App\Support\ArticleListItem;
use Illuminate\Contracts\View\View;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Public list of a user's articles,
 * rendered at `/p/{persona}/articles`.
 *
 * Two sources are merged:
 *
 *  1. Articles authored by the user,
 *     ordered by `created_at DESC`.
 *     These are the user's "own"
 *     posts.
 *  2. Articles the user has reposted
 *     (rows in `article_reposts`),
 *     joined to the original article
 *     and ordered by the repost's
 *     `created_at DESC`.
 *
 * The user said: "articles should
 * have their own tab on the user's
 * profile sorting by latest" + "the
 * article card should also [allow]
 * any user to repost articles from
 * another user to their own articles
 * tab." So the list is a UNION of
 * "authored" and "reposted" items,
 * each tagged so the card can render
 * an "Original by @username" badge
 * on reposts.
 *
 * Pagination: 12 items per page
 * (matching the existing profile
 * track tabs), via Livewire's
 * `WithPagination`. The page number
 * travels in the URL (`?page=N`), so
 * the page can be reloaded and its
 * link shared.
 *
 * Filter: an optional `?filter=`
 * query param can switch between
 * "all", "originals" (authored
 * only), and "reposts". The default
 * is "all" so the public-facing tab
 * shows a complete picture of the
 * user's articles activity.
 */
#[Layout('layouts.landing')]
#[Title('Articles')]
class Index extends Component
{
    use WithPagination;

    public Persona $persona;

    /**
     * Whether the component renders its own page header ("X's
     * articles" + the "Write article" button).
     *
     * The list is mounted INSIDE the profile (the "Articles"
     * tab), where the profile header already says whose page
     * this is -- the title would be a duplicate.
     */
    public bool $showHeader = true;

    /**
     * Tab filter. Bound to the
     * query string so deep-links
     * to a specific tab work
     * (e.g. /p/alices-persona/articles?
     * filter=reposts).
     *
     * One of: 'all', 'originals',
     * 'reposts'.
     */
    #[Url(as: 'filter', except: 'all')]
    public string $filter = 'all';

    public function mount(Persona $persona): void
    {
        $this->persona = $persona;
    }

    /**
     * The list of items rendered on
     * the page. Each item is an
     * `ArticleListItem` with the
     * common shape the card needs:
     *   - article (Article)
     *   - originalAuthor (Persona) --
     *     the article's author
     *   - repostedBy (Persona|null) --
     *     the persona who reposted
     *     (null for authored items)
     *   - sortAt (Carbon) -- the
     *     timestamp the list is
     *     sorted by (created_at
     *     for authored, repost's
     *     created_at for reposts)
     */
    /**
     * @return LengthAwarePaginator<int, ArticleListItem>
     */
    #[Computed]
    public function items(): LengthAwarePaginator
    {
        $authored = $this->authoredItems();
        $reposted = $this->filter === 'originals' ? collect() : $this->repostedItems();

        $merged = $authored
            ->concat($reposted)
            ->sortByDesc('sortAt')
            ->values();

        $page = Paginator::resolveCurrentPage() ?: 1;
        $perPage = 12;
        $total = $merged->count();

        return new LengthAwarePaginator(
            $merged->forPage($page, $perPage)->values(),
            $total,
            $perPage,
            $page,
            ['path' => Paginator::resolveCurrentPath()],
        );
    }

    /**
     * Articles the user authored.
     *
     * @return Collection<int, ArticleListItem>
     */
    private function authoredItems(): Collection
    {
        if ($this->filter === 'reposts') {
            return collect();
        }

        return Article::query()
            ->public()
            ->where('persona_id', $this->persona->id)
            ->orderByDesc('created_at')
            ->get()
            ->map(fn (Article $article) => new ArticleListItem(
                article: $article,
                originalAuthor: $this->persona,
                repostedBy: null,
                sortAt: $article->created_at,
            ));
    }

    /**
     * Articles the user reposted.
     *
     * @return Collection<int, ArticleListItem>
     */
    private function repostedItems(): Collection
    {
        return ArticleRepost::query()
            ->where('persona_id', $this->persona->id)
            ->with(['article', 'article.persona'])
            ->orderByDesc('created_at')
            ->get()
            ->map(fn (ArticleRepost $repost) => new ArticleListItem(
                article: $repost->article,
                originalAuthor: $repost->article->persona,
                repostedBy: $this->persona,
                sortAt: $repost->created_at,
            ))
            ->filter(fn (ArticleListItem $item) => $item->article->is_public);
    }

    /**
     * The viewer's repost status per
     * article in the current page.
     * Used by the card's "Repost"
     * button to render the right
     * label.
     *
     * @return array<int, bool>
     */
    #[Computed]
    public function viewerRepostedMap(): array
    {
        $viewerPersonaId = ActingPersona::id();
        if ($viewerPersonaId === null) {
            return [];
        }

        $items = $this->items();
        $articleIds = $items->getCollection()->pluck('article.id')->all();

        if ($articleIds === []) {
            return [];
        }

        return ArticleRepost::query()
            ->where('persona_id', $viewerPersonaId)
            ->whereIn('article_id', $articleIds)
            ->pluck('article_id')
            ->mapWithKeys(fn (int $id) => [$id => true])
            ->all();
    }

    /**
     * Invoked by the "Repost" button
     * on a card. Delegates to
     * `ToggleArticleRepost` and
     * refreshes the computed
     * `viewerRepostedMap` so the
     * button label updates.
     */
    public function toggleRepost(int $articleId): void
    {
        $viewerId = Auth::id();
        if ($viewerId === null) {
            return;
        }

        $article = Article::find($articleId);
        if ($article === null) {
            return;
        }

        try {
            (new ToggleArticleRepost)->toggle($article, (int) $viewerId);
        } catch (\LogicException) {
            // Self-repost: silently
            // no-op. The card's Repost
            // button is hidden for
            // the author anyway.
            return;
        }

        // Bust the @Computed cache so
        // the reposts map rebuilds
        // with the new state.
        unset($this->viewerRepostedMap);
        unset($this->items);
    }

    public function render(): View
    {
        return view('livewire.articles.index');
    }
}
