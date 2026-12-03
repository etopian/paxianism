<?php

declare(strict_types=1);

namespace App\Livewire\Tracks;

use App\Models\Track;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

/**
 * Top-level modal that shows a track's lyrics.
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
 * The lyrics are public: they are part of the track's metadata
 * and are shown to everyone (the same way the description is).
 */
class LyricsModal extends Component
{
    public bool $open = false;

    public ?int $trackId = null;

    public ?string $trackTitle = null;

    public ?string $trackArtist = null;

    public ?string $lyrics = null;

    /**
     * Open the modal for the given track.
     *
     * The track is looked up here (not passed in) so the caller
     * only has to know the id -- and so the lyrics are read
     * fresh, which matters right after the owner edits them.
     */
    public function openLyrics(int $trackId): void
    {
        $track = Track::with('user:id,name,username')->find($trackId);

        // The lyrics modal is mounted in the PUBLIC layout, so an
        // anonymous visitor can call this method with any id.
        // A private track's lyrics (and title / artist) must not
        // leak to somebody who is not the owner -- same rule as
        // the track page, the audio stream and the share modal
        // (see `ShareModal::openShare()`).
        if ($track === null || (! $track->is_public && $track->user_id !== Auth::id())) {
            $this->close();

            return;
        }

        $this->trackId = (int) $track->id;
        $this->trackTitle = $track->title;
        $this->trackArtist = $track->user->name;
        $this->lyrics = $track->lyrics;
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
        $this->lyrics = null;
    }

    public function render(): View
    {
        return view('livewire.tracks.lyrics-modal');
    }
}
