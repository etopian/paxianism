<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\CommunityCommentVoteFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A single user's vote on a community comment.
 * Same pattern as `CommunityPostVote` -- one row
 * per (comment, user) pair with a `value` of -1
 * or +1; the boot hook keeps
 * `community_comments.score` and
 * `upvotes_count` / `downvotes_count` in sync on
 * create / update / delete.
 *
 * @property int $id
 * @property int $comment_id
 * @property int $persona_id
 * @property int $value
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read CommunityComment $comment
 * @property-read Persona $persona
 */
#[Fillable([
    'comment_id',
    'persona_id',
    'value',
])]
class CommunityCommentVote extends Model
{
    /** @use HasFactory<CommunityCommentVoteFactory> */
    use HasFactory;

    /**
     * `community_comment_votes` has a `created_at`
     * but no `updated_at` -- same rationale as
     * CommunityPostVote. See that class for the
     * full explanation.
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
            $vote->comment()->increment('score', $delta);
            if ($delta > 0) {
                $vote->comment()->increment('upvotes_count');
            } else {
                $vote->comment()->increment('downvotes_count');
            }
        });

        static::updated(function (self $vote): void {
            if (! $vote->wasChanged('value')) {
                return;
            }

            $old = (int) $vote->getOriginal('value');
            $new = (int) $vote->value;
            $delta = $new - $old;

            $vote->comment()->increment('score', $delta);

            if ($old > 0) {
                $vote->comment()->decrement('upvotes_count');
            } else {
                $vote->comment()->decrement('downvotes_count');
            }
            if ($new > 0) {
                $vote->comment()->increment('upvotes_count');
            } else {
                $vote->comment()->increment('downvotes_count');
            }
        });

        static::deleted(function (self $vote): void {
            $delta = -((int) $vote->value);
            $vote->comment()->increment('score', $delta);
            if ($vote->value > 0) {
                $vote->comment()->decrement('upvotes_count');
            } else {
                $vote->comment()->decrement('downvotes_count');
            }
        });
    }

    /**
     * @return BelongsTo<CommunityComment, $this>
     */
    public function comment(): BelongsTo
    {
        return $this->belongsTo(CommunityComment::class, 'comment_id');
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
