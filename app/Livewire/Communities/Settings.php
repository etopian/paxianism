<?php

declare(strict_types=1);

namespace App\Livewire\Communities;

use App\Models\Community;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Community settings page. Mounted at
 * `/c/{community:slug}/settings`. Visible
 * to admins / owners only (403s for
 * everyone else).
 *
 * The full implementation (settings form
 * with all feature toggles, name /
 * description edit) lands in Phase 6.
 * This stub renders a placeholder so
 * the route exists.
 */
#[Layout('layouts.app')]
class Settings extends Component
{
    public Community $community;

    public function mount(Community $community): void
    {
        if (! $community->userIsAdmin(auth()->user())) {
            abort(403);
        }
        $this->community = $community;
    }

    public function render(): View
    {
        return view('livewire.communities.settings');
    }
}
