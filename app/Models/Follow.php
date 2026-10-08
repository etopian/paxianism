<?php

namespace App\Models;

use App\Notifications\UserFollowed;
use Database\Factories\FollowFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $follower_id
 * @property int $followed_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User $follower
 * @property-read User $followed
 */
#[Fillable(['follower_id', 'followed_id'])]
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
            if ($follow->follower_id === $follow->followed_id) {
                throw new \LogicException('A user cannot follow themselves.');
            }
        });

        static::created(function (self $follow): void {
            // Follower's `following_count` and followed's `followers_count`
            // both go up by one.
            $follow->follower()->increment('following_count');
            $follow->followed()->increment('followers_count');

            // Notify the followed user.
            $followed = $follow->followed;
            $follower = $follow->follower;
            $followed->notify(new UserFollowed($follower, $follow));
        });

        static::deleted(function (self $follow): void {
            $follow->follower()->decrement('following_count');
            $follow->followed()->decrement('followers_count');
        });
    }

    /**
     * Get the user who is following.
     *
     * @return BelongsTo<User, $this>
     */
    public function follower(): BelongsTo
    {
        return $this->belongsTo(User::class, 'follower_id');
    }

    /**
     * Get the user being followed.
     *
     * @return BelongsTo<User, $this>
     */
    public function followed(): BelongsTo
    {
        return $this->belongsTo(User::class, 'followed_id');
    }
}
