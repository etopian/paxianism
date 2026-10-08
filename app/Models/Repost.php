<?php

declare(strict_types=1);

namespace App\Models;

use App\Notifications\TrackReposted;
use Database\Factories\RepostFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property int $track_id
 * @property Carbon $created_at
 * @property-read User $user
 * @property-read Track $track
 */
#[Fillable(['user_id', 'track_id', 'created_at'])]
class Repost extends Model
{
    /** @use HasFactory<RepostFactory> */
    use HasFactory;

    public $timestamps = false;

    protected static function boot(): void
    {
        parent::boot();

        // Prevent self-reposts. The DB unique constraint covers
        // (user, track) so the same user can't repost twice, but
        // nothing stops a user from reposting their own track.
        static::creating(function (self $repost): void {
            if ($repost->user_id === $repost->track->user_id) {
                throw new \LogicException('You cannot repost your own track.');
            }
        });

        // Counter cache: the track's reposts_count mirrors the
        // number of reposts. Updated via the relation so we don't
        // load the parent.
        static::created(function (self $repost): void {
            $repost->track()->increment('reposts_count');

            $track = $repost->track;
            $track->user->notify(new TrackReposted($repost->user, $track, $repost));
        });

        static::deleted(function (self $repost): void {
            $repost->track()->decrement('reposts_count');
        });
    }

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
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
        ];
    }
}
