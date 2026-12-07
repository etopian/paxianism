<?php

namespace App\Models;

use App\Notifications\PersonaFollowed;
use Database\Factories\FollowFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A follow: one persona following another persona.
 *
 * Followers follow PERSONAS, never accounts — following a band must
 * not subscribe anybody to the other projects of the people who
 * manage it.
 *
 * @property int $id
 * @property int $follower_persona_id
 * @property int $followed_persona_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Persona $follower
 * @property-read Persona $followed
 */
#[Fillable(['follower_persona_id', 'followed_persona_id'])]
class Follow extends Model
{
    /** @use HasFactory<FollowFactory> */
    use HasFactory;

    /**
     * Bootstrap the model.
     *
     * - Prevents self-follows at the model layer (the migration's unique
     *   constraint doesn't cover this case).
     * - Wires counter caches for both sides of the relation.
     */
    protected static function boot(): void
    {
        parent::boot();

        static::creating(function (self $follow): void {
            if ($follow->follower_persona_id === $follow->followed_persona_id) {
                throw new \LogicException('A persona cannot follow itself.');
            }
        });

        static::created(function (self $follow): void {
            // Follower's `following_count` and followed's `followers_count`
            // both go up by one.
            $follow->follower()->increment('following_count');
            $follow->followed()->increment('followers_count');

            // Notify the managers of the followed persona.
            $followed = $follow->followed;
            $follower = $follow->follower;

            $followed->notifyManagers(new PersonaFollowed($follower, $follow), $follower);
        });

        static::deleted(function (self $follow): void {
            $follow->follower()->decrement('following_count');
            $follow->followed()->decrement('followers_count');
        });
    }

    /**
     * Get the persona that is following.
     *
     * @return BelongsTo<Persona, $this>
     */
    public function follower(): BelongsTo
    {
        return $this->belongsTo(Persona::class, 'follower_persona_id');
    }

    /**
     * Get the persona being followed.
     *
     * @return BelongsTo<Persona, $this>
     */
    public function followed(): BelongsTo
    {
        return $this->belongsTo(Persona::class, 'followed_persona_id');
    }
}
