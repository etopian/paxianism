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
 * A like: one persona liking one track.
 *
 * Likes belong to the ACTIVE PERSONA, never to the account: a band
 * and its manager's solo project can like the same track
 * independently.
 *
 * @property int $id
 * @property int $persona_id
 * @property int $track_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Persona $persona
 * @property-read Track $track
 */
#[Fillable(['persona_id', 'track_id'])]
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
            // Scope-free counter update: the relation query would
            // hide a BLOCKED persona's track (or a processing one)
            // and silently skip the increment.
            Track::withoutGlobalScopes()->whereKey($like->track_id)->increment('likes_count');

            // Notify the managers of the track's persona (unless the
            // persona liked its own track — the action layer refuses
            // that; this is a belt-and-braces check).
            // Unscoped fetch: `$like->track` goes through the
            // global scopes, and a BLOCKED persona's track (or one
            // still being processed) would come back null here --
            // yet the owner may still like their own track.
            $track = Track::withoutGlobalScope('processed')->withoutGlobalScope('persona_not_blocked')->find($like->track_id);
            $liker = $like->persona;

            if ($track === null) {
                return;
            }

            if ($track->persona_id !== $like->persona_id) {
                $track->persona->notifyManagers(
                    new TrackLiked($liker, $track, $like),
                    $liker,
                );
            }
        });

        static::deleted(function (self $like): void {
            // Decrementing requires the row to still exist. After a
            // cascading delete (track deleted -> like deleted), the track
            // is already gone, so a decrement would be a no-op at the DB
            // level — but we still try the update, which matches zero rows
            // and is harmless.
            Track::withoutGlobalScopes()->whereKey($like->track_id)->decrement('likes_count');
        });
    }

    /**
     * Get the persona that liked the track.
     *
     * @return BelongsTo<Persona, $this>
     */
    public function persona(): BelongsTo
    {
        return $this->belongsTo(Persona::class);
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
