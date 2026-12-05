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
 * A repost: one persona surfacing somebody else's track on its own
 * profile.
 *
 * @property int $id
 * @property int $persona_id
 * @property int $track_id
 * @property Carbon $created_at
 * @property-read Persona $persona
 * @property-read Track $track
 */
#[Fillable(['persona_id', 'track_id', 'created_at'])]
class Repost extends Model
{
    /** @use HasFactory<RepostFactory> */
    use HasFactory;

    public $timestamps = false;

    protected static function boot(): void
    {
        parent::boot();

        // Prevent self-reposts. The DB unique constraint covers
        // (persona, track) so the same persona can't repost twice, but
        // nothing stops a persona from reposting its own track.
        //
        // The track is read WITHOUT the `processed` global scope:
        // a track that is still being processed is hidden by that
        // scope, so `$repost->track` would be NULL and the hook
        // would crash on it.
        static::creating(function (self $repost): void {
            $track = Track::withoutGlobalScope('processed')->withoutGlobalScope('persona_not_blocked')->find($repost->track_id);

            if ($track !== null && $repost->persona_id === $track->persona_id) {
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
            $track = Track::withoutGlobalScope('processed')->withoutGlobalScope('persona_not_blocked')->find($repost->track_id);

            if ($track === null) {
                return;
            }

            $track->increment('reposts_count');

            $reposter = $repost->persona;

            $track->persona->notifyManagers(
                new TrackReposted($reposter, $track, $repost),
                $reposter,
            );
        });

        static::deleted(function (self $repost): void {
            $track = Track::withoutGlobalScope('processed')->withoutGlobalScope('persona_not_blocked')->find($repost->track_id);

            $track?->decrement('reposts_count');
        });
    }

    /**
     * @return BelongsTo<Persona, $this>
     */
    public function persona(): BelongsTo
    {
        return $this->belongsTo(Persona::class);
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
