<?php

declare(strict_types=1);

namespace App\Livewire\Profiles;

use App\Livewire\Actions\ToggleFollow;
use App\Models\Track;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Public user profile. Both authed and guest visitors see the same
 * page; only the follow button is conditional.
 *
 * Privacy: private tracks are hidden from everyone except the owner.
 * On the owner's own profile, both public and private tracks are
 * shown. The follow action is a no-op for guests and the owner
 * viewing their own profile.
 *
 * @property-read LengthAwarePaginator<int, Track> $tracks
 * @property-read bool $isFollowing
 */
#[Layout('layouts.landing')]
#[Title('Profile')]
class Show extends Component
{
    public User $user;

    private const PER_PAGE = 12;

    public function mount(User $user): void
    {
        $this->user = $user;
    }

    /**
     * Public-facing track list. Owner also sees their own private
     * tracks when viewing their own profile; everyone else gets only
     * `is_public = true`.
     *
     * @return LengthAwarePaginator<int, Track>
     */
    #[Computed]
    public function tracks(): LengthAwarePaginator
    {
        $query = $this->user->tracks()->with('user:id,name,username,avatar_path');

        if (Auth::id() !== $this->user->id) {
            $query->where('is_public', true);
        }

        return $query->latest('created_at')->paginate(self::PER_PAGE);
    }

    #[Computed]
    public function isFollowing(): bool
    {
        $authId = Auth::id();

        if ($authId === null || $authId === $this->user->id) {
            return false;
        }

        return $this->user->followers()->where('follower_id', $authId)->exists();
    }

    public function toggleFollow(): void
    {
        if (Auth::id() === null) {
            return;
        }

        (new ToggleFollow)->toggle($this->user);

        // The Follow model's `created` / `deleted` event
        // issues an `UPDATE users SET followers_count = ...` on
        // the DB but doesn't update the in-memory $this->user
        // instance. The view reads `{{ $user->followers_count }}`
        // directly, so without a refresh the count lags by one
        // cycle (follow shows 0, unfollow shows 1).
        $this->user->refresh();
        unset($this->isFollowing);
    }

    public function render(): View
    {
        return view('livewire.profiles.show', [
            'tracks' => $this->tracks,
            'isOwner' => Auth::id() === $this->user->id,
            'authId' => Auth::id(),
        ]);
    }
}
