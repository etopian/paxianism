<?php

declare(strict_types=1);

namespace App\Livewire\Tracks;

use App\Models\Track;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Top-level modal with the sharing options for a track.
 *
 * Mounted once in `layouts/app/header.blade.php` AND
 * `layouts/landing.blade.php`, so the "Share" button on the
 * track page AND the one on any track card open it from any
 * page -- the card is rendered inside Stream/Index,
 * Profile/Show, Library/Tracks, a playlist, ... and none of
 * those know about this modal.
 *
 * Wire protocol:
 *  - A "Share" button dispatches a `show-track-share` window
 *    event with the track id. The modal's view listens for it
 *    with Alpine (`x-on:show-track-share.window`) and calls
 *    `openShare()` on this component.
 *
 *    It is an Alpine listener and NOT a Livewire `#[On]`
 *    listener on purpose: Livewire v4 only catches events that
 *    carry Livewire's own marker, so a plain
 *    `window.dispatchEvent(new CustomEvent(...))` would never
 *    reach a `#[On]` handler.
 *
 *  - The modal builds the share URL server side (the track's
 *    public page) and renders the copy-link field plus the
 *    per-network share links.
 *
 * Only PUBLIC tracks can be shared: a private track's page is
 * not reachable by anyone else, so a share link would be a dead
 * end. The openers therefore only render the button for public
 * tracks and `openShare()` refuses to open for a private one.
 */
class ShareModal extends Component
{
    public bool $open = false;

    #[Locked]
    public ?int $trackId = null;

    public ?string $trackTitle = null;

    public ?string $trackArtist = null;

    public ?string $shareUrl = null;

    public ?string $embedUrl = null;

    public ?string $coverUrl = null;

    /**
     * Open the modal for the given track.
     *
     * The track is looked up here (not passed in) so the caller
     * only has to know the id -- and so the share URL is built
     * from the current slug (a re-named persona or a re-slugged
     * track must not hand out a stale link).
     */
    public function openShare(int $trackId): void
    {
        $track = Track::with('persona:id,name,slug')->find($trackId);

        if ($track === null || ! $track->is_public) {
            $this->close();

            return;
        }

        // The share modal is mounted in the PUBLIC layout, so an
        // anonymous visitor can call this method with any id. The
        // policy owns the visibility rule (`TrackPolicy::view`) --
        // a blocked persona's track is a 404 for the public, so its
        // share link would be a dead end.
        if (! Gate::allows('view', $track)) {
            $this->close();

            return;
        }

        $this->trackId = (int) $track->id;
        $this->trackTitle = $track->title;
        $this->trackArtist = $track->persona->name;
        $this->shareUrl = route('tracks.show', [
            'persona' => $track->persona->slug,
            'track' => $track->slug,
        ]);
        // The "Display embed code" switch from the upload form
        // decides whether the embed snippet is handed out at all.
        $this->embedUrl = $track->embeddable
            ? route('tracks.embed', [
                'persona' => $track->persona->slug,
                'track' => $track->slug,
            ])
            : null;
        // The thumbnail (a 512px derivative -- the share modal's
        // preview renders this small). Falls back to the full
        // cover for tracks without a thumb.
        $this->coverUrl = $track->coverThumbUrl();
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
        $this->shareUrl = null;
        $this->embedUrl = null;
        $this->coverUrl = null;
    }

    /**
     * The ready-to-paste embed snippet.
     *
     * The URL and the title are escaped so the snippet can be
     * pasted into any page as-is.
     */
    public function embedCode(): string
    {
        if ($this->embedUrl === null) {
            return '';
        }

        $title = trim(($this->trackTitle ?? 'Track').' by '.($this->trackArtist ?? 'Paxianism'));

        return '<iframe src="'.htmlspecialchars($this->embedUrl, ENT_QUOTES).'"'
            .' width="100%" height="160"'
            .' style="border:0;border-radius:12px;overflow:hidden"'
            .' loading="lazy" allow="autoplay"'
            .' title="'.htmlspecialchars($title, ENT_QUOTES).'"></iframe>';
    }

    /**
     * The per-network share links.
     *
     * The track title is the shared text; the track page is the
     * shared URL. `mailto:` is included as the "no social
     * network" fallback.
     *
     * @return array<int, array{key: string, label: string, url: string}>
     */
    public function shareTargets(): array
    {
        $url = $this->shareUrl ?? '';
        $title = $this->trackTitle ?? '';

        if ($url === '') {
            return [];
        }

        $encodedUrl = rawurlencode($url);
        $encodedTitle = rawurlencode($title);

        return [
            [
                'key' => 'x',
                'label' => 'X',
                'url' => "https://x.com/intent/post?url={$encodedUrl}&text={$encodedTitle}",
            ],
            [
                'key' => 'facebook',
                'label' => 'Facebook',
                'url' => "https://www.facebook.com/sharer/sharer.php?u={$encodedUrl}",
            ],
            [
                'key' => 'whatsapp',
                'label' => 'WhatsApp',
                'url' => "https://wa.me/?text={$encodedTitle}%20{$encodedUrl}",
            ],
            [
                'key' => 'telegram',
                'label' => 'Telegram',
                'url' => "https://t.me/share/url?url={$encodedUrl}&text={$encodedTitle}",
            ],
            [
                'key' => 'reddit',
                'label' => 'Reddit',
                'url' => "https://www.reddit.com/submit?url={$encodedUrl}&title={$encodedTitle}",
            ],
            [
                'key' => 'email',
                'label' => 'Email',
                'url' => "mailto:?subject={$encodedTitle}&body={$encodedUrl}",
            ],
        ];
    }

    public function render(): View
    {
        return view('livewire.tracks.share-modal', [
            'targets' => $this->shareTargets(),
            'embedCode' => $this->embedCode(),
        ]);
    }
}
