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
        //
        // The track is read WITHOUT the `processed` global scope:
        // a track that is still being processed is hidden by that
        // scope, so `$repost->track` would be NULL and the hook
        // would crash on it.
        static::creating(function (self $repost): void {
            $track = Track::withoutGlobalScope('processed')->find($repost->track_id);

            if ($track !== null && $repost->user_id === $track->user_id) {
                throw new \LogicException('You cannot repost your own track.');
            }
        });

        // Counter cache: the track's reposts_count mirrors the
        // number of reposts. Updated via the relation so we don't
        // load the parent.
        static::created(function (self $repost): void {
            // Unscoped, for the same reason as the `creating` hook
            // above: a track that is still being processed is
            // hidden by the `processed` global scope.
            $track = Track::withoutGlobalScope('processed')->find($repost->track_id);

            if ($track === null) {
                return;
            }

            $track->increment('reposts_count');

            $track->user->notify(new TrackReposted($repost->user, $track, $repost));
        });

        static::deleted(function (self $repost): void {
            $track = Track::withoutGlobalScope('processed')->find($repost->track_id);

            $track?->decrement('reposts_count');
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
