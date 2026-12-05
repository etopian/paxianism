<?php

namespace App\Models;

use App\Notifications\TrackCommented;
use Database\Factories\CommentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $persona_id
 * @property int $track_id
 * @property string $body
 * @property int|null $timestamp_ms Playback position (ms) when the
 *                                  comment was posted. Null when the user posted without active
 *                                  playback — these are still valid comments, just unanchored.
 * @property int|null $parent_id ID of the comment this one is a
 *                               reply to. NULL on top-level
 *                               comments. Self-FK with
 *                               cascadeOnDelete().
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Persona $persona
 * @property-read Track $track
 * @property-read Comment|null $parent
 * @property-read Collection<int, Comment> $replies
 */
#[Fillable(['persona_id', 'track_id', 'body', 'timestamp_ms', 'parent_id'])]
class Comment extends Model
{
    /** @use HasFactory<CommentFactory> */
    use HasFactory;

    /**
     * `timestamp_ms` is integer milliseconds; we cast it explicitly so
     * SQLite — which is loose about types — gives back an int to
     * callers rather than a string, and so PHPStan knows the type.
     */
    protected function casts(): array
    {
        return [
            'timestamp_ms' => 'integer',
        ];
    }

    /**
     * Bootstrap the model.
     *
     * Wires the counter cache on `Track.comments_count`.
     */
    protected static function boot(): void
    {
        parent::boot();

        static::created(function (self $comment): void {
            // Scope-free counter update (see Like::created).
            Track::withoutGlobalScopes()->whereKey($comment->track_id)->increment('comments_count');

            // Unscoped fetch: `$comment->track` goes through the
            // global scopes, and a BLOCKED persona's track (or one
            // still being processed) would come back null here --
            // yet the owner may still comment on their own track.
            $track = Track::withoutGlobalScope('processed')->withoutGlobalScope('persona_not_blocked')->find($comment->track_id);
            $author = $comment->persona;

            if ($track === null) {
                return;
            }

            if ($track->persona_id !== $comment->persona_id) {
                $track->persona->notifyManagers(
                    new TrackCommented($author, $track, $comment),
                    $author,
                );
            }
        });

        static::deleted(function (self $comment): void {
            Track::withoutGlobalScopes()->whereKey($comment->track_id)->decrement('comments_count');
        });
    }

    /**
     * Get the persona that posted the comment.
     *
     * @return BelongsTo<Persona, $this>
     */
    public function persona(): BelongsTo
    {
        return $this->belongsTo(Persona::class);
    }

    /**
     * Get the track the comment is on.
     *
     * @return BelongsTo<Track, $this>
     */
    public function track(): BelongsTo
    {
        return $this->belongsTo(Track::class);
    }

    /**
     * Get the parent comment this one is a reply to, if any.
     *
     * Returns `null` for top-level comments (the common case).
     * Replies are loaded on demand — the track page eager-loads
     * the parent via the `parent` relation only when rendering
     * the "Replying to @user" context label; top-level comments
     * never access it.
     *
     * @return BelongsTo<Comment, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /**
     * Get the direct replies to this comment, oldest first.
     *
     * The order is "oldest first" so the rendered thread reads
     * like a conversation (alice, then bob, then carol) rather
     * than the inverse chronological order the top-level list
     * uses — replies are an inline expansion of a single
     * comment, not a stream.
     *
     * Used by the track page's `#[Computed] comments` via
     * `->with('replies.user')` to avoid an N+1 when rendering
     * each thread. Counter cache for `replies` is NOT wired
     * here — the `Track.comments_count` already counts all
     * comments (top-level + replies), and a per-comment
     * `replies_count` would be a one-row read for every
     * rendered comment without buying us anything the eager
     * load doesn't already give us. If a future "show 3
     * replies, hide the rest" UI needs a count for the
     * collapse decision, switch to `withCount('replies')` in
     * the computed property and read `$comment->replies_count`
     * instead of `$comment->replies->count()`.
     *
     * @return HasMany<Comment, $this>
     */
    public function replies(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->oldest();
    }

    /**
     * Whether this comment is a reply to another comment.
     * Sugar for `$this->parent_id !== null` so the Blade view
     * can use `isReply()` without leaking the schema detail.
     */
    public function isReply(): bool
    {
        return $this->parent_id !== null;
    }

    /**
     * Render the comment body as safe HTML with @mentions
     * converted to persona profile links.
     *
     * The flow is "escape first, then linkify" so a user-typed
     * `<script>` can't sneak through the regex. The regex
     * matches `@username` only when:
     *
     *   - the `@` is at the start of the string or preceded by
     *     whitespace (the `(?<!\S)` look-behind rejects
     *     `user@example.com` style false positives — the `@` in
     *     an email is preceded by a non-space character);
     *   - the handle is `[a-z0-9_-]+`, matching the shape of a
     *     persona slug (so we never produce a link to a persona
     *     that couldn't exist on the platform).
     *
     * Unknown handles are still rendered as text — we don't
     * hit the DB per mention, so a `@nonexistentuser` is left
     * alone and styled like the rest of the body. The
     * `data-test="comment-mention"` attribute is the test
     * selector for the linkified form; the absence of the
     * attribute is the proof that a mention wasn't recognised.
     *
     * The replacement is performed with `e($this->body)` so
     * `&`, `<`, `>`, `"`, and `'` are already HTML entities by
     * the time the regex runs; the only HTML we emit is the
     * `<a>` we explicitly build, so the output is safe to
     * render with `{!! !!}`.
     */
    public function renderedBody(): string
    {
        $escaped = e($this->body);

        return (string) preg_replace(
            '/(?<!\S)@([a-z0-9_-]+)/i',
            '<a href="/p/$1" class="font-medium text-rose-600 hover:underline dark:text-rose-400" data-test="comment-mention">@$1</a>',
            $escaped,
        );
    }
}
