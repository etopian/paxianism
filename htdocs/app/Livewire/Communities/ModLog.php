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
 * Mod log viewer. Mounted at
 * `/c/{community:slug}/modlog`. Visible to
 * moderators only (Owner / Admin /
 * Moderator) -- 403s for everyone else.
 *
 * The full implementation (paginated list,
 * target rendering, filter by action /
 * actor / date) lands in Phase 6. This
 * stub renders a minimal placeholder so
 * the route exists and the mod sidebar
 * can link to it without 404s during
 * the rest of the build-out.
 */
#[Layout('layouts.landing')]
class ModLog extends Component
{
    #[Locked]
    public Community $community;

    public function mount(Community $community): void
    {
        // The rule lives in the policy (`CommunityPolicy::viewModLog`):
        // the community's moderators may read the audit trail.
        if (! Gate::forUser(auth()->user())->allows('viewModLog', $community)) {
            abort(403);
        }
        $this->community = $community;
    }

    public function render(): View
    {
        $entries = $this->community->modLogEntries()
            ->with('actor')
            ->latest('created_at')
            ->limit(100)
            ->get();

        return view('livewire.communities.modlog', [
            'entries' => $entries,
        ]);
    }
}
