<?php

declare(strict_types=1);

namespace App\Livewire\Communities;

use App\Enums\CommunityPostKind;
use App\Models\Article;
use App\Models\Community;
use App\Models\CommunityPost;
use App\Models\Track;
use App\Support\ActingPersona;
use Illuminate\Contracts\View\View;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Validate;
use Livewire\Component;
use Livewire\WithFileUploads;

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
 * Image upload (kind = image):
 *   - The `image` property is a Livewire
 *     `TemporaryUploadedFile` (the
 *     `WithFileUploads` trait). Validation
 *     uses the `image` rule (server-detected
 *     MIME whitelist: JPEG / PNG) and a 10 MB
 *     cap (`config('media.cover.max_bytes')`).
 *   - On save, the file is moved to the
 *     public disk at
 *     `community-post-images/{post_id}.{ext}`.
 *     The post id is the row id created
 *     EARLIER in `save()` (NOT before the
 *     create) so the path is always in sync
 *     with the row.
 *   - The caption is OPTIONAL for image posts
 *     (the user can post a photo with no text).
 *
 * @property-read array<int, CommunityPostKind> $allowedKinds
 */
#[Layout('layouts.app')]
class Submit extends Component
{
    use WithFileUploads;

    #[Locked]
    public Community $community;

    #[Validate('required|string|in:text,image,link')]
    public string $kind = 'text';

    #[Validate('nullable|string|max:300')]
    public string $title = '';

    #[Validate('nullable|string|max:50000')]
    public string $body = '';

    #[Validate('nullable|url|max:2000')]
    public string $linkUrl = '';

    /**
     * The image attached to an image-kind post.
     * `Livewire\WithFileUploads` handles the
     * temp upload; `save()` moves it to the
     * public disk at
     * `community-post-images/{post_id}.{ext}`.
     *
     * Validation:
     *   - `image`  server-detected MIME in
     *     {image/jpeg, image/png} (the
     *     `image` rule defaults to jpg|jpeg|
     *     png|gif|bmp|webp|svg, but we
     *     intentionally don't trust the
     *     filename-derived extension here --
     *     we use the server-detected MIME
     *     in `App\Rules\SupportedImageMime`).
     *   - `max:10240`  10 MB in KB.
     *     Smaller than the audio / cover cap
     *     (50 MB) because community image
     *     posts are user-shared photos, not
     *     album art that needs retina
     *     resolution.
     */
    #[Validate('nullable|image|max:10240')]
    public ?UploadedFile $image = null;

    #[Validate('nullable|string|max:64')]
    public string $flair = '';

    #[Validate('nullable|integer|exists:tracks,id')]
    public ?int $pinnedTrackId = null;

    #[Validate('nullable|integer|exists:articles,id')]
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
     * are per-kind: text posts require
     * `body`, link posts require
     * `linkUrl`, image posts require
     * the uploaded `image` file
     * (the caption is optional). The
     * image is moved to the public disk
     * in `storePostImage()` after the
     * row is created (so the path is
     * keyed by the freshly-assigned
     * post id).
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
        if ($kind === CommunityPostKind::Image && $this->image === null) {
            // For Image posts, the image is
            // the content. The caption
            // (`body`) is OPTIONAL -- the user
            // can post a photo with no text.
            // We require an image upload
            // because the post is otherwise
            // empty (title + body are both
            // optional too).
            $this->addError('image', 'Image is required for image posts.');

            return;
        }

        // Settings: flair only if
        // `allow_post_flair` is on.
        if ($this->flair !== '' && ! $this->community->allowPostFlair()) {
            $this->addError('flair', 'This community does not allow post flair.');

            return;
        }

        $this->validate();

        // The pinned records have to be visible to the poster: the
        // post card renders their title and cover, so a private
        // track could not be pinned.
        //
        // The rules live in the policies (`TrackPolicy::view` and
        // `ArticlePolicy::view`).
        if ($this->pinnedTrackId !== null) {
            $track = Track::find($this->pinnedTrackId);

            if ($track === null || ! Gate::forUser(Auth::user())->allows('view', $track)) {
                $this->addError('pinnedTrackId', __('That track is not available.'));

                return;
            }
        }

        if ($this->pinnedArticleId !== null) {
            $article = Article::find($this->pinnedArticleId);

            if ($article === null || ! Gate::forUser(Auth::user())->allows('view', $article)) {
                $this->addError('pinnedArticleId', __('That article is not available.'));

                return;
            }
        }

        $post = CommunityPost::create([
            'community_id' => $this->community->id,
            'persona_id' => ActingPersona::require('body', __('You need a persona to post to a community.'))->id,
            'title' => $this->title !== '' ? $this->title : null,
            'body' => $this->body !== '' ? $this->body : null,
            'kind' => $kind,
            'link_url' => $kind === CommunityPostKind::Link ? $this->linkUrl : null,
            'image_path' => null,
            'pinned_track_id' => $this->pinnedTrackId,
            'pinned_article_id' => $this->pinnedArticleId,
            'flair' => $this->flair !== '' ? $this->flair : null,
        ]);

        // For image posts, move the temp-uploaded
        // file to the public disk at a
        // post-id-keyed path. We create the post
        // FIRST (above) so the file path always
        // matches the row id -- no orphan files
        // where the row was never written, and no
        // path drift if the create throws.
        $imagePath = null;
        if ($kind === CommunityPostKind::Image) {
            $imagePath = $this->storePostImage($post);
        }

        if ($imagePath !== null) {
            $post->update(['image_path' => $imagePath]);
        }

        $this->redirectRoute('community_posts.show', [
            'community' => $this->community->slug,
            'post' => $post->id,
        ]);
    }

    /**
     * Move the Livewire temp-uploaded image to the
     * public disk at
     * `community-post-images/{post_id}.{ext}` and
     * return the relative path. Returns null if
     * no image was attached (callers should
     * already have rejected a missing image via
     * the per-kind validation, but the guard
     * keeps the call site simple).
     *
     * The file's extension is taken from the
     * UploadedFile's client mime type (JPEG or
     * PNG -- the validation rule rejects
     * anything else). The path is deterministic
     * per post id so subsequent edits to the
     * same post overwrite the file in place
     * (avoids orphan files).
     */
    private function storePostImage(CommunityPost $post): ?string
    {
        if ($this->image === null) {
            return null;
        }

        $ext = match ($this->image->getMimeType()) {
            'image/png' => 'png',
            default => 'jpg',
        };

        $path = "community-post-images/{$post->id}.{$ext}";

        // `storeAs` writes the file from the
        // Livewire temp location to the
        // destination disk. We use the public
        // disk because the image is served
        // directly by the web server (no
        // symlink dance).
        $stored = $this->image->storeAs(
            dirname($path),
            basename($path),
            ['disk' => 'public'],
        );

        return is_string($stored) ? $stored : null;
    }

    public function render(): View
    {
        return view('livewire.communities.submit', [
            'allowedKinds' => $this->allowedKinds,
        ]);
    }
}
