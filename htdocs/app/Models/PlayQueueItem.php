<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\PlayQueueItemFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One track in a user's "now playing" / "up next" queue that
 * backs the persistent global player.
 *
 * @property int $id
 * @property int $user_id
 * @property int $track_id
 * @property int $position
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read User $user
 * @property-read Track $track
 *
 * @mixin Builder<PlayQueueItem>
 */
class PlayQueueItem extends Model
{
    /** @use HasFactory<PlayQueueItemFactory> */
    use HasFactory;

    protected $fillable = [
        'user_id',
        'track_id',
        'position',
    ];

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Track, $this>
     */
    public function track(): BelongsTo
    {
        return $this->belongsTo(Track::class);
    }

    /**
     * Scope: items in a user's queue, ordered by position.
     *
     * @param  Builder<PlayQueueItem>  $query
     * @return Builder<PlayQueueItem>
     */
    public function scopeForUser(Builder $query, int $userId): Builder
    {
        return $query->where('user_id', $userId)->orderBy('position');
    }
}
