<?php

declare(strict_types=1);

namespace App\Livewire\Home;

use App\Concerns\InteractsWithTrackLikesAndReposts;
use App\Concerns\InteractsWithTrackPromotion;
use App\Models\Playlist;
use App\Models\Track;
use App\Support\Seo;
use App\Support\SeoContext;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * The FRONT PAGE -- the face of the platform the visitors see
 * before they sign in (`/`).
 *
 * It shows the CURATED list: the PROMOTED tracks, in the order
 * the administrator set on the admin page (`/admin/promoted`).
 * The feed of the latest tracks lives on its own page
 * (`/stream`, `App\Livewire\Stream\Index`).
 *
 * The query is deliberately narrow:
 *
 *  - `is_public = true` -- a private track on the front page would
 *    leak exactly what its owner asked to keep private;
 *  - `is_promoted = true` -- the curated list;
 *  - the `processed` global scope hides the tracks whose waveform
 *    is not ready yet;
 *  - the `persona_not_blocked` global scope hides the tracks of a
 *    blocked persona.
 *
 * A signed-in visitor gets the same curated list WITHOUT the
 * mission hero -- the hero is written for the visitor who has not
 * signed in yet.
 *
 * The page opens with the "Hear what's trending" row -- the
 * curated ALBUMS an administrator put there (`/admin/trending`) --
 * above everything else. The row is capped at twenty albums; the
 * rest of the list lives on the explore page (`/albums`).
 *
 * @property-read LengthAwarePaginator<int, Track> $tracks
 * @property-read Collection<int, Playlist> $trendingAlbums
 */
#[Layout('layouts.landing')]
#[Title('Paxianism')]
class Index extends Component
{
    use InteractsWithTrackLikesAndReposts, InteractsWithTrackPromotion;
    use WithPagination;

    /**
     * Number of tracks per page. 12 fits a 2-/3-column grid
     * without scrolling on a typical desktop.
     */
    private const PER_PAGE = 12;

    /**
     * How many albums the "Hear what's trending" row of the front
     * page shows. The rest of the curated list stays on the
     * explore page (`/albums`), which carries them all.
     */
    private const TRENDING_LIMIT = 20;

    /**
     * The curated list: the promoted tracks, in the
     * administrator's order. Eager-loads the uploader so the card
     * partial doesn't N+1.
     *
     * @return LengthAwarePaginator<int, Track>
     */
    #[Computed]
    public function tracks(): LengthAwarePaginator
    {
        return Track::query()
            ->where('is_public', true)
            ->promoted()
            ->with('persona:id,name,slug,avatar_path,type')
            ->paginate(self::PER_PAGE);
    }

    /**
     * The "Hear what's trending" row: the curated albums, in the
     * administrator's order (`/admin/trending`).
     *
     * The query is deliberately narrow:
     *
     *  - `is_album = true` -- the row is a row of releases;
     *  - `is_trending = true` -- the curated list;
     *  - `is_public = true` -- a private album in the row would
     *    leak exactly what its owner asked to keep private;
     *  - the persona is not BLOCKED -- a blocked persona's public
     *    content is hidden everywhere else, so it is hidden here
     *    too (`Persona` carries no global scope on purpose, see
     *    AGENTS.md).
     *
     * The tracks are eager-loaded (only the columns the tile needs)
     * so the play button of a tile does not cost a query per album.
     *
     * @return Collection<int, Playlist>
     */
    #[Computed]
    public function trendingAlbums(): Collection
    {
        return Playlist::query()
            ->albums()
            ->trending()
            ->where('is_public', true)
            ->whereHas('persona', fn ($query) => $query->whereNull('blocked_at'))
            ->with([
                'persona:id,name,slug',
                'tracks' => fn ($query) => $query->select('tracks.id', 'tracks.is_public'),
            ])
            ->limit(self::TRENDING_LIMIT)
            ->get();
    }

    public function render(): View
    {
        // The SEO metadata of the front page: the site's own
        // title, the description and the `WebSite` structured data
        // with its search action.
        app(SeoContext::class)->set(Seo::forHomePage(route('home')));

        return view('livewire.home.index', [
            'tracks' => $this->tracks,
            'trendingAlbums' => $this->trendingAlbums,
        ]);
    }
}
