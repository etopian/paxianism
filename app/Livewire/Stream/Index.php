<?php

declare(strict_types=1);

namespace App\Livewire\Stream;

use App\Concerns\InteractsWithTrackLikesAndReposts;
use App\Concerns\InteractsWithTrackPromotion;
use App\Models\Track;
use App\Support\Seo;
use App\Support\SeoContext;
use Illuminate\Contracts\View\View;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithoutUrlPagination;
use Livewire\WithPagination;

/**
 * Public discovery feed. Same component powers both `/` and `/stream`
 * so the canonical name (`stream.index`) and the legacy home URL both
 * show the same paginated list.
 *
 * WHAT A VISITOR SEES depends on whether they are signed in:
 *
 *  - a VISITOR (not signed in) sees ONLY the PROMOTED tracks -- the
 *    ones an administrator put on the front page of the logged-out
 *    site (the `promote-tracks` permission). It is the curated face
 *    of the platform.
 *  - a SIGNED-IN user sees the latest public tracks, as before.
 *
 * @property-read LengthAwarePaginator<int, Track> $tracks
 * @property-read bool $showsPromotedOnly
 */
#[Layout('layouts.landing')]
#[Title('Stream')]
class Index extends Component
{
    use InteractsWithTrackLikesAndReposts, InteractsWithTrackPromotion;
    use WithoutUrlPagination, WithPagination;

    /**
     * Number of tracks per page. 12 fits a 2-/3-column grid without
     * scrolling on a typical desktop and also matches the latest-12
     * count the landing page CTA references.
     */
    private const PER_PAGE = 12;

    /**
     * Paginated public tracks. Eager-loads the uploader so the card
     * partial doesn't N+1.
     *
     * A visitor gets the PROMOTED tracks only; a signed-in user gets
     * the latest ones.
     *
     * @return LengthAwarePaginator<int, Track>
     */
    #[Computed]
    public function tracks(): LengthAwarePaginator
    {
        $query = Track::query()
            ->where('is_public', true)
            ->with('persona:id,name,slug,avatar_path,type');

        if ($this->showsPromotedOnly) {
            $query->promoted();
        }

        return $query
            ->latest('created_at')
            ->paginate(self::PER_PAGE);
    }

    /**
     * Whether the feed is the curated one (the logged-out front
     * page) or the "latest tracks" feed.
     */
    #[Computed]
    public function showsPromotedOnly(): bool
    {
        return Auth::check() === false;
    }

    public function render(): View
    {
        // The SEO metadata of the front page. The home page and
        // the stream are the same component, so each one
        // canonicalizes to ITSELF.
        app(SeoContext::class)->set(Seo::forHomePage(
            request()->routeIs('home') ? route('home') : route('stream.index')
        ));

        return view('livewire.stream.index', [
            'tracks' => $this->tracks,
            'showsPromotedOnly' => $this->showsPromotedOnly,
        ]);
    }
}
