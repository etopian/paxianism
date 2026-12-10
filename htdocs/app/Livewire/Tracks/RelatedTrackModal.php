<?php

declare(strict_types=1);

namespace App\Livewire\Tracks;

use App\Livewire\Actions\AddRelatedTrack;
use App\Models\Track;
use App\Support\ActingPersona;
use Flux\Flux;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Top-level modal that makes a track a RELATED TRACK of one of the
 * user's own tracks.
 *
 * Mounted once in `layouts/app/header.blade.php` AND
 * `layouts/landing.blade.php`, so the "Add as related track" item
 * in the kebab menu of ANY track card opens it -- the card is
 * rendered inside Stream/Index, Profile/Show, Library/Tracks, a
 * playlist, the search results, ... and none of those know about
 * this modal.
 *
 * Wire protocol:
 *  - The track card's kebab item dispatches a
 *    `show-track-related` window event with the track id. The
 *    modal's view listens for it with Alpine
 *    (`x-on:show-track-related.window`) and calls
 *    `openForTrack()` on this component.
 *
 *    It is an Alpine listener and NOT a Livewire `#[On]`
 *    listener on purpose: Livewire v4 only catches events that
 *    carry Livewire's own marker, so a plain
 *    `window.dispatchEvent(new CustomEvent(...))` would never
 *    reach a `#[On]` handler.
 *
 *  - The modal lists the ACTIVE persona's OWN tracks with a search
 *    over them. The picked track becomes the HOST: the card's
 *    track is attached to it as a related track, and it shows up
 *    in the host's "Related tracks" block.
 *
 * The rules live in the action:
 *  - `AddRelatedTrack::add()` attaches the pair -- the actor must
 *    manage the host track, the related track must be visible to
 *    them, a track is never related to itself and the same pair
 *    twice is a no-op.
 *
 * @property-read Collection<int, Track> $tracks
 * @property-read bool $hasTracks
 */
class RelatedTrackModal extends Component
{
    public bool $open = false;

    /**
     * The track the modal is working on -- the one that becomes
     * the RELATED track.
     */
    #[Locked]
    public ?int $trackId = null;

    public ?string $trackTitle = null;

    public ?string $trackArtist = null;

    public ?string $coverUrl = null;

    /**
     * The search term that filters the list of the persona's
     * tracks. An artist with a hundred tracks cannot scroll
     * through all of them.
     */
    public string $search = '';

    /**
     * The ids of the tracks the card's track is ALREADY related
     * to -- those rows show an "Added" mark instead of the "Add"
     * button.
     *
     * @var list<int>
     */
    public array $addedTrackIds = [];

    /**
     * Open the modal for the given track.
     *
     * The track is looked up HERE (not handed in) so the caller
     * only has to know the id -- and so the title, the artist and
     * the cover always come from the live row.
     */
    public function openForTrack(int $trackId): void
    {
        // A guest has no persona to relate the track to: the modal
        // refuses to open for one (the card's item is only
        // rendered for a signed-in account anyway).
        if (Auth::user() === null) {
            $this->close();

            return;
        }

        $track = $this->visibleTrack($trackId);

        if ($track === null) {
            $this->close();

            return;
        }

        $this->trackId = (int) $track->id;
        $this->trackTitle = $track->title;
        $this->trackArtist = $track->persona->name;
        // The thumbnail (a 512px derivative) -- the modal's
        // preview renders this small.
        $this->coverUrl = $track->coverThumbUrl();
        $this->search = '';
        $this->addedTrackIds = $this->alreadyRelatedIds($track);
        $this->resetErrorBag();
        $this->open = true;
    }

    /**
     * Close the modal and forget the track it was showing.
     */
    public function close(): void
    {
        $this->open = false;
        $this->trackId = null;
        $this->trackTitle = null;
        $this->trackArtist = null;
        $this->coverUrl = null;
        $this->search = '';
        $this->addedTrackIds = [];
        $this->resetErrorBag();
    }

    /**
     * Make the card's track a related track of the picked one.
     *
     * The host id arrives from the browser, so the row is looked
     * up again and the POLICY decides: the relation belongs to
     * the artist, so the question is never "is this my track"
     * but "may I manage the persona that published it".
     */
    public function addAsRelated(int $hostTrackId): void
    {
        $user = Auth::user();

        if ($user === null) {
            $this->close();

            return;
        }

        $related = $this->visibleTrack((int) ($this->trackId ?? 0));

        if ($related === null) {
            $this->close();

            return;
        }

        $host = Track::query()->with('persona:id,name,slug')->find($hostTrackId);

        if ($host === null) {
            $this->addError('trackId', __('That track no longer exists.'));

            return;
        }

        try {
            $added = (new AddRelatedTrack)->add($user, $host, $related);
        } catch (AuthorizationException $exception) {
            $this->addError('trackId', $exception->getMessage() ?: __('You may not relate that track.'));

            return;
        }

        if (! $added) {
            $this->addError('trackId', __('That track is already related.'));

            return;
        }

        $this->markAdded((int) $host->id);

        Flux::toast(
            variant: 'success',
            text: __('Added as a related track of :title.', ['title' => $host->title]),
        );
    }

    /**
     * The tracks of the ACTIVE persona -- the ones that can carry
     * the relation.
     *
     * The list is filtered by the search term.
     *
     * @return Collection<int, Track>
     */
    #[Computed]
    public function tracks(): Collection
    {
        $personaId = ActingPersona::id();

        if ($personaId === null) {
            return new Collection;
        }

        $query = Track::query()
            ->where('persona_id', $personaId)
            // A private track of the persona is still the
            // persona's own -- the artist relates their own
            // tracks, public or not.
            ->with('persona:id,name,slug');

        $search = trim($this->search);

        if ($search !== '') {
            $query->where('title', 'like', '%'.$search.'%');
        }

        return $query
            ->orderByDesc('created_at')
            ->limit(50)
            ->get();
    }

    /**
     * Whether the persona has ANY track -- the modal says "you
     * have no tracks yet" when the list is empty because there are
     * none, and "nothing matches your search" when the search came
     * up empty.
     */
    #[Computed]
    public function hasTracks(): bool
    {
        $personaId = ActingPersona::id();

        if ($personaId === null) {
            return false;
        }

        return Track::query()->where('persona_id', $personaId)->exists();
    }

    /**
     * The track the modal is working on -- looked up again on
     * every action, because the id arrives from the browser.
     *
     * Only a track the viewer may SEE may be related (the host's
     * sidebar block renders its title and its cover, so a private
     * track of a stranger must not leak through it).
     */
    private function visibleTrack(int $trackId): ?Track
    {
        if ($trackId <= 0) {
            return null;
        }

        $track = Track::query()->with('persona:id,name,slug')->find($trackId);

        if ($track === null) {
            return null;
        }

        if (! Gate::allows('view', $track)) {
            return null;
        }

        return $track;
    }

    /**
     * The ids of the persona's tracks the card's track is already
     * related to -- the rows show an "Added" mark.
     *
     * @return list<int>
     */
    private function alreadyRelatedIds(Track $related): array
    {
        $personaId = ActingPersona::id();

        if ($personaId === null) {
            return [];
        }

        $hostIds = Track::query()
            ->where('persona_id', $personaId)
            ->pluck('tracks.id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        if ($hostIds === []) {
            return [];
        }

        return array_values(
            $related->relatedTo()
                ->whereIn('tracks.id', $hostIds)
                ->pluck('tracks.id')
                ->map(fn ($id): int => (int) $id)
                ->all()
        );
    }

    /**
     * Remember that the track is related to this one, so the row
     * shows the "Added" mark.
     */
    private function markAdded(int $hostTrackId): void
    {
        if (! in_array($hostTrackId, $this->addedTrackIds, true)) {
            $this->addedTrackIds[] = $hostTrackId;
        }
    }

    public function render(): View
    {
        return view('livewire.tracks.related-track-modal', [
            'tracks' => $this->tracks,
            'hasTracks' => $this->hasTracks,
        ]);
    }
}
