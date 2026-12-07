<?php

declare(strict_types=1);

namespace App\Livewire\Library;

use App\Concerns\InteractsWithTrackLikesAndReposts;
use App\Concerns\InteractsWithTrackPromotion;
use App\Models\Track;
use Illuminate\Contracts\View\View;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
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
        // The rule lives in the policy (`TrackPolicy::viewAny`):
        // the library shows the account's OWN content, so every
        // signed-in account may open it -- and nobody else.
        abort_unless(Gate::forUser(Auth::user())->allows('viewAny', Track::class), 403);
    }

    /**
     * The ACCOUNT's uploads, both public and private, newest first.
     *
     * Tracks belong to personas, but the library is the account's
     * workbench: it lists every track the account uploaded
     * (`uploaded_by` provenance), across all the personas it
     * manages.
     *
     * @return LengthAwarePaginator<int, Track>
     */
    #[Computed]
    public function tracks(): LengthAwarePaginator
    {
        // The `persona_not_blocked` scope is dropped: this page is
        // the account's OWN uploads, and the owner of a blocked
        // persona must still reach their content (the same way a
        // suspended account's data stays reachable to itself).
        return Track::query()
            ->withoutGlobalScope('persona_not_blocked')
            ->where('uploaded_by', Auth::id())
            ->with('persona:id,name,slug,avatar_path,type,blocked_at')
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
