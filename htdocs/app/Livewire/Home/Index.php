<?php

declare(strict_types=1);

namespace App\Livewire\Home;

use App\Concerns\InteractsWithTrackLikesAndReposts;
use App\Concerns\InteractsWithTrackPromotion;
use App\Models\Track;
use App\Support\Seo;
use App\Support\SeoContext;
use Illuminate\Contracts\View\View;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithoutUrlPagination;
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
 * @property-read LengthAwarePaginator<int, Track> $tracks
 */
#[Layout('layouts.landing')]
#[Title('Paxianism')]
class Index extends Component
{
    use InteractsWithTrackLikesAndReposts, InteractsWithTrackPromotion;
    use WithoutUrlPagination, WithPagination;

    /**
     * Number of tracks per page. 12 fits a 2-/3-column grid
     * without scrolling on a typical desktop.
     */
    private const PER_PAGE = 12;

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

    public function render(): View
    {
        // The SEO metadata of the front page: the site's own
        // title, the description and the `WebSite` structured data
        // with its search action.
        app(SeoContext::class)->set(Seo::forHomePage(route('home')));

        return view('livewire.home.index', [
            'tracks' => $this->tracks,
        ]);
    }
}
