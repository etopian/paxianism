<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\CommunityBanFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A ban of a user from a community. One row per
 * (community, user) per ban event -- a user can
 * be banned, unbanned, and banned again, with
 * each ban creating a new row. The "current ban"
 * is the most recent non-expired row for the
 * (community, user) pair; older expired rows
 * remain in the table for the audit log.
 *
 * `expires_at` is nullable: a NULL expiry means a
 * permanent ban. A non-NULL expiry is a temporary
 * ban that auto-expires -- the
 * `Community::userIsBanned()` helper treats an
 * expired row as "not banned".
 *
 * `reason` is optional free text the mod enters
 * when banning. The same text is also written to
 * the corresponding `community_mod_log` row, so
 * the ban is auditable in two places.
 *
 * @property int $id
 * @property int $community_id
 * @property int $user_id
 * @property int $banned_by
 * @property string|null $reason
 * @property Carbon|null $expires_at
 * @property Carbon $created_at
 * @property-read Community $community
 * @property-read User $user
 * @property-read User $banner
 */
#[Fillable([
    'community_id',
    'user_id',
    'banned_by',
    'reason',
    'expires_at',
    'created_at',
])]
class CommunityBan extends Model
{
    /** @use HasFactory<CommunityBanFactory> */
    use HasFactory;

    /**
     * `community_bans` has no `updated_at` column --
     * a ban is either present or absent. The
     * `created_at` is the only timestamp.
     */
    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    /**
     * The community the ban applies to.
     *
     * @return BelongsTo<Community, $this>
     */
    public function community(): BelongsTo
    {
        return $this->belongsTo(Community::class);
    }

    /**
     * The user that was banned.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The mod that issued the ban.
     *
     * @return BelongsTo<User, $this>
     */
    public function banner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'banned_by');
    }

    /**
     * Whether this ban has expired (i.e. the
     * expires_at is in the past). A null
     * expires_at is permanent and never expires.
     */
    public function isExpired(): bool
    {
        return $this->expires_at !== null
            && $this->expires_at->isPast();
    }
}
