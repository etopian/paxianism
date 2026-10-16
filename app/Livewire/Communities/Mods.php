<?php

declare(strict_types=1);

namespace App\Livewire\Communities;

use App\Models\Community;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Public list of moderators for a community.
 * Mounted at `/c/{community:slug}/mods`.
 * Visible to anyone (guests and authed users
 * alike) -- it's a public-facing page.
 *
 * The full implementation (search, pagination,
 * sort by role) lands in Phase 6 alongside the
 * mod-management UI. This stub renders a
 * minimal list so the route exists and the
 * community sidebar can link to it without 404s
 * during the rest of the build-out.
 */
#[Layout('layouts.landing')]
class Mods extends Component
{
    public Community $community;

    public function render(): View
    {
        $mods = $this->community->memberships()
            ->whereIn('role', ['owner', 'admin', 'moderator'])
            ->with('user')
            ->get();

        return view('livewire.communities.mods', [
            'mods' => $mods,
        ]);
    }
}
