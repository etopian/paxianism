<?php

declare(strict_types=1);

namespace App\Livewire\Tracks;

use App\Enums\TrackLicense;
use App\Jobs\ProcessTrackAudio;
use App\Livewire\Actions\DeleteTrack;
use App\Livewire\Actions\PostComment;
use App\Livewire\Actions\ReplaceTrackAudio;
use App\Livewire\Actions\ToggleFollow;
use App\Livewire\Actions\ToggleRepost;
use App\Livewire\Actions\ToggleTrackLike;
use App\Livewire\Actions\UpdateTrack;
use App\Models\Article;
use App\Models\Comment;
use App\Models\Genre;
use App\Models\Persona;
use App\Models\Track;
use App\Rules\NoSelfReference;
use App\Rules\SupportedAudioMime;
use App\Rules\SupportedImageMime;
use App\Support\ActingPersona;
use App\Support\CoverColorExtractor;
use App\Support\Seo;
use App\Support\SeoContext;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Public-facing track page. Renders metadata, waveform preview, comments,
 * like/follow/delete controls. Phase 3 wires the page-level Livewire
 * actions; the actual audio playback happens in
 * `App\Livewire\Player\GlobalPlayer` (sticky bottom bar) so playback
 * survives navigation.
 *
 * @property-read Collection<int, Comment> $comments
 * @property-read list<array{id:int,persona_id:int,name:string,username:string,avatar_path:?string,initials:string,timestamp_ms:int}> $commentMarkers
 * @property-read bool $audioIsMissing
 * @property-read bool $isStuckProcessing
 * @property-read bool $canReplaceAudio
 * @property-read Collection<int, Article> $referencingArticles
 * @property-read Collection<int, Track> $relatedTracks
 */
#[Layout('layouts.landing')]
#[Title('Track')]
class Show extends Component
{
    use WithFileUploads;

    #[Locked]
    public Track $track;

    public string $newCommentBody = '';

    /**
     * ID of the comment this composer is currently replying to, or
     * null for a top-level comment.
     *
     * Driven by the per-row "Reply" buttons. When set, the composer
     * renders a "Replying to @username [Cancel]" header above the
     * textarea, scrolls into view, and focuses itself; `postComment`
     * passes it through to `PostComment::post($track, $body, $ts,
     * $parentId)` so the new comment is created with `parent_id`
     * pointing at the original.
     *
     * Cleared on cancel and on a successful post (so the next
     * comment defaults back to top-level without the user having
     * to click "Cancel" first).
     */
    #[Locked]
    public ?int $replyToCommentId = null;

    // --- Edit form state ---

    /** Bound to <flux:modal wire:model="showEditModal">. */
    public bool $showEditModal = false;

    public string $editTitle = '';

    public string $editDescription = '';

    /**
     * The lyrics, as edited in the edit modal's "Lyrics" tab.
     */
    public string $editLyrics = '';

    public string $editTags = '';

    public string $editSlug = '';

    public bool $editIsPublic = true;

    /**
     * Owner-controlled flag on the "Advanced" tab of the
     * edit modal. When true, the track card's "More" menu
     * exposes a "Download" entry. Defaults to true so the
     * checkbox starts checked in the modal (matches the
     * DB column default, matches SoundCloud, opt-OUT
     * rather than opt-in).
     */
    public bool $editIsDownloadable = true;

    public bool $editRemoveCover = false;

    /** Livewire temporary upload slot; null means "keep current cover". */
    public mixed $editCover = null;

    /**
     * The four cover COLORS the card's gradient is built from.
     *
     * They are extracted from the cover image when the cover is
     * uploaded (see `Track::extractAndSaveCoverColors()`) and
     * stored in the `cover_colors` JSON column. The artist can
     * change every one of them from the edit modal's "Advanced"
     * tab -- a color input per color.
     *
     * The keys are the column's own:
     *   - `color_one_light` / `color_one_dark` -- the PRIMARY
     *     color (the card's gradient fades the primary into
     *     itself; the primary is also the waveform's tint);
     *   - `color_two_light` / `color_two_dark` -- the SECONDARY
     *     color (the track page's hero and the sidebar fade the
     *     primary into the secondary).
     *
     * The "_light" / "_dark" suffix names the PAGE the color is
     * used on: `*_light` is the variant used in DARK mode,
     * `*_dark` the one used in LIGHT mode.
     *
     * A public array property is untrusted input: the values are
     * validated as hex colors before they are saved, and the
     * action normalises them again. The property itself is
     * `mixed` -- the browser sends whatever it likes, and a typed
     * property would turn a wrong payload into a TypeError.
     *
     * @var array<string, mixed>|null
     */
    public mixed $editCoverColors = [
        'color_one_light' => '',
        'color_one_dark' => '',
        'color_two_light' => '',
        'color_two_dark' => '',
    ];

    /**
     * The replacement audio file (Livewire temporary upload).
     *
     * `null` means "nothing picked yet". The file is only written
     * to disk when `replaceAudio()` runs.
     */
    public mixed $audioFile = null;

    /**
     * Whether the new file's own metadata (its ID3 tags and its
     * embedded cover) may fill the track's fields -- the title, the
     * main artists, the genre and the cover image.
     *
     * It is ON by default: the file usually knows better than the
     * form does (a new take of a track whose title was never set,
     * a file that carries the album art). The artist unticks it to
     * keep the track's fields exactly as they are.
     */
    public bool $useFileMetadata = true;

    /** Bound to <flux:modal wire:model="showAudioModal">. */
    public bool $showAudioModal = false;

    // --- The metadata the upload form collects ---

    /** "Main Artist(s)", comma separated. */
    public string $editArtists = '';

    /** The id of the primary genre; 0 means "no genre". */
    public int $editGenreId = 0;

    /** The licensing choice (see App\Enums\TrackLicense). */
    public string $editLicense = 'all-rights-reserved';

    public bool $editIsExplicit = false;

    public bool $editContainsMusic = true;

    public string $editPurchaseUrl = '';

    public string $editLabelName = '';

    public string $editReleaseTitle = '';

    public string $editReleaseDate = '';

    public string $editPublisher = '';

    public string $editComposer = '';

    public string $editIsrc = '';

    public string $editPLine = '';

    public function mount(Persona $persona, Track $track): void
    {
        // The URL shape is `/p/{persona:slug}/track/{track:slug}`
        // so the publishing PERSONA is part of the URL. Reject
        // requests where the track's persona doesn't match the
        // URL's persona -- this catches a hand-crafted URL like
        // `/p/demo/track/other-song` and prevents URL smuggling.
        // 404 (not 403) so the existence of a track under another
        // persona's slug doesn't leak.
        abort_unless((int) $track->persona_id === (int) $persona->id, 404);

        $viewer = Auth::user();
        $isManager = $viewer !== null && $track->persona->isManagedBy($viewer);

        // Visibility: the policy owns the rule (a private track, a
        // blocked persona and the `moderate-content` reviewer are
        // all covered by `TrackPolicy::view`). It is a 404 and NOT a
        // 403: the existence of a track under another persona's slug
        // must not leak.
        if (! Gate::allows('view', $track)) {
            abort(404);
        }

        // Visibility: a track whose waveform is not ready yet is
        // hidden from everybody (the `processed` global scope keeps
        // it out of every feed). A manager of the persona still
        // gets the page -- the upload redirects here, and the page
        // carries the "still processing" banner with the retry
        // button.
        if (! $track->isProcessed() && ! $isManager) {
            abort(404);
        }

        // The genre is shown next to the artist on the page, so
        // it is eager-loaded (one query, not one per track).
        $track->loadMissing('primaryGenre');

        $this->track = $track;

        // Auto-open the edit modal when the user
        // arrived via the `?edit=1` deep-link from
        // the edit button on a track card (see
        // `resources/views/components/track-card-soundcloud.blade.php`).
        // The card can't host the modal itself --
        // the Flux modal lives on the track page
        // because that's where the track's full
        // state is -- so the card navigates to the
        // page with a query param and the page
        // pre-opens the modal. `openEditModal()`
        // is owner-gated; a non-owner following
        // the same URL is silently ignored so
        // they don't see a confusing "edit" modal
        // for a track they don't own. The
        // `request()->boolean(...)` read is cheap
        // and only fires once per mount; we don't
        // need to wire it as a property.
        if (request()->boolean('edit') && $viewer !== null && $viewer->can('update', $track)) {
            $this->openEditModal();
        }
    }

    /**
     * Top-level comments with their replies eager-loaded, newest
     * first at the top level and oldest first within each thread.
     *
     * The query restricts to `parent_id IS NULL` so the top-level
     * list doesn't double-count replies; replies are loaded via
     * the `replies.user` eager-load. The eager load uses the
     * `(id, name, username, avatar_path)` projection — the four
     * columns the comment row + replies + the comment-marker
     * overlay actually need — so each thread is fetched with
     * at most two SQL queries regardless of reply count.
     *
     * Returned as a `Collection<int, Comment>` so the Blade view
     * can iterate without a wrapper.
     *
     * @return Collection<int, Comment>
     */
    #[Computed]
    public function comments(): Collection
    {
        return $this->track->comments()
            ->whereNull('parent_id')
            ->with(['persona:id,name,slug,avatar_path', 'replies.persona:id,name,slug,avatar_path'])
            ->latest()
            ->get();
    }

    /**
     * The comment the composer is currently replying to, hydrated
     * with the user relation so the "Replying to @username" header
     * can render without an N+1.
     *
     * Returns `null` when:
     *   - the composer is in top-level mode (`replyToCommentId`
     *     is null), or
     *   - the reply target was deleted between click and render
     *     (e.g. the comment author removed it in another tab) —
     *     the Blade view treats this as "no reply target" and
     *     falls back to the regular composer.
     *
     * The lookup is scoped to the current track so a malicious
     * `replyToCommentId` value (set via Livewire's JS bridge or
     * a hand-crafted request) can't pull a comment from a
     * different track into the page.
     */
    #[Computed]
    public function replyTarget(): ?Comment
    {
        if ($this->replyToCommentId === null) {
            return null;
        }

        return $this->track->comments()
            ->with('persona:id,name,slug,avatar_path')
            ->find($this->replyToCommentId);
    }

    /**
     * Look up users by username prefix for the @ mention
     * autocomplete. Called from the comment-composer Alpine data
     * factory via `$wire.call('searchUsers', partial)` whenever
     * the user types `@partial` in the textarea.
     *
     * The result is a list of plain arrays (not `User` models)
     * so the JS side can read `username`, `name`, and
     * `avatar_path` without a separate projection — and so the
     * payload is small enough to roundtrip on every keystroke
     * without a debounce (the response is well under 2 KB even
     * with full usernames + 50-char names + avatar paths).
     *
     * `LIKE 'partial%'` is prefix-only so the user sees the
     * most-likely matches first as they type. A user who wants
     * to mention someone whose name doesn't prefix-match has
     * to type more characters — that's the same UX Twitter and
     * SoundCloud use, and the LIKE pattern is sargable so the
     * query stays fast even on large `users` tables.
     *
     * The current user is filtered out so suggesting
     * "@yourself" is impossible — the user knows their own
     * username and mentioning themselves adds nothing.
     *
     * @return list<array{id:int, username:string, name:string, avatar_path:?string}>
     */
    public function searchUsers(string $query): array
    {
        $q = trim($query);

        if ($q === '' || strlen($q) > 30) {
            return [];
        }

        // Mentions name PERSONAS (the public identities), not
        // accounts -- an @mention must never expose who manages
        // whom.
        $queryBuilder = Persona::query()
            ->where('slug', 'like', $q.'%')
            // A BLOCKED persona cannot be mentioned: its profile
            // page 404s, so the mention would point at nothing.
            ->whereNull('blocked_at')
            ->orderBy('slug')
            ->limit(10);

        // Filter the ACTIVE persona out so the autocomplete
        // doesn't suggest yourself.
        $actingId = ActingPersona::id();
        if ($actingId !== null) {
            $queryBuilder->where('id', '!=', $actingId);
        }

        return array_values($queryBuilder
            ->get(['id', 'slug', 'name', 'avatar_path'])
            ->map(fn (Persona $p): array => [
                'id' => (int) $p->id,
                'username' => $p->slug,
                'name' => $p->name,
                'avatar_path' => $p->avatar_path,
            ])
            ->all());
    }

    /**
     * Comments anchored to a playback timestamp, in chronological
     * order. Backs the waveform marker layer — each entry maps to
     * a 24 px avatar above the waveform so the user can see where
     * comments live and click one to seek there.
     *
     * Returned as a plain array (not a Collection of Comment)
     * because:
     *   - the view only needs projection fields, not model
     *     identity — the marker is just a dot/avatar on the
     *     waveform, not an editable record;
     *   - we eager-load `user` only with the three columns the
     *     marker rendering cares about (`id,name,username,
     *     avatar_path`), keeping the per-marker payload tiny;
     *   - `$user->initials()` is computed once on the PHP side
     *     and reused, so Blade doesn't have to call it per
     *     marker on every render;
     *   - the `(track_id, timestamp_ms)` composite index plus the
     *     `(track_id) WHERE timestamp_ms IS NOT NULL` partial
     *     index together give the planner an index-only path
     *     for this query.
     *
     * Empty array when the track has no timestamped comments,
     * which short-circuits the view's @if guard and avoids
     * rendering an empty overlay div.
     *
     * @return list<array{id:int,persona_id:int,name:string,username:string,avatar_path:?string,initials:string,timestamp_ms:int}>
     */
    #[Computed]
    public function commentMarkers(): array
    {
        // `array_values()` reindexes the array as a list so the
        // return type matches the `list<array{...}>` PHPDoc above.
        // Without it, PHPStan narrows the result to
        // `array<int, ...>` because Eloquent collections can keep
        // model primary-key keys through `->map()` → `->all()`,
        // and PHPStan can't prove reindexing happened.
        return array_values($this->track->comments()
            ->whereNotNull('timestamp_ms')
            ->with('persona:id,name,slug,avatar_path')
            ->orderBy('timestamp_ms')
            ->get()
            ->map(fn (Comment $c): array => [
                'id' => (int) $c->id,
                'persona_id' => (int) $c->persona_id,
                'name' => $c->persona->name,
                'username' => $c->persona->slug,
                'avatar_path' => $c->persona->avatar_path,
                'initials' => $c->persona->initials(),
                'timestamp_ms' => (int) $c->timestamp_ms,
            ])
            ->all());
    }

    /**
     * True when the audio file is missing on disk. Catches the case
     * where a track row exists but the underlying file was never
     * persisted (e.g. the original upload was rejected by PHP at the
     * SAPI level, or the storage was reset out from under us). The
     * page shows a clear "audio unavailable" state instead of
     * letting the player fail silently with a 404.
     *
     * The audio lives on the PRIVATE `tracks` disk, so that is the
     * first place to look; the public disk is the fallback for the
     * tracks that were uploaded before the audio moved (see
     * `tracks:migrate-audio-to-private`). The check mirrors
     * `AudioStreamController::audioLocation()`: if the
     * controller can serve the file, the track is NOT missing.
     */
    #[Computed]
    public function audioIsMissing(): bool
    {
        $path = $this->track->audio_path;

        if ($path === '') {
            return true;
        }

        foreach (['tracks', 'public'] as $disk) {
            if (Storage::disk($disk)->exists($path)) {
                return false;
            }
        }

        return true;
    }

    /**
     * True when the audio file is on disk but the waveform peaks
     * haven't been generated yet. Catches the case where the
     * ProcessTrackAudio job was dispatched, the queue worker
     * died, the job threw a transient error, or processing was
     * queued but never picked up. The track page surfaces a
     * "still processing" banner with retry + delete actions so
     * the owner isn't stuck on a broken track.
     *
     * Distinct from `audioIsMissing`: the audio file exists, so
     * the user can re-dispatch the job and it might succeed.
     */
    #[Computed]
    public function isStuckProcessing(): bool
    {
        if ($this->track->isProcessed()) {
            return false;
        }

        return ! $this->audioIsMissing;
    }

    /**
     * Whether the viewer may replace the audio of this track.
     *
     * Two things have to line up: the viewer has to be the OWNER
     * of the track, and they have to hold the `reupload-tracks`
     * permission (the `artist` role holds it). The check lives in
     * `TrackPolicy@replaceAudio`, so the button in the view and
     * the action that runs behind it always agree.
     */
    #[Computed]
    public function canReplaceAudio(): bool
    {
        $user = Auth::user();

        if ($user === null) {
            return false;
        }

        return $user->can('replaceAudio', $this->track);
    }

    /**
     * Open the "replace the audio" modal. Owner + permission only
     * (the same check the action runs).
     */
    public function openAudioModal(): void
    {
        if (! $this->canReplaceAudio()) {
            return;
        }

        $this->audioFile = null;
        $this->useFileMetadata = true;
        $this->resetErrorBag();
        $this->showAudioModal = true;
    }

    /**
     * Close the modal and drop the picked file.
     */
    public function closeAudioModal(): void
    {
        $this->showAudioModal = false;
        $this->audioFile = null;
        $this->useFileMetadata = true;
        $this->resetErrorBag();
    }

    /**
     * Replace the track's audio file with the picked one.
     *
     * The track keeps everything else -- its title, artwork, tags,
     * comments, likes and place in the playlists. Only the
     * recording is swapped, and the waveform is rebuilt in the
     * background.
     */
    public function replaceAudio(): void
    {
        if (! $this->canReplaceAudio()) {
            return;
        }

        $audioMaxKb = (int) ceil(((int) config('media.audio.max_bytes')) / 1024);

        $validated = $this->validate([
            'audioFile' => [
                'required',
                'file',
                'max:'.$audioMaxKb,
                new SupportedAudioMime,
            ],
        ]);

        (new ReplaceTrackAudio)->replace(
            $this->track,
            $validated['audioFile'],
            $this->useFileMetadata,
        );

        // The row now points at the new file and the waveform is
        // gone (the job rebuilds it), so the in-memory model has
        // to be refreshed.
        $this->track->refresh();

        $this->closeAudioModal();

        Flux::toast(
            variant: 'success',
            text: $this->useFileMetadata
                ? __('The new recording is on its way and its metadata filled the track. The track will be playable again in a moment.')
                : __('The new recording is on its way. The track will be playable again in a moment.'),
        );
    }

    public function toggleLike(): void
    {
        $user = Auth::user();

        if ($user === null || ! Gate::forUser($user)->allows('like', $this->track)) {
            return;
        }

        (new ToggleTrackLike)->toggle($this->track);

        // The Like model's `created` / `deleted` event issues
        // a single `UPDATE tracks SET likes_count = likes_count + 1`
        // on the DB, but the in-memory $this->track still has
        // the old `likes_count` attribute. The view reads
        // `$track->likes_count` directly, so without a refresh
        // the count appears to lag by one cycle (like shows
        // 0 even though the row was created; unlike shows 1
        // even though the row was deleted). Refresh the
        // in-memory model so the next render sees the new value.
        $this->track->refresh();
    }

    public function toggleRepost(): void
    {
        $user = Auth::user();

        if ($user === null || ! Gate::forUser($user)->allows('repost', $this->track)) {
            return;
        }

        (new ToggleRepost)->toggle($this->track);
        $this->track->refresh();
    }

    public function toggleFollow(): void
    {
        $user = Auth::user();

        if ($user === null || ! Gate::forUser($user)->allows('follow', $this->track->persona)) {
            return;
        }

        (new ToggleFollow)->toggle($this->track->persona);
        // The follower's `following_count` and the followed's
        // `followers_count` are both incremented by the Follow
        // model's `created` event. We display `followers_count`
        // on the track page, so refresh the followed persona to
        // pick up the new count.
        $this->track->persona->refresh();
    }

    public function postComment(?int $timestampMs = null): void
    {
        $user = Auth::user();

        if ($user === null || ! Gate::forUser($user)->allows('comment', $this->track)) {
            return;
        }

        $body = trim($this->newCommentBody);

        if ($body === '') {
            return;
        }

        // Pass through the captured playback position (ms) so the
        // comment carries the timestamp at the moment the user hit
        // Post. The action layer clamps negatives to NULL so a
        // brief <0 reading from wavesurfer can't poison the column
        // — see `App\Livewire\Actions\PostComment::post()`.
        //
        // `replyToCommentId` (set by `startReply()`) is forwarded
        // to the action so the new comment is created with
        // `parent_id` pointing at the reply target. We snapshot
        // the value into a local first, then clear the state in
        // the same pass so the composer falls back to top-level
        // mode for the next comment without an extra roundtrip.
        $parentId = $this->replyToCommentId;

        (new PostComment)->post($this->track, $body, $timestampMs, $parentId);

        // Reset the textarea immediately so the next comment
        // starts from a clean state. The view's Alpine
        // `x-bind:disabled` watches this property through
        // `@entangle` and will re-enable the Post button the
        // moment the user starts typing again.
        $this->newCommentBody = '';
        $this->replyToCommentId = null;
        $this->resetErrorBag();

        // Refresh the track so the in-memory comments_count
        // matches the DB (Comment model's `created` event
        // fires an `increment`, which doesn't update the
        // in-memory Eloquent instance).
        $this->track->refresh();
        unset($this->comments);
        unset($this->replyTarget);
    }

    /**
     * Switch the composer into "reply" mode for the given comment.
     *
     * Side effects:
     *   - sets `replyToCommentId` so `postComment` knows which
     *     comment this is a reply to;
     *   - the Blade view's Alpine `composer` data factory watches
     *     this property and focuses + scrolls the textarea into
     *     view when it transitions from null to an integer.
     *
     * No-ops if the target comment doesn't exist on this track
     * (defence in depth — the Blade `wire:click` only renders
     * for comments on the current track, but a hand-crafted
     * request could pass an arbitrary id). The action layer
     * (`PostComment::post`) re-validates the parent inside a
     * transaction-like check, so a stale id fails the insert
     * with a ValidationException rather than silently creating
     * a top-level comment.
     */
    public function startReply(int $commentId): void
    {
        if (Auth::id() === null) {
            return;
        }

        $comment = $this->track->comments()
            ->with('persona:id,slug')
            ->find($commentId);
        if ($comment === null) {
            return;
        }

        $this->replyToCommentId = $commentId;

        // Prefill the body with `@username ` so the reply has
        // a starting point that auto-resolves to the right
        // profile. Only when the body is empty — if the user
        // has already started typing a top-level comment,
        // switching into reply mode shouldn't lose their work.
        // The body is trimmed before the check so a few stray
        // spaces don't block the prefill.
        if (trim($this->newCommentBody) === '') {
            $this->newCommentBody = '@'.$comment->persona->slug.' ';
        }
    }

    /**
     * Switch the composer back to top-level mode. Called by the
     * "Cancel" button in the reply-mode header. The next
     * `postComment` creates a fresh top-level comment regardless
     * of the previous target.
     */
    public function cancelReply(): void
    {
        $this->replyToCommentId = null;
        unset($this->replyTarget);
    }

    public function deleteComment(int $commentId): void
    {
        $comment = $this->track->comments()->find($commentId);

        if ($comment === null) {
            return;
        }

        // A manager of the track's persona can delete any comment
        // on the track; a comment's author persona may be deleted
        // by any account that manages it. The rule lives in
        // `CommentPolicy::delete()`.
        $user = Auth::user();
        if ($user === null) {
            return;
        }

        if (! Gate::forUser($user)->allows('delete', $comment)) {
            return;
        }

        $comment->delete();

        // Refresh the track so the in-memory comments_count
        // matches the DB (Comment model's `deleted` event
        // fires a `decrement`, which doesn't update the
        // in-memory Eloquent instance).
        $this->track->refresh();
        unset($this->comments);
    }

    public function deleteTrack(): void
    {
        (new DeleteTrack)->delete($this->track);

        // Send the owner back to their library / home; the show page is
        // about to 404 anyway.
        $this->redirectRoute('home', navigate: true);
    }

    /**
     * Re-dispatch the background processing job for a track that's
     * stuck in the "still processing" state. Owner-only — a
     * non-owner clicking through would get a no-op, and the policy
     * gate inside `DeleteTrack` is mirrored here as a defensive
     * measure.
     *
     * The job is idempotent: it overwrites the peaks JSON and
     * re-probes duration on every run, so re-dispatching after a
     * previous failure is safe.
     */
    public function retryProcessing(): void
    {
        $user = Auth::user();

        if ($user === null || ! Gate::forUser($user)->allows('retryProcessing', $this->track)) {
            return;
        }

        ProcessTrackAudio::dispatch($this->track->id);

        $this->track->refresh();
    }

    /**
     * Open the edit modal and pre-populate the form with
     * the track's current values. Owner-only.
     */
    public function openEditModal(): void
    {
        $user = Auth::user();

        if ($user === null || ! $user->can('update', $this->track)) {
            return;
        }

        $this->editTitle = $this->track->title;
        $this->editDescription = $this->track->description ?? '';
        $this->editLyrics = $this->track->lyrics ?? '';
        $this->editTags = is_array($this->track->tags)
            ? implode(', ', $this->track->tags)
            : '';
        $this->editSlug = $this->track->slug;
        $this->editIsPublic = (bool) $this->track->is_public;
        $this->editIsDownloadable = (bool) $this->track->is_downloadable;
        $this->editRemoveCover = false;
        $this->editCover = null;
        $this->editCoverColors = $this->coverColorsForForm();
        $this->editArtists = implode(', ', $this->track->artistNames());
        $this->editGenreId = (int) ($this->track->primary_genre_id ?? 0);
        $this->editLicense = $this->track->trackLicense()->value;
        $this->editIsExplicit = (bool) $this->track->is_explicit;
        $this->editContainsMusic = (bool) $this->track->contains_music;
        $this->editPurchaseUrl = $this->track->purchase_url ?? '';
        $this->editLabelName = $this->track->label_name ?? '';
        $this->editReleaseTitle = $this->track->release_title ?? '';
        $this->editReleaseDate = $this->track->release_date?->format('Y-m-d') ?? '';
        $this->editPublisher = $this->track->publisher ?? '';
        $this->editComposer = $this->track->composer ?? '';
        $this->editIsrc = $this->track->isrc ?? '';
        $this->editPLine = $this->track->p_line ?? '';
        $this->resetErrorBag();

        $this->showEditModal = true;
    }

    /**
     * Close the edit modal and clear the form state.
     * Called on cancel and after a successful save.
     */
    public function closeEditModal(): void
    {
        $this->showEditModal = false;
        $this->editTitle = '';
        $this->editDescription = '';
        $this->editLyrics = '';
        $this->editTags = '';
        $this->editSlug = '';
        $this->editIsPublic = true;
        $this->editIsDownloadable = true;
        $this->editRemoveCover = false;
        $this->editCover = null;
        $this->editCoverColors = [
            'color_one_light' => '',
            'color_one_dark' => '',
            'color_two_light' => '',
            'color_two_dark' => '',
        ];
        $this->editArtists = '';
        $this->editGenreId = 0;
        $this->editLicense = 'all-rights-reserved';
        $this->editIsExplicit = false;
        $this->editContainsMusic = true;
        $this->editPurchaseUrl = '';
        $this->editLabelName = '';
        $this->editReleaseTitle = '';
        $this->editReleaseDate = '';
        $this->editPublisher = '';
        $this->editComposer = '';
        $this->editIsrc = '';
        $this->editPLine = '';
        $this->resetErrorBag();
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $coverMaxKb = (int) ceil(((int) config('media.cover.max_bytes')) / 1024);

        $editGenreRules = ['nullable', 'integer', 'min:0'];
        if ($this->editGenreId > 0) {
            $editGenreRules[] = 'exists:genres,id';
        }

        return [
            'editTitle' => ['required', 'string', 'min:1', 'max:255'],
            'editDescription' => ['nullable', 'string', 'max:5000'],
            'editLyrics' => ['nullable', 'string', 'max:20000'],
            'editTags' => ['nullable', 'string', 'max:255'],
            'editSlug' => [
                'required',
                'string',
                'min:1',
                'max:255',
                // Lowercase letters, digits, and hyphens. No
                // leading or trailing hyphens, no double
                // hyphens. Matches the output of `Str::slug()`,
                // which the updatedEditSlug sanitizer runs on
                // every keystroke so users typing
                // "My Cool Track!" see "my-cool-track" in the
                // field as they type. The regex is the runtime
                // contract; the sanitizer is the user-friendly
                // surface.
                'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                // The `tracks` table has a global UNIQUE
                // constraint on `slug` (see
                // 2026_01_28_000002_create_tracks_table.php),
                // so the slug must be unique across all
                // tracks, not just the current owner's. The
                // current track is excluded (`->ignore(...)`)
                // so saving without changing the slug
                // doesn't fail its own uniqueness check.
                Rule::unique('tracks', 'slug')
                    ->ignore($this->track->id),
            ],
            'editIsPublic' => ['boolean'],
            'editIsDownloadable' => ['boolean'],
            'editCover' => ['nullable', 'file', 'max:'.$coverMaxKb, new SupportedImageMime],
            // The four cover colors. A color input always submits
            // `#rrggbb`, so the pattern is the whole contract --
            // and an EMPTY value is allowed (the artist cleared a
            // color: it falls back to the cover's own color).
            'editCoverColors' => ['array'],
            'editCoverColors.color_one_light' => ['string', 'regex:/^(#[0-9a-fA-F]{6})?$/'],
            'editCoverColors.color_one_dark' => ['string', 'regex:/^(#[0-9a-fA-F]{6})?$/'],
            'editCoverColors.color_two_light' => ['string', 'regex:/^(#[0-9a-fA-F]{6})?$/'],
            'editCoverColors.color_two_dark' => ['string', 'regex:/^(#[0-9a-fA-F]{6})?$/'],
            'editArtists' => ['nullable', 'string', 'max:255', new NoSelfReference],
            // The genre is optional: the select uses 0 for "no
            // genre", so the `exists` rule only applies to a real
            // id.
            'editGenreId' => $editGenreRules,
            'editLicense' => ['required', 'string', Rule::in(array_column(TrackLicense::cases(), 'value'))],
            'editIsExplicit' => ['boolean'],
            'editContainsMusic' => ['boolean'],
            'editPurchaseUrl' => ['nullable', 'string', 'url', 'max:2048'],
            'editLabelName' => ['nullable', 'string', 'max:255'],
            'editReleaseTitle' => ['nullable', 'string', 'max:255'],
            'editReleaseDate' => ['nullable', 'date_format:Y-m-d'],
            'editPublisher' => ['nullable', 'string', 'max:255'],
            'editComposer' => ['nullable', 'string', 'max:255'],
            'editIsrc' => ['nullable', 'string', 'max:20', 'regex:/^[A-Z]{2}[A-Z0-9]{3}\d{7}$/'],
            'editPLine' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function validationAttributes(): array
    {
        return [
            'editTitle' => 'title',
            'editDescription' => 'description',
            'editLyrics' => 'lyrics',
            'editTags' => 'tags',
            'editSlug' => 'URL slug',
            'editIsPublic' => 'visibility',
            'editIsDownloadable' => 'download permission',
            'editCover' => 'cover image',
            'editArtists' => 'main artist',
            'editGenreId' => 'genre',
            'editLicense' => 'license',
            'editPurchaseUrl' => 'buy link',
            'editLabelName' => 'record label',
            'editReleaseTitle' => 'release title',
            'editReleaseDate' => 'release date',
            'editIsrc' => 'ISRC',
            'editPLine' => 'P line',
        ];
    }

    /**
     * Sanitize the slug as the user types. The form
     * accepts any text; `Str::slug()` lowercases,
     * strips non-alphanumeric characters, replaces
     * whitespace with hyphens, and collapses /
     * trims leading and trailing hyphens. The
     * resulting string is guaranteed to match the
     * regex in `rules()` and to be a valid URL
     * component, so the user can't end up with a
     * slug that fails validation because they typed
     * capitals, spaces, or punctuation.
     *
     * `Str::slug('')` returns an empty string, so a
     * transient empty field is preserved (the
     * `required` rule on save catches it).
     */
    public function updatedEditSlug(string $value): void
    {
        $this->editSlug = Str::slug($value);
    }

    /**
     * Persist the edit form. Validates, dispatches to
     * UpdateTrack, refreshes the in-memory model, and
     * closes the modal. Owner-only (enforced by the
     * policy inside the action).
     */
    public function saveEdit(): void
    {
        $user = Auth::user();

        if ($user === null || ! $user->can('update', $this->track)) {
            return;
        }

        $validated = $this->validate();

        $tags = $this->normaliseTags($validated['editTags']);

        try {
            (new UpdateTrack)->update(
                $this->track,
                [
                    'title' => $validated['editTitle'],
                    'description' => $validated['editDescription'] ?? null,
                    'lyrics' => $validated['editLyrics'] ?? null,
                    'tags' => $tags,
                    'slug' => $validated['editSlug'],
                    'is_public' => (bool) $validated['editIsPublic'],
                    'is_downloadable' => (bool) $validated['editIsDownloadable'],
                    'artists' => $this->normaliseTags($validated['editArtists'] ?? ''),
                    'primary_genre_id' => (int) $validated['editGenreId'] > 0 ? (int) $validated['editGenreId'] : null,
                    'license' => $validated['editLicense'],
                    'is_explicit' => (bool) $validated['editIsExplicit'],
                    'contains_music' => (bool) $validated['editContainsMusic'],
                    'purchase_url' => $validated['editPurchaseUrl'] ?? null,
                    'label_name' => $validated['editLabelName'] ?? null,
                    'release_title' => $validated['editReleaseTitle'] ?? null,
                    'release_date' => $validated['editReleaseDate'] ?? null,
                    'publisher' => $validated['editPublisher'] ?? null,
                    'composer' => $validated['editComposer'] ?? null,
                    'isrc' => $validated['editIsrc'] ?? null,
                    'p_line' => $validated['editPLine'] ?? null,
                ],
                $this->editCover,
                $this->editRemoveCover,
                $this->validatedCoverColors(),
            );
        } catch (ValidationException $e) {
            // Re-throw so Livewire's error bag gets populated
            // (e.g. file MIME rejected by SupportedImageMime
            // post-verify).
            throw $e;
        }

        // Refresh so the view's header (title, description,
        // tags, cover, is_public badge if any) reflects the
        // new values without a full page reload.
        $this->track->refresh();

        $this->closeEditModal();
    }

    /**
     * The track's cover colors as the edit form holds them.
     *
     * The four keys are always present (an empty string when the
     * track has no colors yet), so the color inputs always have a
     * value to show.
     *
     * @return array<string, string>
     */
    #[Computed]
    public function coverColors(): array
    {
        return $this->coverColorsForForm();
    }

    /**
     * The track's cover colors as the edit form holds them.
     *
     * The four keys are always present and always a valid hex
     * color: the track's own colors, or the BRAND palette for the
     * ones it does not have yet (a track whose cover has not been
     * analyzed). The pickers therefore always show a color, and the
     * artist can change any of them.
     *
     * @return array<string, string>
     */
    private function coverColorsForForm(): array
    {
        $colors = $this->track->getAttribute('cover_colors');
        $colors = is_array($colors) ? $colors : [];

        $form = [];

        foreach (CoverColorExtractor::KEYS as $key) {
            $value = $colors[$key] ?? null;
            $form[$key] = is_string($value) && preg_match('/^#[0-9a-fA-F]{6}$/', $value)
                ? strtolower($value)
                : CoverColorExtractor::DEFAULTS[$key];
        }

        return $form;
    }

    /**
     * The colors the artist chose, ready for the action.
     *
     * A color that is empty (or not a hex color) is DROPPED: the
     * action falls back to the track's own color for it. A payload
     * without a single usable color is null -- "no opinion" -- and
     * the action re-extracts the colors from the cover if the
     * cover changed.
     *
     * The colors that are UNCHANGED are "no opinion" too: the
     * pickers are filled with the track's colors (or the brand
     * palette), so a save that did not touch them must not write
     * anything -- otherwise every metadata edit would stamp the
     * brand palette onto a track that has no colors.
     *
     * @return array<string, string>|null
     */
    private function validatedCoverColors(): ?array
    {
        $colors = $this->editCoverColors;

        if (! is_array($colors)) {
            return null;
        }

        $baseline = $this->coverColorsForForm();
        $chosen = [];
        $changed = false;

        foreach (CoverColorExtractor::KEYS as $key) {
            $value = $colors[$key] ?? null;

            if (! is_string($value) || ! preg_match('/^#[0-9a-fA-F]{6}$/', $value)) {
                continue;
            }

            $chosen[$key] = strtolower($value);

            if ($chosen[$key] !== $baseline[$key]) {
                $changed = true;
            }
        }

        if ($chosen === [] || ! $changed) {
            return null;
        }

        return $chosen;
    }

    /**
     * Parse a comma-separated tag string into a deduplicated,
     * trimmed array. Shared with Upload so the two form
     * paths produce the same shape.
     *
     * @return array<int, string>
     */
    private function normaliseTags(string $raw): array
    {
        if ($raw === '') {
            return [];
        }

        $parts = array_map(
            static fn (string $tag): string => trim($tag),
            explode(',', $raw),
        );

        $parts = array_filter($parts, static fn (string $tag): bool => $tag !== '');

        return array_values(array_unique($parts));
    }

    /**
     * The ARTICLES that reference this track ("are about this
     * track" -- the `articles.track_id` link).
     *
     * The list is filtered through the POLICY (`ArticlePolicy::
     * view`), so it holds exactly the articles the current viewer
     * may open: the public ones, the ones whose persona is not
     * blocked, and -- for the track's own managers -- their own
     * private ones.
     *
     * @return Collection<int, Article>
     */
    #[Computed]
    public function referencingArticles(): Collection
    {
        return Article::query()
            ->where('track_id', $this->track->id)
            ->with('persona:id,name,slug')
            ->latest('created_at')
            ->get()
            ->filter(fn (Article $article): bool => Gate::allows('view', $article))
            ->values();
    }

    /**
     * The tracks related to this one -- the sidebar's "Related
     * tracks" block.
     *
     * Only the tracks the VIEWER may see are listed: the block
     * renders the related track's title and its cover, so a private
     * track of somebody else must not leak through it. The
     * relation itself is read through the model's global scopes
     * (`processed`, `persona_not_blocked`), so a track that is
     * still being processed or that belongs to a blocked persona
     * never shows up.
     *
     * @return Collection<int, Track>
     */
    #[Computed]
    public function relatedTracks(): Collection
    {
        return $this->track->relatedTracks()
            ->with('persona:id,name,slug')
            ->get()
            ->filter(fn (Track $related): bool => Gate::allows('view', $related))
            ->values();
    }

    public function render(): View
    {
        // The SEO metadata of the page: the title, the
        // description (with a line of the lyrics), the canonical
        // url and the structured data of the track.
        app(SeoContext::class)->set(Seo::forTrack($this->track));

        return view('livewire.tracks.show', [
            'track' => $this->track,
            'isOwner' => Auth::user() !== null && Auth::user()->can('update', $this->track),
            'authId' => Auth::id(),
            'audioIsMissing' => $this->audioIsMissing,
            'isStuckProcessing' => $this->isStuckProcessing,
            // Whether the viewer may replace the recording (the
            // owner + the `reupload-tracks` permission).
            'canReplaceAudio' => $this->canReplaceAudio,
            // Path-relative URL so the browser resolves it against
            // the current page's origin. An absolute URL built from
            // APP_URL would cause CORS failures when the user browses
            // on a hostname that doesn't match APP_URL (a common
            // local-dev gotcha with 127.0.0.1 vs localhost).
            //
            // Used by the `cardWaveform` Alpine factory on the
            // track page to render a peaks-only WaveSurfer
            // (no audio fetch). Audio playback is delegated
            // entirely to the global player at the bottom of
            // the layout -- the same pattern the
            // SoundCloud-style track card uses. A
            // `trackPagePlayer`-style local audio path is no
            // longer needed: the global player is always
            // mounted, and starting playback from the
            // track page just dispatches a `track-selected`
            // event the global player picks up.
            // The peaks live on the private `tracks` disk, so they
            // are streamed through the controller (same visibility
            // rule as the audio) rather than served as a static
            // file from the public disk -- see `Track::peaksUrl()`.
            'peaksUrl' => $this->track->peaksUrl(),
            // The genre catalogue for the edit modal's "Genre"
            // select. The list is short (a few dozen rows), so
            // it is loaded once per render.
            'genres' => Genre::query()->orderBy('name')->get(),
            // The articles that reference this track -- the
            // sidebar's "Articles" block.
            'referencingArticles' => $this->referencingArticles,
            // The tracks related to this one -- the sidebar's
            // "Related tracks" block.
            'relatedTracks' => $this->relatedTracks,
        ]);
    }
}
