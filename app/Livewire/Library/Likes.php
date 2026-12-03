<?php

declare(strict_types=1);

namespace App\Livewire\Library;

use App\Concerns\InteractsWithTrackLikesAndReposts;
use App\Concerns\InteractsWithTrackPromotion;
use App\Models\Track;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithoutUrlPagination;
use Livewire\WithPagination;

/**
 * Authenticated user's liked tracks. The `likes` relation on User is
 * a BelongsToMany through the `likes` table, ordered by the pivot's
 * `created_at` so the most recently liked tracks appear first.
 *
 * @property-read LengthAwarePaginator<int, Track&object{pivot: Pivot}> $tracks
 */
#[Layout('layouts.app')]
#[Title('Your likes')]
class Likes extends Component
{
    use InteractsWithTrackLikesAndReposts, InteractsWithTrackPromotion;
    use WithoutUrlPagination, WithPagination;

    private const PER_PAGE = 12;

    public function mount(): void
    {
        if (Auth::id() === null) {
            abort(403);
        }
    }

    /**
     * Tracks the authed user has liked, newest-like first. Each Track
     * carries a `pivot` attribute from the `likes` table because the
     * relation is `belongsToMany`.
     *
     * @return LengthAwarePaginator<int, Track&object{pivot: Pivot}>
     */
    #[Computed]
    public function tracks(): LengthAwarePaginator
    {
        return Auth::user()
            ->likes()
            ->with('user:id,name,username,avatar_path')
            ->orderByPivot('created_at', 'desc')
            ->paginate(self::PER_PAGE);
    }

    public function render(): View
    {
        return view('livewire.library.likes', [
            'tracks' => $this->tracks,
        ]);
    }
}
