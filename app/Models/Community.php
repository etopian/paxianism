<?php

declare(strict_types=1);

namespace App\Models;

use App\Concerns\GeneratesUniqueCommunitySlugs;
use App\Enums\CommunityPermission;
use App\Enums\CommunityPostKind;
use App\Enums\CommunityRole;
use Database\Factories\CommunityFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * A community is a Reddit-style container for posts,
 * comments, and votes. It is a public-first feature
 * (the MVP treats every community as public; the
 * `is_private` column is reserved for a future
 * feature) and lives at `/c/{slug}` to keep the URL
 * space separate from the existing
 * `/p/{persona:slug}` (persona-scoped) and
 * `/{current_team}/...` (team-scoped) routes.
 *
 * The `settings` JSON column holds the per-community
 * feature toggles (allow_text_posts, allow_image_posts,
 * allow_link_posts, allow_voting, allow_comments,
 * allow_post_flair, comment_max_depth,
 * min_account_age_days). The JSON is denormalised
 * into typed accessors -- `$community->allowTextPosts()`,
 * `$community->commentMaxDepth()` -- so views and
 * Livewire components never have to remember the
 * array key names. The defaults are seeded by
 * `defaultSettings()` at community creation; the
 * owner (and admins) can edit them from the
 * community settings page.
 *
 * `subscribers_count` is a counter cache maintained
 * in the CommunityMember boot hooks (`created` /
 * `deleted` events). The sidebar can render the
 * subscriber count without a COUNT(*) query.
 *
 * The community uses its `slug` as the route key
 * (overriding `getRouteKeyName()`). Communities do
 * NOT use soft deletes: the file-loss audit pattern
 * (see `App\Livewire\Communities\Actions\
 * DeleteCommunity`) does an explicit hard delete
 * with a confirmation step. The cascade FKs on
 * `community_members`, `community_posts`, etc.
 * clean up the rest.
 *
 * @property int $id
 * @property string $slug
 * @property string $name
 * @property string|null $description
 * @property int $owner_id
 * @property bool $is_private
 * @property array<string, mixed> $settings
 * @property int $subscribers_count
 * @property string|null $avatar_path
 * @property string|null $banner_path
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User $owner
 * @property-read Collection<int, CommunityMember> $memberships
 * @property-read Collection<int, User> $subscribers
 * @property-read Collection<int, CommunityPost> $posts
 * @property-read Collection<int, CommunityBan> $bans
 * @property-read Collection<int, CommunityModLog> $modLogEntries
 */
#[Fillable([
    'slug',
    'name',
    'description',
    'owner_id',
    'is_private',
    'settings',
    'subscribers_count',
    'avatar_path',
    'banner_path',
])]
class Community extends Model
{
    /** @use HasFactory<CommunityFactory> */
    use GeneratesUniqueCommunitySlugs, HasFactory;

    /**
     * Default values for the `settings` JSON column.
     * New communities seed their `settings` from
     * this array. Existing communities that have
     * already been created are not affected --
     * adding a new key here does NOT backfill old
     * rows; the model code uses
     * `array_merge(defaultSettings(), $stored)` so
     * the defaults fill in any missing keys on
     * read.
     *
     * @return array<string, bool|int>
     */
    public static function defaultSettings(): array
    {
        return [
            'allow_text_posts' => true,
            'allow_image_posts' => true,
            'allow_link_posts' => true,
            'allow_voting' => true,
            'allow_comments' => true,
            'allow_post_flair' => true,
            'require_post_flair' => false,
            'comment_max_depth' => 5,
            'min_account_age_days' => 0,
        ];
    }

    /**
     * Bootstrap the model and its traits.
     */
    protected static function boot(): void
    {
        parent::boot();

        static::creating(function (self $community): void {
            if (empty($community->slug)) {
                $community->slug = static::generateUniqueCommunitySlug($community->name);
            }
            // Seed the settings JSON from defaults if the
            // caller didn't pass a complete array. The
            // merge means a partial settings array is
            // backfilled with the defaults.
            $community->settings = array_merge(
                static::defaultSettings(),
                $community->settings ?? [],
            );
        });
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_private' => 'boolean',
            'settings' => 'array',
            'subscribers_count' => 'integer',
        ];
    }

    /**
     * Use the slug as the route key. Matches the
     * `/c/{community:slug}` URL convention.
     */
    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    // ----- Relations -----------------------------------------------------

    /**
     * The user that created (and owns) the community.
     *
     * @return BelongsTo<User, $this>
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /**
     * The membership rows for this community. One row
     * per (community, user) with a `role` column --
     * mods/admins/owners are stored here, regular
     * subscribers are stored as `role = 'member'`.
     *
     * @return HasMany<CommunityMember, $this>
     */
    public function memberships(): HasMany
    {
        return $this->hasMany(CommunityMember::class);
    }

    /**
     * The user-side of the membership relation. Used
     * for "is this user subscribed to this community?"
     * lookups, and to eager-load the subscriber list
     * on the community sidebar.
     *
     * @return BelongsToMany<User, $this, CommunityMember, 'pivot'>
     */
    public function subscribers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'community_members', 'community_id', 'user_id')
            ->using(CommunityMember::class)
            ->withPivot(['role', 'joined_at']);
    }

    /**
     * All posts in this community, ordered by
     * `is_pinned DESC, created_at DESC` by default.
     * The feed page applies its own sort (hot / new
     * / top / controversial) on top of this.
     *
     * @return HasMany<CommunityPost, $this>
     */
    public function posts(): HasMany
    {
        return $this->hasMany(CommunityPost::class);
    }

    /**
     * All active (non-expired) bans on this community.
     * Expired bans remain in the table for the audit
     * log, but `isPermanentlyBanned()` and friends
     * treat them as "not banned".
     *
     * @return HasMany<CommunityBan, $this>
     */
    public function bans(): HasMany
    {
        return $this->hasMany(CommunityBan::class);
    }

    /**
     * The mod log entries for this community, in
     * reverse-chronological order. The mod-log page
     * uses `latest('created_at')->limit(100)` on top
     * of this relation.
     *
     * @return HasMany<CommunityModLog, $this>
     */
    public function modLogEntries(): HasMany
    {
        return $this->hasMany(CommunityModLog::class);
    }

    // ----- Settings accessors --------------------------------------------

    /**
     * Merge the stored settings with the defaults so
     * missing keys get filled in. Used by every
     * typed accessor so the model is forward-
     * compatible: adding a new key to
     * `defaultSettings()` automatically gives it
     * a value on every existing community.
     *
     * @return array<string, bool|int>
     */
    public function mergedSettings(): array
    {
        return array_merge(
            static::defaultSettings(),
            $this->settings ?? [],
        );
    }

    public function allowTextPosts(): bool
    {
        return (bool) $this->mergedSettings()['allow_text_posts'];
    }

    public function allowImagePosts(): bool
    {
        return (bool) $this->mergedSettings()['allow_image_posts'];
    }

    public function allowLinkPosts(): bool
    {
        return (bool) $this->mergedSettings()['allow_link_posts'];
    }

    public function allowVoting(): bool
    {
        return (bool) $this->mergedSettings()['allow_voting'];
    }

    public function allowComments(): bool
    {
        return (bool) $this->mergedSettings()['allow_comments'];
    }

    public function allowPostFlair(): bool
    {
        return (bool) $this->mergedSettings()['allow_post_flair'];
    }

    public function requirePostFlair(): bool
    {
        return (bool) $this->mergedSettings()['require_post_flair'];
    }

    public function commentMaxDepth(): int
    {
        return (int) $this->mergedSettings()['comment_max_depth'];
    }

    public function minAccountAgeDays(): int
    {
        return (int) $this->mergedSettings()['min_account_age_days'];
    }

    /**
     * Whether a post of the given kind is allowed in
     * this community. Convenience over the
     * `allowXxxPosts()` methods that takes a
     * CommunityPostKind enum directly.
     */
    public function allowsPostKind(CommunityPostKind $kind): bool
    {
        return match ($kind) {
            CommunityPostKind::Text => $this->allowTextPosts(),
            CommunityPostKind::Image => $this->allowImagePosts(),
            CommunityPostKind::Link => $this->allowLinkPosts(),
        };
    }

    // ----- Role / permission helpers -------------------------------------

    /**
     * The role a given user holds in this community.
     * Returns `null` for non-subscribers and for
     * guests. The `Contributor` case is reserved for
     * a future "user can post without subscribing"
     * feature and is not currently set on any row.
     */
    public function userRole(?User $user): ?CommunityRole
    {
        if ($user === null) {
            return null;
        }

        $role = $this->memberships()
            ->where('user_id', $user->id)
            ->value('role');

        if ($role === null) {
            return null;
        }

        return CommunityRole::from($role);
    }

    /**
     * Whether the user is at least a moderator in
     * this community. Convenience over
     * `userRole($user)->isAtLeast(CommunityRole::Moderator)` --
     * the mod sidebar and mod-only routes use this.
     */
    public function userIsMod(?User $user): bool
    {
        $role = $this->userRole($user);

        return $role !== null && $role->isAtLeast(CommunityRole::Moderator);
    }

    /**
     * Whether the user is at least an admin in
     * this community. Used to gate the
     * manage-mods / manage-bans actions, which
     * are admin-only (mods cannot promote other
     * mods).
     */
    public function userIsAdmin(?User $user): bool
    {
        $role = $this->userRole($user);

        return $role !== null && $role->isAtLeast(CommunityRole::Admin);
    }

    /**
     * Whether the user is the owner of this
     * community. The owner is the row's
     * `owner_id` -- the Owner role on the
     * community_members row is set in sync
     * with this column, but the source of
     * truth is the column.
     */
    public function userIsOwner(?User $user): bool
    {
        return $user !== null && $this->owner_id === $user->id;
    }

    /**
     * Whether the user holds the given permission
     * in this community. Returns `false` for
     * guests and non-members (except for the
     * `Post` permission, which is granted to
     * non-members only via the Contributor
     * role -- a future feature). The Owner
     * role always returns `true`.
     */
    public function userCan(?User $user, CommunityPermission $permission): bool
    {
        $role = $this->userRole($user);

        if ($role === null) {
            return false;
        }

        return $role->hasPermission($permission);
    }

    /**
     * Whether the user is currently banned from
     * this community. Returns `false` for
     * expired bans (an expired ban row remains
     * in the table for the audit log but is
     * treated as "not banned").
     */
    public function userIsBanned(?User $user): bool
    {
        if ($user === null) {
            return false;
        }

        return $this->bans()
            ->where('user_id', $user->id)
            ->where(function (Builder $q): void {
                $q->whereNull('expires_at')
                    ->orWhere('expires_at', '>', now());
            })
            ->exists();
    }

    /**
     * Query scope: only communities the given user
     * is a member of. Used by the future
     * "your communities" feed (out of scope for
     * the MVP) and by the user's profile page
     * to list their communities.
     *
     * @param  Builder<self>  $query
     */
    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeForUser(Builder $query, User $user): Builder
    {
        return $query->whereHas('memberships', function (Builder $q) use ($user): void {
            /** @var Builder<CommunityMember> $q */
            $q->where('user_id', $user->id);
        });
    }

    /**
     * Query scope: only communities the given user
     * is at least a moderator of. Used by the
     * mod-tools nav (e.g. "communities you mod").
     *
     * @param  Builder<self>  $query
     */
    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeModeratedBy(Builder $query, User $user): Builder
    {
        return $query->whereHas('memberships', function (Builder $q) use ($user): void {
            /** @var Builder<CommunityMember> $q */
            $q->where('user_id', $user->id)
                ->whereIn('role', [
                    CommunityRole::Owner->value,
                    CommunityRole::Admin->value,
                    CommunityRole::Moderator->value,
                ]);
        });
    }

    // ----- Image versioning --------------------------------------------

    /**
     * Cache-busting version for the avatar image. Mirrors
     * the `User::avatarVersion()` pattern -- file's
     * last-modified time, falling back to `updated_at`.
     * The version is appended as a `?v=...` query string
     * by `StorageUrl::public(...)` so the browser
     * re-fetches the file after the user uploads a new
     * avatar (the deterministic path means the URL
     * never changes, but the file content does).
     */
    public function avatarVersion(): ?int
    {
        if (! $this->avatar_path) {
            return null;
        }

        $disk = Storage::disk('public');
        if ($disk->exists($this->avatar_path)) {
            $mtime = $disk->lastModified($this->avatar_path);
            if ($mtime) {
                return (int) $mtime;
            }
        }

        return $this->updated_at?->getTimestamp();
    }

    /**
     * Cache-busting version for the banner image. Mirrors
     * `User::bannerVersion()`. See that method for the
     * full rationale.
     */
    public function bannerVersion(): ?int
    {
        if (! $this->banner_path) {
            return null;
        }

        $disk = Storage::disk('public');
        if ($disk->exists($this->banner_path)) {
            $mtime = $disk->lastModified($this->banner_path);
            if ($mtime) {
                return (int) $mtime;
            }
        }

        return $this->updated_at?->getTimestamp();
    }
}
