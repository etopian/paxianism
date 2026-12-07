<?php

declare(strict_types=1);

namespace App\Livewire\Communities;

use App\Models\Community;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Banned user list. Mounted at
 * `/c/{community:slug}/banned`. Visible
 * to moderators only (Owner / Admin /
 * Moderator) -- 403s for everyone else.
 *
 * The full implementation (unban action,
 * filter by reason, expiry display) lands
 * in Phase 6. This stub renders the
 * non-expired bans so the route exists.
 */
#[Layout('layouts.landing')]
class Banned extends Component
{
    #[Locked]
    public Community $community;

    public function mount(Community $community): void
    {
        // The rule lives in the policy (`CommunityPolicy::viewBanned`):
        // the community's admins may read the ban list.
        if (! Gate::forUser(auth()->user())->allows('viewBanned', $community)) {
            abort(403);
        }
        $this->community = $community;
    }

    public function render(): View
    {
        $bans = $this->community->bans()
            ->with(['user', 'banner'])
            ->where(function ($q): void {
                $q->whereNull('expires_at')
                    ->orWhere('expires_at', '>', now());
            })
            ->latest('created_at')
            ->get();

        return view('livewire.communities.banned', [
            'bans' => $bans,
        ]);
    }
}
