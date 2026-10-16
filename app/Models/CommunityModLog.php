<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\CommunityModAction;
use Database\Factories\CommunityModLogFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;

/**
 * One row per moderator action in a community.
 * The table is append-only -- we never UPDATE or
 * DELETE rows, so the audit trail is immutable.
 *
 * `action` is a string from the
 * `CommunityModAction` enum (the `value` of the
 * case). The enum is cast on this model so
 * `$log->action` returns a typed `CommunityModAction`
 * rather than a string.
 *
 * `target_type` and `target_id` are a polymorphic
 * pair that points at the thing that was acted on
 * -- `post` -> `community_posts.id`,
 * `comment` -> `community_comments.id`,
 * `user` -> `users.id` for bans, etc. The
 * polymorphic `target()` relation resolves to
 * the right model. For `UpdateSettings` actions
 * the target is the community itself, and
 * target_id == community_id (with target_type =
 * 'community').
 *
 * `reason` is optional free text. For bans, the
 * same text is also written to the
 * `community_bans` row.
 *
 * @property int $id
 * @property int $community_id
 * @property int $actor_id
 * @property CommunityModAction $action
 * @property string|null $target_type
 * @property int|null $target_id
 * @property string|null $reason
 * @property Carbon $created_at
 * @property-read Community $community
 * @property-read User $actor
 * @property-read Model|null $target
 */
#[Fillable([
    'community_id',
    'actor_id',
    'action',
    'target_type',
    'target_id',
    'reason',
    'created_at',
])]
class CommunityModLog extends Model
{
    /** @use HasFactory<CommunityModLogFactory> */
    use HasFactory;

    /**
     * The mod log is append-only; we only track
     * `created_at`, no `updated_at`.
     */
    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'action' => CommunityModAction::class,
            'created_at' => 'datetime',
        ];
    }

    /**
     * The community this mod log entry belongs to.
     *
     * @return BelongsTo<Community, $this>
     */
    public function community(): BelongsTo
    {
        return $this->belongsTo(Community::class);
    }

    /**
     * The mod that performed the action.
     *
     * @return BelongsTo<User, $this>
     */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    /**
     * The thing the action was performed on
     * (polymorphic). May be a `CommunityPost`,
     * a `CommunityComment`, a `User`, or the
     * `Community` itself (for `UpdateSettings`).
     *
     * @return MorphTo<Model, $this>
     */
    public function target(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * Convenience constructor: build a new log
     * row with `created_at = now()` set. Use
     * this instead of `new CommunityModLog(...)`
     * to ensure the timestamp is always set.
     *
     * @param  array<string, mixed>  $attributes
     */
    public static function record(int $communityId, int $actorId, CommunityModAction $action, ?string $targetType = null, ?int $targetId = null, ?string $reason = null): self
    {
        return static::create([
            'community_id' => $communityId,
            'actor_id' => $actorId,
            'action' => $action->value,
            'target_type' => $targetType,
            'target_id' => $targetId,
            'reason' => $reason,
            'created_at' => now(),
        ]);
    }
}
