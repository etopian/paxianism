<?php

declare(strict_types=1);

namespace App\Livewire\Tracks;

use App\Models\Track;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Top-level modal that shows a track's lyrics -- and, in
 * "compose" mode, WRITES them.
 *
 * Mounted once in `layouts/app/header.blade.php` AND
 * `layouts/landing.blade.php`, so the "Lyrics" button on the
 * track page AND the one on any track card can open it from any
 * page -- the card is rendered inside Stream/Index,
 * Profile/Show, Library/Tracks, a playlist, ... and none of
 * those know about this modal.
 *
 * Wire protocol:
 *  - A "Lyrics" button dispatches a `show-track-lyrics` window
 *    event with the track id. The modal's view listens for it
 *    with Alpine (`x-on:show-track-lyrics.window`) and calls
 *    `openLyrics()` on this component.
 *
 *    It is an Alpine listener and NOT a Livewire `#[On]`
 *    listener on purpose: Livewire v4 only catches events that
 *    carry Livewire's own marker, so a plain
 *    `window.dispatchEvent(new CustomEvent(...))` would never
 *    reach a `#[On]` handler.
 *
 *  - The modal loads the track and shows its lyrics. A track
 *    without lyrics says so instead of showing an empty box.
 *
 *  - COMPOSE MODE: the upload form has no track yet, so it
 *    dispatches `show-track-lyrics-compose` instead. The modal
 *    then shows an editor and hands the text back with the
 *    Livewire event `lyrics-composed`, which the upload form
 *    listens for (`#[On('lyrics-composed')]`). A Livewire event
 *    IS the right tool for that leg: it is dispatched by one
 *    component and received by another one on the same page.
 *
 * The lyrics are public: they are part of the track's metadata
 * and are shown to everyone (the same way the description is).
 */
class LyricsModal extends Component
{
    public bool $open = false;

    #[Locked]
    public ?int $trackId = null;

    public ?string $trackTitle = null;

    public ?string $trackArtist = null;

    public ?string $lyrics = null;

    /**
     * True while the modal is used as an EDITOR (the upload
     * form) rather than as a viewer (the track page).
     */
    public bool $composing = false;

    /**
     * The lyrics being composed -- the working copy. It starts
     * as whatever the caller already had (so the upload form can
     * re-open the editor without losing the text) and is handed
     * back when the user saves.
     */
    public string $draft = '';

    /**
     * Open the modal for the given track.
     *
     * The track is looked up here (not passed in) so the caller
     * only has to know the id -- and so the lyrics are read
     * fresh, which matters right after the owner edits them.
     */
    public function openLyrics(int $trackId): void
    {
        $track = Track::with('persona:id,name,slug')->find($trackId);

        // The lyrics modal is mounted in the PUBLIC layout, so an
        // anonymous visitor can call this method with any id.
        // A private track's lyrics (and title / artist) must not
        // leak to somebody who is not the owner -- same rule as
        // the track page, the audio stream and the share modal
        // (see `ShareModal::openShare()`). The rule itself lives in
        // the policy (`TrackPolicy::view`).
        if ($track === null || ! Gate::allows('view', $track)) {
            $this->close();

            return;
        }

        $this->composing = false;
        $this->draft = '';
        $this->trackId = (int) $track->id;
        $this->trackTitle = $track->title;
        $this->trackArtist = $track->persona->name;
        $this->lyrics = $track->lyrics;
        $this->open = true;
    }

    /**
     * Open the modal as an editor.
     *
     * The caller passes whatever it already has (the upload
     * form's current lyrics), so re-opening the editor does not
     * lose the text.
     */
    public function openComposer(string $lyrics = ''): void
    {
        $this->composing = true;
        $this->draft = $lyrics;
        $this->trackId = null;
        $this->trackTitle = null;
        $this->trackArtist = null;
        $this->lyrics = null;
        $this->open = true;
    }

    /**
     * Hand the composed lyrics to whoever asked for them and
     * close the modal.
     *
     * The event is a Livewire one (not a window event): it is
     * dispatched by THIS component and received by the upload
     * form, which is a different component on the same page.
     */
    public function applyLyrics(): void
    {
        $this->dispatch('lyrics-composed', lyrics: $this->draft);

        $this->close();
    }

    /**
     * Close the modal and forget the track it was showing.
     */
    public function close(): void
    {
        $this->open = false;
        $this->composing = false;
        $this->draft = '';
        $this->trackId = null;
        $this->trackTitle = null;
        $this->trackArtist = null;
        $this->lyrics = null;
    }

    public function render(): View
    {
        return view('livewire.tracks.lyrics-modal');
    }
}
