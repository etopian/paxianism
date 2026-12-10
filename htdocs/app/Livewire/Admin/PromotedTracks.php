<?php

declare(strict_types=1);

namespace App\Livewire\Admin;

use App\Concerns\RequiresAdminAccess;
use App\Livewire\Actions\ToggleTrackPromotion;
use App\Livewire\Admin\Actions\ReorderPromotedTracks;
use App\Models\Track;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * The "front page tracks" page of the admin panel: the CURATED
 * list of promoted tracks the visitors see before they sign in.
 *
 * The administrator can:
 *
 *  - promote a public track (it joins the end of the list),
 *  - take a track off the list,
 *  - reorder the list with drag & drop -- and with the up / down
 *    chevrons, because the native HTML5 drag and drop does not
 *    work on a touch screen.
 *
 * The rows are rendered by the server, so a drop does not move a
 * row on its own: the whole new order travels to the server, which
 * persists it and re-renders the list.
 *
 * @property-read Collection<int, Track> $promotedTracks
 * @property-read Collection<int, Track> $candidates
 */
#[Layout('layouts.admin')]
#[Title('Front page tracks')]
class PromotedTracks extends Component
{
    use RequiresAdminAccess;

    /**
     * The search term that filters the candidates (the tracks that
     * are not promoted yet).
     */
    public string $search = '';

    public function mount(): void
    {
        $this->guardAdminAccess();
    }

    /**
     * The promoted tracks, in the administrator's order.
     *
     * The global scopes are dropped on purpose: the administrator
     * must see EVERY promoted track -- one that is still being
     * processed or that belongs to a blocked persona is hidden
     * from the front page, and the administrator has to be able to
     * take it off the list.
     *
     * @return Collection<int, Track>
     */
    #[Computed]
    public function promotedTracks(): Collection
    {
        return Track::withoutGlobalScope('processed')
            ->withoutGlobalScope('persona_not_blocked')
            ->promoted()
            ->with('persona:id,name,slug')
            ->get();
    }

    /**
     * The public tracks that are NOT promoted -- the candidates for
     * the list. The search narrows them down (the catalogue is
     * large).
     *
     * @return Collection<int, Track>
     */
    #[Computed]
    public function candidates(): Collection
    {
        $query = Track::withoutGlobalScope('processed')
            ->withoutGlobalScope('persona_not_blocked')
            ->where('is_public', true)
            ->where('is_promoted', false)
            ->with('persona:id,name,slug');

        $search = trim($this->search);

        if ($search !== '') {
            $query->where('title', 'like', '%'.$search.'%');
        }

        return $query
            ->latest('created_at')
            ->limit(25)
            ->get();
    }

    /**
     * Put a track on the front page.
     */
    public function promote(int $trackId): void
    {
        $actor = Auth::user();

        if ($actor === null) {
            return;
        }

        $track = Track::withoutGlobalScope('processed')
            ->withoutGlobalScope('persona_not_blocked')
            ->find($trackId);

        if ($track === null) {
            return;
        }

        try {
            (new ToggleTrackPromotion)->toggle($actor, $track);
        } catch (AuthorizationException) {
            return;
        }

        unset($this->promotedTracks, $this->candidates);
    }

    /**
     * Take a track off the front page.
     */
    public function unpromote(int $trackId): void
    {
        $actor = Auth::user();

        if ($actor === null) {
            return;
        }

        $track = Track::withoutGlobalScope('processed')
            ->withoutGlobalScope('persona_not_blocked')
            ->promoted()
            ->find($trackId);

        if ($track === null) {
            return;
        }

        try {
            (new ToggleTrackPromotion)->toggle($actor, $track);
        } catch (AuthorizationException) {
            return;
        }

        unset($this->promotedTracks, $this->candidates);
    }

    /**
     * Persist a new order -- the drag & drop sends the whole list.
     *
     * @param  list<int|string>  $trackIds
     */
    public function reorder(array $trackIds): void
    {
        $actor = Auth::user();

        if ($actor === null) {
            return;
        }

        try {
            (new ReorderPromotedTracks)->reorder($actor, $trackIds);
        } catch (AuthorizationException) {
            return;
        }

        unset($this->promotedTracks);
    }

    /**
     * Move a track one place up -- the fallback for the touch
     * screens, where the native HTML5 drag and drop does not work.
     */
    public function moveUp(int $trackId): void
    {
        $this->move($trackId, -1);
    }

    /**
     * Move a track one place down.
     */
    public function moveDown(int $trackId): void
    {
        $this->move($trackId, 1);
    }

    /**
     * Move a track by `offset` places and persist the new order.
     */
    private function move(int $trackId, int $offset): void
    {
        $actor = Auth::user();

        if ($actor === null) {
            return;
        }

        $ids = $this->promotedTracks
            ->map(fn (Track $track): int => (int) $track->id)
            ->all();

        $index = array_search($trackId, $ids, true);

        if ($index === false) {
            return;
        }

        $target = $index + $offset;

        if ($target < 0 || $target >= count($ids)) {
            return;
        }

        // Take the track out and drop it back in at its new place.
        array_splice($ids, $index, 1);
        array_splice($ids, $target, 0, $trackId);

        $this->reorder($ids);
    }

    public function render(): View
    {
        return view('livewire.admin.promoted-tracks', [
            'promotedTracks' => $this->promotedTracks,
            'candidates' => $this->candidates,
        ]);
    }
}
