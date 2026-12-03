<?php

declare(strict_types=1);

namespace App\Livewire\Articles;

use App\Models\Article;
use App\Models\Track;
use App\Models\User;
use App\Rules\SupportedImageMime;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\Features\SupportFileUploads\WithFileUploads;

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
        /** @var User $user */
        $user = Auth::user();

        return Track::query()
            ->where('user_id', $user->id)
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
            $user = Auth::user();
            if ($user === null || $user->id !== $article->user_id) {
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
                ->where('user_id', $user?->id)
                ->first();
            if ($track !== null) {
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

        $article->fill([
            'user_id' => $user->id,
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
                throw new \RuntimeException('The cover image could not be saved to disk.');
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
            'user' => $user->username,
            'article' => $article->slug,
        ]);
    }

    /**
     * Insert an image URL into the
     * markdown textarea at the
     * current cursor position.
     * Called from the Alpine side of
     * the file-upload component when
     * a `![]()` image markdown string
     * has been constructed.
     */
    public function insertImage(string $url): void
    {
        $insertion = '![]('.$url.')';
        $this->bodyMarkdown = trim($this->bodyMarkdown.'\n\n'.$insertion);
    }

    public function render(): View
    {
        return view('livewire.articles.editor');
    }
}
