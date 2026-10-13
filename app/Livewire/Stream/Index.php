<?php

declare(strict_types=1);

namespace App\Livewire\Stream;

use App\Concerns\InteractsWithTrackLikesAndReposts;
use App\Models\Track;
use Illuminate\Contracts\View\View;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithoutUrlPagination;
use Livewire\WithPagination;

/**
 * Public discovery feed. Same component powers both `/` and `/stream`
 * so the canonical name (`stream.index`) and the legacy home URL both
 * show the same paginated list of latest public tracks.
 *
 * Anonymous and authenticated visitors see the same feed; only the
 * surrounding "Listen now" CTA differs (gated by `auth()->check()` in
 * the view).
 *
 * @property-read LengthAwarePaginator<int, Track> $tracks
 */
#[Layout('layouts.landing')]
#[Title('Stream')]
class Index extends Component
{
    use InteractsWithTrackLikesAndReposts;
    use WithoutUrlPagination, WithPagination;

    /**
     * Number of tracks per page. 12 fits a 2-/3-column grid without
     * scrolling on a typical desktop and also matches the latest-12
     * count the landing page CTA references.
     */
    private const PER_PAGE = 12;

    /**
     * Paginated latest public tracks. Eager-loads the uploader so the
     * card partial doesn't N+1.
     *
     * @return LengthAwarePaginator<int, Track>
     */
    #[Computed]
    public function tracks(): LengthAwarePaginator
    {
        return Track::query()
            ->where('is_public', true)
            ->with('user:id,name,username,avatar_path')
            ->latest('created_at')
            ->paginate(self::PER_PAGE);
    }

    public function render(): View
    {
        return view('livewire.stream.index', [
            'tracks' => $this->tracks,
        ]);
    }
}
