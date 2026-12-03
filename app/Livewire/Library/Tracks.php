<?php

declare(strict_types=1);

namespace App\Livewire\Library;

use App\Concerns\InteractsWithTrackLikesAndReposts;
use App\Concerns\InteractsWithTrackPromotion;
use App\Models\Track;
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
 * Authenticated user's own tracks (both public and private). The route
 * layer enforces the `auth` middleware; this component asserts again
 * defensively and bails with 403 if somehow reached unauthenticated.
 *
 * @property-read LengthAwarePaginator<int, Track> $tracks
 */
#[Layout('layouts.app')]
#[Title('Your tracks')]
class Tracks extends Component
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
     * The authed user's tracks, both public and private, newest first.
     *
     * @return LengthAwarePaginator<int, Track>
     */
    #[Computed]
    public function tracks(): LengthAwarePaginator
    {
        return Auth::user()
            ->tracks()
            ->with('user:id,name,username,avatar_path')
            ->latest('created_at')
            ->paginate(self::PER_PAGE);
    }

    public function render(): View
    {
        return view('livewire.library.tracks', [
            'tracks' => $this->tracks,
        ]);
    }
}
