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
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithoutUrlPagination;
use Livewire\WithPagination;

/**
 * The STREAM -- the feed of the latest public tracks (`/stream`).
 *
 * It is the discovery feed of the signed-in user (the header's
 * "Stream" item points at it). The CURATED list the visitors see
 * before they sign in lives on its own page: the front page
 * (`/`, `App\Livewire\Home\Index`), which shows the promoted
 * tracks only.
 *
 * @property-read LengthAwarePaginator<int, Track> $tracks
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
     * The latest public tracks. Eager-loads the uploader so the
     * card partial doesn't N+1.
     *
     * @return LengthAwarePaginator<int, Track>
     */
    #[Computed]
    public function tracks(): LengthAwarePaginator
    {
        return Track::query()
            ->where('is_public', true)
            ->with('persona:id,name,slug,avatar_path,type')
            ->latest('created_at')
            ->paginate(self::PER_PAGE);
    }

    public function render(): View
    {
        // The SEO metadata of the stream page: the front page's own
        // metadata (the site description and the structured data),
        // but canonicalized to ITSELF -- the stream is a page of
        // its own now.
        app(SeoContext::class)->set(Seo::forHomePage(route('stream.index')));

        return view('livewire.stream.index', [
            'tracks' => $this->tracks,
        ]);
    }
}
