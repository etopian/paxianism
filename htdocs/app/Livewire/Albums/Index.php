<?php

declare(strict_types=1);

namespace App\Livewire\Albums;

use App\Models\Playlist;
use App\Support\Seo;
use App\Support\SeoContext;
use Illuminate\Contracts\View\View;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * The EXPLORE ALBUMS page (`/albums`).
 *
 * The front page opens with the "Hear what's trending" row, which
 * shows at most twenty curated albums; this page carries the WHOLE
 * curated list (the rest of it included) and, on its second tab,
 * every public album of the platform.
 *
 * Both tabs are public pages on the landing layout: an album is
 * only ever listed when it is public and its persona is not
 * blocked.
 *
 * The tab travels in the query string (`?tab=all`) and the page
 * number with it (`?tab=all&page=2`), so every page has its own
 * URL (see "Pagination" in AGENTS.md).
 *
 * @property-read LengthAwarePaginator<int, Playlist> $albums
 */
#[Layout('layouts.landing')]
#[Title('Albums')]
class Index extends Component
{
    use WithPagination;

    /**
     * Albums per page.
     */
    private const PER_PAGE = 24;

    /**
     * The tabs of the page.
     */
    private const TABS = ['trending', 'all'];

    /**
     * The open tab. Public (it travels in the URL) and therefore
     * untrusted input: anything that is not a known tab falls back
     * to the trending one.
     */
    #[Url(as: 'tab', except: 'trending')]
    public string $tab = 'trending';

    /**
     * Open a tab.
     */
    public function setTab(string $tab): void
    {
        if (! in_array($tab, self::TABS, true)) {
            return;
        }

        $this->tab = $tab;

        // A filter that changes the RESULT SET resets the page --
        // otherwise page 7 of the other tab would show an empty
        // list.
        $this->resetPage();
    }

    /**
     * The same, for a tab that arrives through the URL.
     */
    public function updatedTab(): void
    {
        $this->resetPage();
    }

    /**
     * The albums of the open tab.
     *
     * @return LengthAwarePaginator<int, Playlist>
     */
    #[Computed]
    public function albums(): LengthAwarePaginator
    {
        $query = Playlist::query()
            ->albums()
            ->where('is_public', true)
            // A blocked persona's public content is hidden
            // everywhere else, so it is hidden here too (`Persona`
            // carries no global scope on purpose, see AGENTS.md).
            ->whereHas('persona', fn ($persona) => $persona->whereNull('blocked_at'))
            ->with([
                'persona:id,name,slug',
                'tracks' => fn ($tracks) => $tracks->select('tracks.id', 'tracks.is_public'),
            ]);

        if ($this->tab === 'all') {
            $query->latest('created_at');
        } else {
            $query->trending();
        }

        return $query->paginate(self::PER_PAGE);
    }

    public function render(): View
    {
        // A fixed page of the site: it is in the static part of the
        // sitemap, so it carries its own metadata.
        app(SeoContext::class)->set(Seo::forStaticPage(
            __('Albums'),
            __('Explore the albums of the artists on :app -- the trending releases first.', ['app' => config('app.name')]),
            route('albums.index'),
        ));

        return view('livewire.albums.index', [
            'albums' => $this->albums,
        ]);
    }
}
