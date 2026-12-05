<?php

declare(strict_types=1);

namespace App\Livewire\Playlists;

use App\Models\Playlist;
use App\Support\ActingPersona;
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
 * Authed user's playlists (both public and private). Same auth gate
 * pattern as the other library pages: middleware + component-level
 * `Auth::id() === null -> abort(403)`.
 *
 * @property-read LengthAwarePaginator<int, Playlist> $playlists
 */
#[Layout('layouts.app')]
#[Title('Your playlists')]
class Index extends Component
{
    use WithoutUrlPagination, WithPagination;

    private const PER_PAGE = 12;

    public function mount(): void
    {
        if (Auth::id() === null) {
            abort(403);
        }
    }

    /**
     * @return LengthAwarePaginator<int, Playlist>
     */
    #[Computed]
    public function playlists(): LengthAwarePaginator
    {
        return Playlist::query()
            ->where('persona_id', ActingPersona::id())
            // An album is a playlist row with the `is_album` flag,
            // but it has its own tab on the profile -- so the
            // playlist library stays a list of playlists.
            ->playlists()
            // The playlist URL carries the owner's persona slug
            // (`/p/{persona}/playlist/{slug}`), so the view needs
            // the relation -- eager-load it instead of lazy-loading
            // it once per row.
            ->with('persona:id,name,slug')
            ->latest('created_at')
            ->paginate(self::PER_PAGE);
    }

    public function render(): View
    {
        return view('livewire.playlists.index', [
            'playlists' => $this->playlists,
        ]);
    }
}
