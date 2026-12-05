<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\CommunityPostVoteFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A single user's vote on a community post. One
 * row per (post, user) pair with a `value` of -1
 * (downvote) or +1 (upvote). The unique
 * (post_id, user_id) index enforces "one vote per
 * user per post" at the DB level.
 *
 * The model is the single source of truth for the
 * `community_posts.score` and
 * `upvotes_count` / `downvotes_count` counter
 * caches. The boot hook keeps all three columns
 * consistent across create / update / delete:
 *
 *  - `created`:    score += value,   up/down count
 *                  incremented by 1
 *  - `updated`:    score += new - old, up/down
 *                  count swapped (one decremented,
 *                  the other incremented)
 *  - `deleted`:    score -= value,   up/down count
 *                  decremented by 1
 *
 * The `wasChanged('value')` check on update
 * distinguishes "user toggled vote direction"
 * (old=+1, new=-1 or vice versa) from
 * "user un-voted and re-voted" (delete + create,
 * not an update). The unique index prevents
 * duplicate rows, so `updated` is the only way a
 * vote's value changes.
 *
 * @property int $id
 * @property int $post_id
 * @property int $persona_id
 * @property int $value
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read CommunityPost $post
 * @property-read Persona $persona
 */
#[Fillable([
    'post_id',
    'persona_id',
    'value',
])]
class CommunityPostVote extends Model
{
    /** @use HasFactory<CommunityPostVoteFactory> */
    use HasFactory;

    /**
     * `community_post_votes` has a `created_at` but
     * no `updated_at` -- we don't track updates
     * because a vote is either present or absent
     * (the unique index means the value can only
     * change via update, which doesn't need its
     * own timestamp). The `wasChanged('value')`
     * check on the `updated` listener reads the
     * original attribute from the model, not
     * from a column.
     */
    public const UPDATED_AT = null;

    /**
     * Bootstrap the model.
     */
    protected static function boot(): void
    {
        parent::boot();

        static::created(function (self $vote): void {
            $delta = $vote->value;
            $vote->post()->increment('score', $delta);
            if ($delta > 0) {
                $vote->post()->increment('upvotes_count');
            } else {
                $vote->post()->increment('downvotes_count');
            }
        });

        static::updated(function (self $vote): void {
            // `updated` fires when the value changes
            // (e.g. user toggles from +1 to -1). The
            // delta is `new - old` for the score; the
            // up/down counts are swapped accordingly.
            if (! $vote->wasChanged('value')) {
                return;
            }

            $old = (int) $vote->getOriginal('value');
            $new = (int) $vote->value;
            $delta = $new - $old;

            $vote->post()->increment('score', $delta);

            // Decrement the old side, increment the new
            // side. Both updates are on the same row,
            // so they can be a single SQL statement
            // in theory, but `increment` on the
            // relation keeps the API simple.
            if ($old > 0) {
                $vote->post()->decrement('upvotes_count');
            } else {
                $vote->post()->decrement('downvotes_count');
            }
            if ($new > 0) {
                $vote->post()->increment('upvotes_count');
            } else {
                $vote->post()->increment('downvotes_count');
            }
        });

        static::deleted(function (self $vote): void {
            $delta = -((int) $vote->value);
            $vote->post()->increment('score', $delta);
            if ($vote->value > 0) {
                $vote->post()->decrement('upvotes_count');
            } else {
                $vote->post()->decrement('downvotes_count');
            }
        });
    }

    /**
     * The post this vote is on.
     *
     * @return BelongsTo<CommunityPost, $this>
     */
    public function post(): BelongsTo
    {
        return $this->belongsTo(CommunityPost::class, 'post_id');
    }

    /**
     * The persona that cast this vote.
     *
     * @return BelongsTo<Persona, $this>
     */
    public function persona(): BelongsTo
    {
        return $this->belongsTo(Persona::class);
    }
}
