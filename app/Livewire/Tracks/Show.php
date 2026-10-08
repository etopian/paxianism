<?php

declare(strict_types=1);

namespace App\Livewire\Tracks;

use App\Models\Track;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Minimal track page — enough to verify the post-upload redirect lands
 * somewhere sensible. The full player + like/follow/comment UI lands in
 * Phase 3.
 */
#[Layout('layouts.app')]
#[Title('Track')]
class Show extends Component
{
    public Track $track;

    public function mount(Track $track): void
    {
        // Visibility check: private/unlisted tracks are 403 for non-owners.
        // For MVP we only support `is_public`; Phase 3 will add an Unlisted
        // tier.
        if (! $track->is_public && $track->user_id !== Auth::id()) {
            abort(404);
        }

        $this->track = $track;
    }

    public function render(): View
    {
        return view('livewire.tracks.show', [
            'track' => $this->track,
        ]);
    }
}
