<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\CommunityMemberFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Support\Carbon;

/**
 * Pivot table between users and communities, with
 * a `role` column on the row.
 *
 * The `(community_id, user_id)` unique index is
 * the source of truth for "is this user
 * subscribed to this community?" -- a duplicate
 * `create()` is rejected at the DB level, and the
 * `created` / `deleted` boot listeners below rely
 * on the uniqueness constraint to fire exactly
 * once per subscribe / unsubscribe.
 *
 * The role column holds one of the
 * CommunityRole enum's values. The default is
 * `Member` (a regular subscriber). When the
 * community is created, the owner's row is
 * inserted with `Owner` in a single transaction.
 * Admins and moderators are promoted via the
 * mod-management Livewire action.
 *
 * `subscribers_count` on the `communities` table
 * is the counter cache for the membership row's
 * lifecycle. The boot listener increments on
 * `created` and decrements on `deleted`. We
 * increment via the parent relation so the UPDATE
 * is a single SQL statement (no parent row load).
 *
 * @property int $id
 * @property int $community_id
 * @property int $user_id
 * @property string $role
 * @property Carbon $joined_at
 * @property-read Community $community
 * @property-read User $user
 */
#[Fillable([
    'community_id',
    'user_id',
    'role',
    'joined_at',
])]
class CommunityMember extends Pivot
{
    /** @use HasFactory<CommunityMemberFactory> */
    use HasFactory;

    /**
     * The pivot table name. Pivot models
     * default to the singular form of the
     * class name (`community_member`), but
     * our migration uses the plural form
     * (`community_members`) to match the
     * rest of the schema. Pin the table
     * explicitly so `CommunityMember::
     * create(...)` and `->where()` calls
     * resolve to the correct rows.
     */
    protected $table = 'community_members';

    /**
     * `community_members` has no `updated_at` column --
     * the `joined_at` timestamp is the only timestamp
     * we track. The model uses `created_at` for the
     * pivot's "when did this user join" query.
     */
    public $timestamps = false;

    /**
     * Bootstrap the model.
     */
    protected static function boot(): void
    {
        parent::boot();

        // Counter cache: when a membership row is
        // created, the community's subscribers_count
        // is incremented. Using the relation
        // `community()` instead of `$this->community`
        // so we don't trigger a SELECT before the
        // UPDATE -- the FK column is already on the
        // pivot row.
        static::created(function (self $member): void {
            $member->community()->increment('subscribers_count');
        });

        static::deleted(function (self $member): void {
            $member->community()->decrement('subscribers_count');
        });
    }

    /**
     * The community this membership belongs to.
     *
     * @return BelongsTo<Community, $this>
     */
    public function community(): BelongsTo
    {
        return $this->belongsTo(Community::class);
    }

    /**
     * The user this membership belongs to.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
