<?php

namespace App\Models;

use App\Notifications\TrackCommented;
use Database\Factories\CommentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property int $track_id
 * @property string $body
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User $user
 * @property-read Track $track
 */
#[Fillable(['user_id', 'track_id', 'body'])]
class Comment extends Model
{
    /** @use HasFactory<CommentFactory> */
    use HasFactory;

    /**
     * Bootstrap the model.
     *
     * Wires the counter cache on `Track.comments_count`.
     */
    protected static function boot(): void
    {
        parent::boot();

        static::created(function (self $comment): void {
            $comment->track()->increment('comments_count');

            $track = $comment->track;
            if ($track->user_id !== $comment->user_id) {
                $track->user->notify(new TrackCommented($comment->user, $track, $comment));
            }
        });

        static::deleted(function (self $comment): void {
            $comment->track()->decrement('comments_count');
        });
    }

    /**
     * Get the user that posted the comment.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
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
}
