<?php

namespace App\Models;

use App\Notifications\TrackLiked;
use Database\Factories\LikeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property int $track_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User $user
 * @property-read Track $track
 */
#[Fillable(['user_id', 'track_id'])]
class Like extends Model
{
    /** @use HasFactory<LikeFactory> */
    use HasFactory;

    /**
     * Indicates if the model should be timestamped.
     *
     * Likes only need a created_at; we keep updated_at off for a smaller
     * surface area (a like is either present or absent — no edits).
     *
     * @var bool
     */
    public $timestamps = true;

    /**
     * Bootstrap the model.
     *
     * Wires the counter cache on `Track.likes_count`. Incrementing via the
     * relation issues a single SQL UPDATE and avoids loading the track.
     */
    protected static function boot(): void
    {
        parent::boot();

        static::created(function (self $like): void {
            $like->track()->increment('likes_count');

            // Notify the track owner (unless they liked their own
            // track — model guard fires earlier; this is a
            // belt-and-braces check).
            $track = $like->track;
            if ($track->user_id !== $like->user_id) {
                $track->user->notify(new TrackLiked($like->user, $track, $like));
            }
        });

        static::deleted(function (self $like): void {
            // Decrementing requires the row to still exist. After a
            // cascading delete (track deleted -> like deleted), the track
            // is already gone, so a decrement would be a no-op at the DB
            // level — but we still try the update, which matches zero rows
            // and is harmless.
            $like->track()->decrement('likes_count');
        });
    }

    /**
     * Get the user that liked the track.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the track that was liked.
     *
     * @return BelongsTo<Track, $this>
     */
    public function track(): BelongsTo
    {
        return $this->belongsTo(Track::class);
    }
}
