<?php

declare(strict_types=1);

namespace App\Livewire\Articles;

use App\Models\Article;
use App\Models\Track;
use App\Rules\SupportedImageMime;
use App\Support\ActingPersona;
use App\Support\StorageUrl;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\Features\SupportFileUploads\WithFileUploads;
use RuntimeException;

/**
 * Markdown editor for creating and
 * editing an Article. The user said:
 * "this is a long form article that
 * should have a markdown editor as
 * well as text rendered as markdown."
 *
 * The editor is a textarea (not a
 * WYSIWYG widget like TinyMCE) with
 * a Preview pane that runs the
 * markdown through the same renderer
 * the read view uses. A "Body" /
 * "Preview" tab pair toggles between
 * them via Alpine x-show. This is
 * the Medium / GitHub comment style
 * of editor and avoids the heavy JS
 * of an in-browser WYSIWYG.
 *
 * Image uploads: the user clicks an
 * "Insert image" button that opens a
 * file picker. The picked file is
 * uploaded to the public disk via
 * the standard Livewire
 * `WithFileUploads` flow. On upload
 * success, an Alpine action
 * `insertImageMarkdown(url)` appends
 * `![alt](url)` to the textarea at
 * the current cursor position.
 *
 * The slug is auto-generated from
 * the title on first save (see
 * `Article::boot()`'s `saving` hook).
 * On edit, the slug is preserved --
 * the user can change it via the
 * URL slug field, but the editor
 * doesn't currently expose a slug
 * input (post-MVP).
 *
 * Layout: `layouts.landing` -- the
 * article editor is a public-ish
 * page (the create form requires
 * auth, the edit form requires
 * ownership, but neither requires
 * the in-app team-aware layout).
 */
#[Layout('layouts.landing')]
#[Title('Edit article')]
class Editor extends Component
{
    use WithFileUploads;

    #[Locked]
    public ?Article $article = null;

    public string $title = '';

    public string $bodyMarkdown = '';

    public ?int $trackId = null;

    public bool $isPublic = true;

    public bool $removeCover = false;

    /**
     * The cover image candidate. Picked
     * via the file input on the
     * editor form; on save it's
     * persisted to the public disk
     * and the path is written to the
     * `cover_image_path` column. The
     * file is only stored at save time
     * (not on pick) so a user can
     * back out without leaving an
     * orphan file.
     *
     * @var TemporaryUploadedFile|null
     */
    public $coverImage = null;

    public string $activeTab = 'write';

    /**
     * The image picked with the "Insert image" button. It is
     * uploaded, stored on the public disk and turned into a
     * markdown snippet in the body.
     *
     * It is NOT the article's cover: the button used to be wired
     * to `coverImage`, so picking a file silently replaced the
     * cover and inserted nothing into the body.
     *
     * @var TemporaryUploadedFile|null
     */
    public $bodyImage = null;

    /**
     * The URL of the image that was just uploaded. The client
     * asks for it to be inserted into the markdown.
     */
    #[Locked]
    public ?string $uploadedImageUrl = null;

    /**
     * The alt text of the uploaded image (the file name without
     * its extension).
     */
    #[Locked]
    public string $uploadedImageAlt = '';

    /**
     * Cached list of the user's own
     * public tracks, for the "pin to a
     * track" dropdown. The dropdown
     * is opt-in: an article can be
     * saved with no track pinned
     * (text-only or image-only).
     *
     * @return Collection<int, Track>
     */
    #[Computed]
    public function userTracks()
    {
        // The picker offers the tracks of the persona the account
        // is ACTING as (tracks are persona-authored now; a bare
        // account owns none). A visitor without an active persona
        // (the editor requires auth, but a deleted persona is
        // still possible) gets an empty list.
        $persona = ActingPersona::current();

        if ($persona === null) {
            return Track::query()->whereRaw('1 = 0')->get(['id', 'title', 'slug']);
        }

        return Track::query()
            ->where('persona_id', $persona->id)
            ->orderByDesc('created_at')
            ->limit(50)
            ->get(['id', 'title', 'slug']);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $coverMaxKb = (int) ceil(((int) config('media.cover.max_bytes')) / 1024);

        return [
            'title' => ['required', 'string', 'min:1', 'max:255'],
            'bodyMarkdown' => ['nullable', 'string', 'max:50000'],
            'trackId' => ['nullable', 'integer', 'exists:tracks,id'],
            'isPublic' => ['boolean'],
            'coverImage' => ['nullable', 'file', 'max:'.$coverMaxKb, new SupportedImageMime],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function validationAttributes(): array
    {
        return [
            'title' => 'title',
            'bodyMarkdown' => 'body',
            'trackId' => 'pinned track',
            'coverImage' => 'cover image',
        ];
    }

    public function mount(?Article $article = null): void
    {
        if ($article !== null) {
            // Author-only. The route
            // file gates this via
            // `->middleware('auth')`,
            // but a defence-in-depth
            // check on the model layer
            // makes the Livewire
            // component testable in
            // isolation.
            // The rule lives in the policy (`ArticlePolicy::update`).
            $user = Auth::user();
            if ($user === null || ! Gate::forUser($user)->allows('update', $article)) {
                abort(403, 'You can only edit your own articles.');
            }

            $this->article = $article;
            $this->title = $article->title ?? '';
            $this->bodyMarkdown = $article->body_markdown ?? '';
            $this->trackId = $article->track_id;
            $this->isPublic = (bool) $article->is_public;

            return;
        }

        // No article -- this is the
        // create flow. Support
        // `?track={id}` in the query
        // string so a "Write about
        // this track" button on the
        // track page can deep-link
        // straight into the editor
        // with the track pre-pinned.
        // We verify the track belongs
        // to the current user so a
        // user can't pin someone
        // else's track from the
        // URL.
        $trackId = request()->query('track');
        if ($trackId !== null && is_numeric($trackId)) {
            $user = Auth::user();
            $track = Track::query()
                ->where('id', (int) $trackId)
                ->first();
            if ($track !== null && $user !== null && Gate::forUser($user)->allows('update', $track)) {
                $this->trackId = $track->id;
            }
        }
    }

    public function save(): void
    {
        $user = Auth::user();
        if ($user === null) {
            abort(401, 'Authentication required.');
        }

        $validated = $this->validate();

        $isNew = $this->article === null;
        $article = $this->article ?? new Article;

        $persona = ActingPersona::require('article', 'You need an active persona to write articles.');

        $article->fill([
            'persona_id' => $persona->id,
            'title' => $validated['title'],
            'body_markdown' => $validated['bodyMarkdown'] !== null && $validated['bodyMarkdown'] !== ''
                ? $validated['bodyMarkdown']
                : null,
            'track_id' => $validated['trackId'] !== null && $validated['trackId'] !== ''
                ? (int) $validated['trackId']
                : null,
            'is_public' => (bool) $validated['isPublic'],
        ]);

        $oldCover = $article->cover_image_path;

        if ($this->removeCover) {
            $article->cover_image_path = null;
        } elseif ($this->coverImage !== null) {
            $stored = $this->coverImage->store('article-covers', 'public');
            if ($stored === false) {
                throw new RuntimeException('The cover image could not be saved to disk.');
            }
            $article->cover_image_path = $stored;
        }

        $article->save();

        // Clean up the old cover file
        // AFTER the DB write commits.
        if ($oldCover !== null && $oldCover !== '' && $oldCover !== $article->cover_image_path) {
            $disk = Storage::disk('public');
            if ($disk->exists($oldCover)) {
                $disk->delete($oldCover);
            }
        }

        $this->article = $article->fresh();

        $this->redirectRoute('articles.show', [
            'persona' => $article->persona,
            'article' => $article->slug,
        ]);
    }

    /**
     * Store the picked image and remember its URL.
     *
     * The upload lands in `updatedBodyImage()` (Livewire calls it
     * when the `bodyImage` property changes). The file goes to
     * the public disk under `article-images/` -- the images are
     * embedded in a public article, so they have to be readable
     * by the browser.
     */
    public function updatedBodyImage(): void
    {
        if ($this->bodyImage === null) {
            return;
        }

        $maxKb = (int) ceil(((int) config('media.cover.max_bytes')) / 1024);

        // The MIME type is the server-detected one
        // (`SupportedImageMime`), never the file name.
        try {
            $this->validate([
                'bodyImage' => ['required', 'file', 'max:'.$maxKb, new SupportedImageMime],
            ]);
        } catch (ValidationException $e) {
            // Drop the refused file: leaving it on the property
            // would make every later update re-run this hook.
            $this->reset('bodyImage');

            throw $e;
        }

        $stored = $this->bodyImage->store('article-images', 'public');

        if ($stored === false) {
            throw new RuntimeException('The image could not be saved to disk.');
        }

        $this->uploadedImageUrl = StorageUrl::public($stored);
        $this->uploadedImageAlt = pathinfo(
            (string) $this->bodyImage->getClientOriginalName(),
            PATHINFO_FILENAME,
        );

        // The temporary upload is not needed any more.
        $this->reset('bodyImage');
    }

    /**
     * Insert the uploaded image into the markdown at the given
     * position (the caret). Returns the position the caret has to
     * move to, so the client can put the cursor back after the
     * text has been re-rendered.
     *
     * The old version appended the snippet at the end of the body
     * and joined it with a LITERAL `\n\n` (a single-quoted
     * string), so the body ended up with two backslashes in it.
     */
    public function insertImage(?int $position = null): int
    {
        $url = $this->uploadedImageUrl;

        if ($url === null || $url === '') {
            return 0;
        }

        $this->uploadedImageUrl = null;

        $markdown = $this->bodyMarkdown;
        $insertion = '!['.$this->uploadedImageAlt.']('.$url.')';

        $length = mb_strlen($markdown);
        $position = $position === null ? $length : max(0, min($position, $length));

        $before = mb_substr($markdown, 0, $position);
        $after = mb_substr($markdown, $position);

        $this->bodyMarkdown = $before.$insertion.$after;

        return mb_strlen($before.$insertion);
    }

    public function render(): View
    {
        return view('livewire.articles.editor');
    }
}
