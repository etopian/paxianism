<?php

declare(strict_types=1);

namespace App\Livewire\Communities;

use App\Livewire\Communities\Actions\PostTrackToCommunity;
use App\Models\Community;
use App\Models\Track;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Validate;
use Livewire\Component;

/**
 * Top-level modal that lets a user post a
 * track to one of their joined communities.
 *
 * Mounted once in `layouts/app/header.blade.php`
 * AND `layouts/landing.blade.php` so the
 * three-dot "Post to community" item in
 * any track card can open it.
 *
 * Wire protocol:
 *  - The track card's three-dot item
 *    dispatches a `post-track-to-community`
 *    window event with the track id
 *    (and the title / uploader username
 *    for the header). The modal is the
 *    only listener (via `#[On]` on
 *    `open()`) and shows itself.
 *  - The user picks a community, types an
 *    optional title / body / flair, and
 *    submits. The action
 *    `App\Livewire\Communities\Actions\PostTrackToCommunity`
 *    does the validation and the row
 *    insert. The action throws
 *    `ValidationException` on bad input;
 *    Livewire surfaces the messages in
 *    the standard `$errors` bag.
 *  - On success the modal closes itself
 *    and dispatches a `post-track-to-community-completed`
 *    window event so the surrounding
 *    page can flash a success toast or
 *    refresh its feed.
 *
 * The modal is intentionally a top-level
 * component (not nested in any per-page
 * Livewire parent) so the track card --
 * which is rendered inside Stream/Index,
 * Profile/Show, Library/Tracks, etc. --
 * can open it from any page without
 * knowing which Livewire parent is
 * rendering the card.
 *
 * @property-read Collection<int, Community> $myCommunities
 */
class PostTrackToCommunityModal extends Component
{
    public bool $open = false;

    #[Locked]
    public ?int $trackId = null;

    public ?string $trackTitle = null;

    public ?string $trackUploaderSlug = null;

    public ?string $trackCoverPath = null;

    public ?int $selectedCommunityId = null;

    #[Validate('nullable|string|max:300')]
    public string $title = '';

    #[Validate('nullable|string|max:50000')]
    public string $body = '';

    #[Validate('nullable|string|max:64')]
    public string $flair = '';

    /**
     * Open the modal with the given
     * track context. Resets the form
     * fields so a previously-typed title
     * or body doesn't bleed into the new
     * submission.
     *
     * The method is NOT called `open()`: the component has a public
     * `$open` property (the modal's state), and `$wire.open` would
     * be that bool -- calling it throws "Value is not a function".
     *
     * The card's menu item dispatches a PLAIN window event, so
     * the listener that matters is the ALPINE one on the modal
     * element (see the view): Livewire v4 only catches events
     * that carry its own marker, so a
     * `window.dispatchEvent(new CustomEvent(...))` would never
     * reach `#[On]`. The attribute stays for the events that are
     * dispatched THROUGH Livewire (`$dispatch(...)`).
     */
    #[On('post-track-to-community')]
    public function openForTrack(int $trackId, ?string $trackTitle = null, ?string $trackUploaderSlug = null, ?string $trackCoverPath = null): void
    {
        $this->reset(['title', 'body', 'flair', 'selectedCommunityId']);
        $this->trackId = $trackId;
        $this->trackTitle = $trackTitle;
        $this->trackUploaderSlug = $trackUploaderSlug;
        $this->trackCoverPath = $trackCoverPath;
        $this->open = true;
    }

    /**
     * Submit the post. The action does
     * the heavy lifting (auth, ban check,
     * duplicate prevention, counter
     * cache). On success we close the
     * modal and fire a window event so
     * the parent page can react (e.g.
     * flash a success toast, refresh the
     * community list in the sidebar).
     */
    public function submit(): void
    {
        if ($this->trackId === null) {
            $this->open = false;

            return;
        }

        $track = Track::withoutGlobalScope('processed')->withoutGlobalScope('persona_not_blocked')->find($this->trackId);
        if ($track === null) {
            $this->open = false;

            return;
        }

        if ($this->selectedCommunityId === null) {
            $this->addError('selectedCommunityId', 'Pick a community to post to.');

            return;
        }

        $community = Community::find($this->selectedCommunityId);
        if ($community === null) {
            $this->addError('selectedCommunityId', 'That community no longer exists.');

            return;
        }

        $this->validate();

        $post = (new PostTrackToCommunity)->execute(
            track: $track,
            community: $community,
            title: $this->title !== '' ? $this->title : null,
            body: $this->body !== '' ? $this->body : null,
            flair: $this->flair !== '' ? $this->flair : null,
        );

        $this->open = false;
        $this->dispatch('post-track-to-community-completed', postId: $post->id, communitySlug: $community->slug);
    }

    /**
     * The user's joined communities,
     * ordered by name. Computed on
     * every render so a community the
     * user just joined (e.g. via the
     * discover page) shows up in the
     * modal immediately.
     *
     * Empty collection when the user
     * is a guest -- the modal's guest
     * view shows a "Join a community
     * first" message instead of the
     * selector.
     *
     * @return Collection<int, Community>
     */
    public function getMyCommunitiesProperty(): Collection
    {
        if (Auth::id() === null) {
            return new Collection;
        }

        return Auth::user()
            ->subscribedCommunities()
            ->orderBy('name')
            ->get();
    }

    public function render(): View
    {
        return view('livewire.communities.post-track-to-community-modal', [
            'myCommunities' => $this->myCommunities,
        ]);
    }
}
