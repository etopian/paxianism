<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\CommunityPostKind;
use App\Support\StorageUrl;
use Database\Factories\CommunityPostFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A post inside a community. Posts have a `kind`
 * (Text / Image / Link), a markdown `body` (for
 * text posts and as optional context for image
 * / link posts), a `link_url` (for link posts), an
 * optional `flair` (a short label rendered next
 * to the title), and can pin a Track or an
 * Article (one or the other, not both -- enforced
 * in the model boot hook, not at the DB level
 * because SQLite CHECK constraints aren't
 * portable).
 *
 * Counter caches:
 *  - `score` is the net upvotes minus downvotes.
 *    It is recomputed in the CommunityPostVote
 *    boot hook (created / updated / deleted
 *    events).
 *  - `upvotes_count` and `downvotes_count` are
 *    kept separately for the "controversial" sort.
 *  - `comments_count` is the number of non-removed
 *    comments. It is updated in the
 *    CommunityComment boot hook.
 *  - `last_activity_at` is bumped to `now()` on
 *    each new comment (used to sort the "active"
 *    feed).
 *
 * Mod state:
 *  - `is_pinned` keeps the post at the top of the
 *    community feed.
 *  - `is_locked` prevents new comments.
 *  - `removed_at` / `removed_by` are the
 *    soft-delete state. The post remains in the
 *    table (mod log references it, the comment
 *    thread structure is preserved) and the read
 *    view shows "[removed]" in place of the
 *    title / body.
 *
 * The model uses `id` (not `slug`) as the route
 * key. Posts don't have user-facing slugs in the
 * MVP -- the canonical URL is
 * `/c/{community:slug}/post/{id}`. We might add
 * slugs in a future iteration.
 *
 * @property int $id
 * @property int $community_id
 * @property int $persona_id
 * @property string|null $title
 * @property string|null $body
 * @property string $kind
 * @property string|null $link_url
 * @property string|null $image_path
 * @property int|null $pinned_track_id
 * @property int|null $pinned_article_id
 * @property string|null $flair
 * @property int $score
 * @property int $upvotes_count
 * @property int $downvotes_count
 * @property int $comments_count
 * @property Carbon $last_activity_at
 * @property bool $is_pinned
 * @property bool $is_locked
 * @property Carbon|null $removed_at
 * @property int|null $removed_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Community $community
 * @property-read Persona $persona
 * @property-read Track|null $pinnedTrack
 * @property-read Article|null $pinnedArticle
 * @property-read Collection<int, CommunityComment> $comments
 * @property-read Collection<int, CommunityPostVote> $votes
 */
#[Fillable([
    'community_id',
    'persona_id',
    'title',
    'body',
    'kind',
    'link_url',
    'image_path',
    'pinned_track_id',
    'pinned_article_id',
    'flair',
    'is_pinned',
    'is_locked',
    'removed_at',
    'removed_by',
])]
class CommunityPost extends Model
{
    /** @use HasFactory<CommunityPostFactory> */
    use HasFactory;

    /**
     * Bootstrap the model.
     */
    protected static function boot(): void
    {
        parent::boot();

        // Pinning a track AND an article is
        // forbidden -- enforce at the model
        // layer (SQLite CHECK constraints are
        // not portable). A `LogicException` is
        // thrown because this is a programming
        // error, not a user-facing validation
        // failure. The same check applies to
        // both `creating` (initial save) and
        // `updating` (the user adding a pin to
        // an existing post) -- a post cannot
        // transition from "no pin" to "both"
        // any more than it can be created with
        // both.
        $guardPinUniqueness = static function (self $post): void {
            if ($post->pinned_track_id !== null && $post->pinned_article_id !== null) {
                throw new \LogicException(
                    'CommunityPost cannot pin both a track and an article; pin one or neither.'
                );
            }
        };

        static::creating($guardPinUniqueness);
        static::updating($guardPinUniqueness);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => CommunityPostKind::class,
            'is_pinned' => 'boolean',
            'is_locked' => 'boolean',
            'score' => 'integer',
            'upvotes_count' => 'integer',
            'downvotes_count' => 'integer',
            'comments_count' => 'integer',
            'last_activity_at' => 'datetime',
            'removed_at' => 'datetime',
        ];
    }

    /**
     * The community this post belongs to.
     *
     * @return BelongsTo<Community, $this>
     */
    public function community(): BelongsTo
    {
        return $this->belongsTo(Community::class);
    }

    /**
     * The persona that authored the post.
     *
     * @return BelongsTo<Persona, $this>
     */
    public function persona(): BelongsTo
    {
        return $this->belongsTo(Persona::class);
    }

    /**
     * The track pinned to this post (at most one).
     *
     * @return BelongsTo<Track, $this>
     */
    public function pinnedTrack(): BelongsTo
    {
        return $this->belongsTo(Track::class, 'pinned_track_id');
    }

    /**
     * The article pinned to this post (at most one).
     *
     * @return BelongsTo<Article, $this>
     */
    public function pinnedArticle(): BelongsTo
    {
        return $this->belongsTo(Article::class, 'pinned_article_id');
    }

    /**
     * Comments on this post, ordered by `score DESC,
     * created_at ASC` (the "best" sort).
     *
     * @return HasMany<CommunityComment, $this>
     */
    public function comments(): HasMany
    {
        return $this->hasMany(CommunityComment::class, 'post_id');
    }

    /**
     * Vote rows for this post.
     *
     * @return HasMany<CommunityPostVote, $this>
     */
    public function votes(): HasMany
    {
        return $this->hasMany(CommunityPostVote::class, 'post_id');
    }

    /**
     * The active persona's vote on this post (if any).
     * Used by the vote button component to decide
     * which arrow should be highlighted.
     */
    public function personaVote(?Persona $persona): ?int
    {
        if ($persona === null) {
            return null;
        }

        $row = $this->votes()
            ->where('persona_id', $persona->id)
            ->first();

        return $row?->value;
    }

    /**
     * The pinned item -- a Track or an Article --
     * rendered as a card at the top of the post.
     * Returns null if the post pins nothing.
     *
     * @return Track|Article|null
     */
    public function pinnedItem(): ?Model
    {
        if ($this->pinned_track_id !== null) {
            return $this->pinnedTrack;
        }
        if ($this->pinned_article_id !== null) {
            return $this->pinnedArticle;
        }

        return null;
    }

    /**
     * Whether this post has an image attached. The image
     * is stored on the public disk at
     * `community-post-images/{post_id}.{ext}`; a non-null
     * `image_path` means the row was created, but the file
     * might still be missing on disk (a transient state
     * during a delete -- callers should be defensive).
     */
    public function hasImage(): bool
    {
        return $this->image_path !== null && $this->image_path !== '';
    }

    /**
     * Path-relative public URL for the post image (or
     * empty string when no image is attached).
     *
     * The `?v=` query string is the model's `updated_at`
     * timestamp so the browser cache invalidates when the
     * post is updated (most commonly: the image was
     * replaced). We fall back to `updated_at` rather than
     * a file `lastModified` check because the file might
     * not exist on disk for a brief moment between delete
     * and re-create -- we don't want the URL to collapse
     * to a different shape mid-flight.
     */
    public function imageUrl(): string
    {
        if (! $this->hasImage()) {
            return '';
        }

        $version = $this->updated_at?->timestamp;
        $version = $version === null ? null : (int) $version;

        return StorageUrl::public((string) $this->image_path, $version);
    }

    /**
     * Whether the post has been removed by a mod.
     * The view shows "[removed]" in place of the
     * title / body, but the row remains in the
     * table so the comment thread structure is
     * preserved.
     */
    public function isRemoved(): bool
    {
        return $this->removed_at !== null;
    }

    /**
     * Whether the author can still edit this post.
     * The MVP enforces a 15-minute edit window
     * after creation; mods can still pin / lock /
     * remove past the window via the mod tools.
     */
    public function isEditableByAuthor(): bool
    {
        if ($this->isRemoved()) {
            return false;
        }

        return $this->created_at !== null
            && $this->created_at->diffInMinutes(now()) < 15;
    }

    /**
     * Query scope: visible (non-removed) posts.
     *
     * @param  Builder<self>  $query
     */
    /**
     * @param  Builder<self>  $query
     */
    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeVisible(Builder $query): Builder
    {
        return $query->whereNull('removed_at');
    }

    /**
     * Query scope: posts in a given community,
     * ordered for the default feed (pinned first,
     * then by score).
     *
     * @param  Builder<self>  $query
     */
    /**
     * @param  Builder<self>  $query
     */
    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeForFeed(Builder $query): Builder
    {
        return $query
            ->visible()
            ->orderByDesc('is_pinned')
            ->orderByDesc('score')
            ->orderByDesc('created_at');
    }
}
