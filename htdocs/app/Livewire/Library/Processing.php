<?php

declare(strict_types=1);

namespace App\Livewire\Library;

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
 * The signed-in user's tracks that are STILL BEING PROCESSED.
 *
 * A track row is created the moment the upload finishes; the
 * `ProcessTrackAudio` job fills in the duration and the waveform
 * once ffmpeg has read the audio. Until then the track has no
 * waveform, so the `processed` global scope keeps it out of every
 * feed -- it would render an empty waveform and look broken.
 *
 * This page is where the owner finds them: the entry lives in the
 * account menu (the top-right dropdown), and every track links to
 * its own page, which carries the "still processing" banner with
 * the "Retry processing" button.
 *
 * The route layer enforces the `auth` middleware; this component
 * asserts again defensively and bails with 403 if somehow reached
 * unauthenticated.
 *
 * @property-read LengthAwarePaginator<int, Track> $tracks
 */
#[Layout('layouts.app')]
#[Title('Processing tracks')]
class Processing extends Component
{
    use WithoutUrlPagination, WithPagination;

    private const PER_PAGE = 20;

    public function mount(): void
    {
        // The rule lives in the policy (`TrackPolicy::viewAny`):
        // the library shows the account's OWN content, so every
        // signed-in account may open it -- and nobody else.
        abort_unless(Gate::forUser(Auth::user())->allows('viewAny', Track::class), 403);
    }

    /**
     * The user's own tracks whose waveform is not ready yet, newest
     * first.
     *
     * `Track::processing()` drops the `processed` global scope (that
     * scope is what hides them everywhere else) and keeps the ones
     * without a waveform.
     *
     * @return LengthAwarePaginator<int, Track>
     */
    #[Computed]
    public function tracks(): LengthAwarePaginator
    {
        return Track::processing()
            // The account's processing uploads: provenance, not
            // the public persona.
            ->where('uploaded_by', Auth::id())
            ->latest('created_at')
            ->paginate(self::PER_PAGE);
    }

    public function render(): View
    {
        return view('livewire.library.processing', [
            'tracks' => $this->tracks,
        ]);
    }
}
