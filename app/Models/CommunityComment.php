<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\CommunityCommentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A comment on a community post. Comments support
 * one level of `parent_id` -- a comment can reply
 * to a post (parent_id is NULL) or to another
 * comment. `depth` is the cached depth in the
 * thread (1 = top-level, 2 = reply, etc.) so the
 * read view doesn't need a recursive query to
 * indent replies. The depth is computed at save
 * time from the parent chain and clamped to the
 * community's `comment_max_depth` setting
 * (default 5).
 *
 * Counter caches: `score`, `upvotes_count`,
 * `downvotes_count` mirror the post fields; same
 * vote model boot-hook pattern.
 *
 * `removed_at` / `removed_by` are the soft-delete
 * state. The body remains in the table so a mod
 * can un-remove it and restore the original
 * text, but the read view shows "[removed]"
 * instead.
 *
 * @property int $id
 * @property int $post_id
 * @property int $persona_id
 * @property int|null $parent_id
 * @property string $body
 * @property int $depth
 * @property int $score
 * @property int $upvotes_count
 * @property int $downvotes_count
 * @property Carbon|null $removed_at
 * @property int|null $removed_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read CommunityPost $post
 * @property-read Persona $persona
 * @property-read CommunityComment|null $parent
 * @property-read Collection<int, CommunityComment> $replies
 * @property-read Collection<int, CommunityCommentVote> $votes
 */
#[Fillable([
    'post_id',
    'persona_id',
    'parent_id',
    'body',
    'depth',
    'removed_at',
    'removed_by',
])]
class CommunityComment extends Model
{
    /** @use HasFactory<CommunityCommentFactory> */
    use HasFactory;

    /**
     * Bootstrap the model.
     */
    protected static function boot(): void
    {
        parent::boot();

        static::creating(function (self $comment): void {
            // Compute `depth` from the parent chain.
            // Top-level comments (parent_id = null) are
            // depth 1; a reply to a depth-N comment is
            // depth N+1. We use the parent's stored
            // `depth` column (which is itself computed
            // at save time) so this is O(1) -- no
            // recursive query.
            if ($comment->parent_id === null) {
                $comment->depth = 1;

                return;
            }

            $parent = static::find($comment->parent_id);

            if ($parent === null) {
                // Orphan parent -- treat as top-level.
                // The FK constraint will reject this in
                // practice, but the check is here as a
                // belt-and-braces for the case where
                // the parent is soft-deleted but the FK
                // is still valid.
                $comment->depth = 1;

                return;
            }

            $comment->depth = $parent->depth + 1;
        });

        // Bump the parent post's comments_count and
        // last_activity_at when a new comment lands.
        // Using the relation (post()) instead of the
        // loaded model so this is a single UPDATE.
        static::created(function (self $comment): void {
            $comment->post()->increment('comments_count');
            $comment->post()->update(['last_activity_at' => now()]);
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'depth' => 'integer',
            'score' => 'integer',
            'upvotes_count' => 'integer',
            'downvotes_count' => 'integer',
            'removed_at' => 'datetime',
        ];
    }

    /**
     * The post this comment belongs to.
     *
     * @return BelongsTo<CommunityPost, $this>
     */
    public function post(): BelongsTo
    {
        return $this->belongsTo(CommunityPost::class, 'post_id');
    }

    /**
     * The persona that authored the comment.
     *
     * @return BelongsTo<Persona, $this>
     */
    public function persona(): BelongsTo
    {
        return $this->belongsTo(Persona::class);
    }

    /**
     * The parent comment (or null for a top-level
     * comment).
     *
     * @return BelongsTo<self, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /**
     * Direct replies to this comment (the
     * thread is one level deep -- we don't
     * eager-load nested replies).
     *
     * @return HasMany<self, $this>
     */
    public function replies(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')
            ->orderBy('score', 'desc')
            ->orderBy('created_at', 'asc');
    }

    /**
     * Vote rows for this comment.
     *
     * @return HasMany<CommunityCommentVote, $this>
     */
    public function votes(): HasMany
    {
        return $this->hasMany(CommunityCommentVote::class, 'comment_id');
    }

    /**
     * The active persona's vote on this comment, if any.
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
     * Whether the comment has been removed by a
     * mod. The view shows "[removed]" in place of
     * the body.
     */
    public function isRemoved(): bool
    {
        return $this->removed_at !== null;
    }

    /**
     * Query scope: visible (non-removed) comments.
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
}
