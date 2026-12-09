<?php

declare(strict_types=1);

namespace App\Livewire\Tags;

use App\Concerns\InteractsWithTrackLikesAndReposts;
use App\Concerns\InteractsWithTrackPromotion;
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
 * Facet view: all public tracks tagged with `{tag}`. Stored on the
 * Track model as a JSON array column; the LIKE is on the JSON text
 * which is fine for small libraries. For production we'd want a
 * separate `tags` table or a Postgres `GIN` index on the JSON.
 *
 * @property-read LengthAwarePaginator<int, Track> $tracks
 */
#[Layout('layouts.landing')]
#[Title('Tag')]
class Show extends Component
{
    // `WithoutUrlPagination` + `WithPagination`: paging the tag's
    // track list is a Livewire `gotoPage` round trip -- the list
    // re-renders in place instead of following a plain
    // `<a href="?page=N">` link and reloading the whole page
    // (the old behaviour, which the tag facet shared with the
    // old profile tabs).
    use InteractsWithTrackLikesAndReposts, InteractsWithTrackPromotion;
    use WithoutUrlPagination, WithPagination;

    public string $tag;

    private const PER_PAGE = 12;

    public function mount(string $tag): void
    {
        $this->tag = $tag;
    }

    /**
     * @return LengthAwarePaginator<int, Track>
     */
    #[Computed]
    public function tracks(): LengthAwarePaginator
    {
        return Track::query()
            ->where('is_public', true)
            ->whereJsonContains('tags', $this->tag)
            ->with('persona:id,name,slug,avatar_path,type')
            ->latest('created_at')
            ->paginate(self::PER_PAGE);
    }

    public function render(): View
    {
        return view('livewire.tags.show', [
            'tracks' => $this->tracks,
        ]);
    }
}
