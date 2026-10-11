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
 * @property int|null $timestamp_ms Playback position (ms) when the
 *                                  comment was posted. Null when the user posted without active
 *                                  playback — these are still valid comments, just unanchored.
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User $user
 * @property-read Track $track
 */
#[Fillable(['user_id', 'track_id', 'body', 'timestamp_ms'])]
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
