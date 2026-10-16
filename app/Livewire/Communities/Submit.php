<?php

declare(strict_types=1);

namespace App\Livewire\Communities;

use App\Enums\CommunityPostKind;
use App\Models\Community;
use App\Models\CommunityPost;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Validate;
use Livewire\Component;

/**
 * The post-submission form. Mounted at
 * `/c/{community:slug}/submit`. Auth-only;
 * the auth+verified middleware group on the
 * route enforces that.
 *
 * The form has a kind picker (Text / Image /
 * Link) with radio buttons. Only kinds
 * enabled in the community's `settings` are
 * shown. The form fields are:
 *   - title (optional, max 300)
 *   - body (markdown, required for text;
 *           hidden for link)
 *   - link_url (URL, required for link;
 *               hidden for text / image)
 *   - flair (text, max 64, only if
 *            allow_post_flair is on)
 *   - pinned_track_id (autocomplete,
 *                        optional)
 *   - pinned_article_id (autocomplete,
 *                         optional)
 *
 * Pinning a track AND an article is rejected
 * at the model layer
 * (CommunityPost::boot()).
 *
 * On success the form redirects to the new
 * post's page
 * (`route('community_posts.show', ...)`).
 *
 * @property-read array<int, CommunityPostKind> $allowedKinds
 */
#[Layout('layouts.app')]
class Submit extends Component
{
    public Community $community;

    #[Validate('required|string|in:text,image,link')]
    public string $kind = 'text';

    #[Validate('nullable|string|max:300')]
    public string $title = '';

    #[Validate('nullable|string|max:50000')]
    public string $body = '';

    #[Validate('nullable|url|max:2000')]
    public string $linkUrl = '';

    #[Validate('nullable|string|max:64')]
    public string $flair = '';

    public ?int $pinnedTrackId = null;

    public ?int $pinnedArticleId = null;

    /**
     * The kinds this community allows. A
     * computed property so the view can
     * render the kind radio buttons
     * conditionally without a per-render
     * query (the community is already
     * loaded by route-model binding).
     *
     * @return array<int, CommunityPostKind>
     */
    #[Computed]
    public function allowedKinds(): array
    {
        $kinds = [];
        foreach (CommunityPostKind::cases() as $kind) {
            if ($this->community->allowsPostKind($kind)) {
                $kinds[] = $kind;
            }
        }

        return $kinds;
    }

    /**
     * Save the new post. Validation rules
     * are per-kind: link posts require
     * `linkUrl`, text posts require
     * `body`, image posts require
     * `body` (we use body as a
     * caption in the MVP -- multi-
     * image galleries are out of scope).
     */
    public function save(): void
    {
        $userId = Auth::id();
        if ($userId === null) {
            $this->redirectRoute('login');

            return;
        }

        // Re-check the kind against the
        // community's allowed kinds --
        // the user could have changed
        // the radio after page load
        // (race vs settings update).
        $kind = CommunityPostKind::from($this->kind);
        if (! $this->community->allowsPostKind($kind)) {
            $this->addError('kind', 'This community does not allow '.$kind->label().' posts.');

            return;
        }

        // Per-kind rules:
        if ($kind === CommunityPostKind::Text && trim($this->body) === '') {
            $this->addError('body', 'Body is required for text posts.');

            return;
        }
        if ($kind === CommunityPostKind::Link && trim($this->linkUrl) === '') {
            $this->addError('linkUrl', 'URL is required for link posts.');

            return;
        }
        if ($kind === CommunityPostKind::Image && trim($this->body) === '') {
            // For Image posts, `body` is a
            // caption. We require at least
            // one line of caption to keep
            // the feed scannable.
            $this->addError('body', 'Caption is required for image posts.');

            return;
        }

        // Settings: flair only if
        // `allow_post_flair` is on.
        if ($this->flair !== '' && ! $this->community->allowPostFlair()) {
            $this->addError('flair', 'This community does not allow post flair.');

            return;
        }

        $this->validate();

        $post = CommunityPost::create([
            'community_id' => $this->community->id,
            'user_id' => $userId,
            'title' => $this->title !== '' ? $this->title : null,
            'body' => $this->body !== '' ? $this->body : null,
            'kind' => $kind,
            'link_url' => $kind === CommunityPostKind::Link ? $this->linkUrl : null,
            'pinned_track_id' => $this->pinnedTrackId,
            'pinned_article_id' => $this->pinnedArticleId,
            'flair' => $this->flair !== '' ? $this->flair : null,
        ]);

        $this->redirectRoute('community_posts.show', [
            'community' => $this->community->slug,
            'post' => $post->id,
        ]);
    }

    public function render(): View
    {
        return view('livewire.communities.submit', [
            'allowedKinds' => $this->allowedKinds,
        ]);
    }
}
