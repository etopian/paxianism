<?php

declare(strict_types=1);

namespace App\Livewire\Admin;

use App\Concerns\RequiresAdminAccess;
use App\Enums\UserRole;
use App\Models\Persona;
use App\Models\Playlist;
use App\Models\Track;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * The landing page of the admin panel.
 *
 * A read-only overview: how many accounts there are, how many of
 * them are suspended, how much content the platform holds and who
 * signed up last. Every number is a plain COUNT -- the page runs no
 * expensive query.
 *
 * The panel itself is gated by `EnsureUserCanAccessAdmin` (the
 * `view-admin` permission) on the route group.
 *
 * @property-read array<string, int> $stats
 * @property-read Collection<int, User> $recentUsers
 */
#[Layout('layouts.admin')]
#[Title('Admin')]
class Dashboard extends Component
{
    use RequiresAdminAccess;

    /**
     * The panel is gated by the route (`EnsureUserCanAccessAdmin`),
     * but a Livewire component does not re-run the route's
     * middleware on every update -- so the component asks for the
     * `view-admin` gate itself.
     */
    public function mount(): void
    {
        $this->guardAdminAccess();
    }

    /**
     * The counters shown at the top of the page.
     *
     * @return array<string, int>
     */
    #[Computed]
    public function stats(): array
    {
        return [
            'users' => User::query()->count(),
            'artists' => User::query()->whereHasRole(UserRole::Artist->value)->count(),
            'staff' => User::query()
                ->whereHasRole([UserRole::Admin->value, UserRole::SuperAdmin->value])
                ->count(),
            'disabled' => User::query()->whereNotNull('disabled_at')->count(),
            // Every track -- the overview counts the whole
            // catalogue, not just the tracks that are visible in
            // the feeds (the `processed` global scope hides the
            // ones that are still being processed).
            'tracks' => Track::withoutGlobalScope('processed')->withoutGlobalScope('persona_not_blocked')->count(),
            'playlists' => Playlist::query()->count(),
            'personas' => Persona::query()->count(),
            'blocked' => Persona::query()->whereNotNull('blocked_at')->count(),
        ];
    }

    /**
     * The five most recent accounts, with their roles.
     *
     * @return Collection<int, User>
     */
    #[Computed]
    public function recentUsers(): Collection
    {
        return User::query()
            ->with('roles:id,name,display_name')
            ->latest('created_at')
            ->limit(5)
            ->get();
    }

    public function render(): View
    {
        return view('livewire.admin.dashboard', [
            'stats' => $this->stats,
            'recentUsers' => $this->recentUsers,
        ]);
    }
}
