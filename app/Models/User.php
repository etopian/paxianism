<?php

namespace App\Models;

use App\Concerns\HasTeams;
use App\Enums\UserPermission;
use App\Enums\UserRole;
use Cmgmyr\Messenger\Traits\Messagable;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laratrust\Contracts\LaratrustUser;
use Laratrust\Traits\HasRolesAndPermissions;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;

/**
 * @property int $id
 * @property string $name
 * @property string $username
 * @property string|null $bio
 * @property string|null $avatar_path
 * @property int $tracks_count
 * @property int $followers_count
 * @property int $following_count
 * @property string $email
 * @property Carbon|null $email_verified_at
 * @property Carbon|null $disabled_at
 * @property int|null $storage_limit_seconds
 * @property string $password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property int|null $current_team_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Team|null $currentTeam
 * @property-read Collection<int, Team> $ownedTeams
 * @property-read Collection<int, Membership> $teamMemberships
 * @property-read Collection<int, Team> $teams
 * @property-read Collection<int, Track> $tracks
 * @property-read Collection<int, Track> $likes
 * @property-read Collection<int, Comment> $comments
 * @property-read Collection<int, Playlist> $playlists
 * @property-read Collection<int, Follow> $followers
 * @property-read Collection<int, Follow> $following
 * @property-read Collection<int, PlayQueueItem> $queueItems
 * @property-read Collection<int, Community> $ownedCommunities
 * @property-read Collection<int, CommunityMember> $communityMemberships
 * @property-read Collection<int, Community> $subscribedCommunities
 * @property-read Collection<int, CommunityPost> $communityPosts
 * @property-read Collection<int, CommunityComment> $communityComments
 * @property-read BelongsToMany<MessengerThread, $this> $threads
 * @property-read Collection<int, MessengerMessage> $messages
 * @property-read MorphToMany<Role, $this> $roles
 * @property-read MorphToMany<Permission, $this> $permissions
 */
#[Fillable(['name', 'username', 'bio', 'location', 'avatar_path', 'banner_path', 'email', 'password', 'current_team_id', 'storage_limit_seconds'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements LaratrustUser, MustVerifyEmail, PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRolesAndPermissions, HasTeams, Messagable, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    /**
     * Bootstrap the model.
     */
    protected static function boot(): void
    {
        parent::boot();

        static::creating(function (self $user): void {
            if (empty($user->username)) {
                $user->username = static::generateUniqueUsername($user->name);
            }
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
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
            'disabled_at' => 'datetime',
            'storage_limit_seconds' => 'integer',
        ];
    }

    /**
     * Get the user's initials
     */
    public function initials(): string
    {
        $initials = Str::initials($this->name, true);

        return Str::length($initials) > 1
            ? Str::substr($initials, 0, 1).Str::substr($initials, -1)
            : $initials;
    }

    /*
    |--------------------------------------------------------------------------
    | Account status
    |--------------------------------------------------------------------------
    |
    | An account can be SUSPENDED by an administrator. A suspended
    | account keeps all of its data (tracks, playlists, comments) but
    | can no longer sign in, and an open session is terminated on the
    | next request -- see `App\Http\Middleware\EnsureUserIsEnabled`.
    |
    */

    /**
     * Whether the account has been suspended by an administrator.
     */
    public function isDisabled(): bool
    {
        return $this->disabled_at !== null;
    }

    /**
     * Suspend the account. The account keeps its data but can no
     * longer sign in.
     */
    public function disable(): void
    {
        if ($this->isDisabled()) {
            return;
        }

        $this->forceFill(['disabled_at' => now()])->save();
    }

    /**
     * Lift the suspension and let the account sign in again.
     */
    public function enable(): void
    {
        if (! $this->isDisabled()) {
            return;
        }

        $this->forceFill(['disabled_at' => null])->save();
    }

    /*
    |--------------------------------------------------------------------------
    | Roles and permissions
    |--------------------------------------------------------------------------
    |
    | The roles live in the database (Laratrust) and are attached to
    | the user through the `role_user` pivot -- a user may hold
    | several of them at once. The helpers below are the typed
    | entry points; the raw `hasRole()` / `hasPermission()` calls of
    | the Laratrust trait are still available for the rest.
    |
    */

    /**
     * The names of the roles this user holds.
     *
     * @return array<int, string>
     */
    public function roleNames(): array
    {
        return $this->roles
            ->pluck('name')
            ->map(fn (mixed $name): string => (string) $name)
            ->values()
            ->all();
    }

    /**
     * Whether the user holds the given role.
     */
    public function hasUserRole(UserRole $role): bool
    {
        return $this->hasRole($role->value);
    }

    /**
     * Whether the user holds the given role, using the ALREADY LOADED
     * `roles` relation.
     *
     * Use it in a view that eager-loaded the relation -- it costs no
     * query, unlike `hasUserRole()` which goes through Laratrust's
     * own lookup.
     */
    public function holdsRole(UserRole $role): bool
    {
        return in_array($role->value, $this->roleNames(), true);
    }

    /**
     * Whether the user holds the given permission, either directly
     * or through one of their roles.
     */
    public function hasUserPermission(UserPermission $permission): bool
    {
        return $this->hasPermission($permission->value);
    }

    /**
     * Whether the user may open the admin panel.
     */
    public function canAccessAdmin(): bool
    {
        return $this->hasUserPermission(UserPermission::ViewAdmin);
    }

    /*
    |--------------------------------------------------------------------------
    | Impersonation
    |--------------------------------------------------------------------------
    |
    | The `lab404/laravel-impersonate` package drives the feature; these
    | two methods are the hooks it calls.
    |
    | ONLY a super admin may impersonate, and only while they are
    | NOT impersonating somebody themselves (otherwise an
    | impersonated account that holds the role could hop from
    | account to account).
    |
    */

    /**
     * Whether this account may impersonate somebody.
     *
     * Called by the package (and by the admin panel's view).
     */
    public function canImpersonate(): bool
    {
        if (is_impersonating()) {
            return false;
        }

        return $this->hasUserRole(UserRole::SuperAdmin);
    }

    /**
     * Whether the signed-in account is the IMPERSONATED one (the
     * package's hook).
     *
     * The session remembers the id of the account that started the
     * impersonation (`impersonated_by`); when it is there and it is
     * not this account's id, this account is the one being
     * impersonated.
     */
    public function isImpersonated(): bool
    {
        $impersonatorId = session(config('laravel-impersonate.session_key'));

        return $impersonatorId !== null && (int) $impersonatorId !== $this->id;
    }

    /**
     * Whether this account may be impersonated.
     *
     * A suspended account cannot be impersonated: the
     * `EnsureUserIsEnabled` middleware terminates the session of a
     * disabled account on the next request, so the impersonation
     * would break the moment it starts.
     */
    public function canBeImpersonated(): bool
    {
        return ! $this->isDisabled();
    }

    /**
     * Whether the user is a member of the staff (admin or super admin).
     */
    public function isStaff(): bool
    {
        return $this->hasUserRole(UserRole::Admin) || $this->hasUserRole(UserRole::SuperAdmin);
    }

    /**
     * Cache-busting version for the avatar image, suitable for
     * passing as the second argument to `StorageUrl::public()`.
     *
     * The avatar is always stored at the SAME deterministic
     * path (`avatars/{id}.{ext}`) so a fresh upload overwrites
     * the previous file in place. The browser then happily
     * serves the old version from its HTTP cache because the
     * URL is identical. Bumping the query string on every
     * upload forces a refetch.
     *
     * We use the file's last-modified timestamp when available
     * (most accurate -- it changes even if the model wasn't
     * `updated()` for any other reason), and fall back to the
     * model's `updated_at` if the file is missing (e.g. between
     * the moment the user picks a new file and the moment the
     * image processor writes it to disk).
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
     * `avatarVersion()` -- file's last-modified time, falling
     * back to `updated_at`. See that method for the full
     * rationale.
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

    /**
     * Get the tracks owned by this user.
     *
     * @return HasMany<Track, $this>
     */
    public function tracks(): HasMany
    {
        return $this->hasMany(Track::class);
    }

    /**
     * Get the articles authored by this user.
     *
     * @return HasMany<Article, $this>
     */
    public function articles(): HasMany
    {
        return $this->hasMany(Article::class);
    }

    /**
     * Get the article reposts made by this user
     * (i.e. articles this user has reposted to
     * their own articles tab).
     *
     * @return HasMany<ArticleRepost, $this>
     */
    public function articleReposts(): HasMany
    {
        return $this->hasMany(ArticleRepost::class);
    }

    /**
     * Get the tracks this user has liked.
     *
     * @return BelongsToMany<Track, $this>
     */
    public function likes(): BelongsToMany
    {
        return $this->belongsToMany(Track::class, 'likes')
            ->withTimestamps();
    }

    /**
     * Get the comments this user has posted.
     *
     * @return HasMany<Comment, $this>
     */
    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class);
    }

    /**
     * Get the playlists owned by this user.
     *
     * @return HasMany<Playlist, $this>
     */
    public function playlists(): HasMany
    {
        return $this->hasMany(Playlist::class);
    }

    /**
     * Get the events announced by this user.
     *
     * @return HasMany<Event, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(Event::class);
    }

    /**
     * Get the follow rows where this user is the followed user.
     *
     * @return HasMany<Follow, $this>
     */
    public function followerRows(): HasMany
    {
        return $this->hasMany(Follow::class, 'followed_id');
    }

    /**
     * Get the follow rows where this user is the follower.
     *
     * @return HasMany<Follow, $this>
     */
    public function followingRows(): HasMany
    {
        return $this->hasMany(Follow::class, 'follower_id');
    }

    /**
     * Get the users following this user.
     *
     * @return BelongsToMany<User, $this>
     */
    public function followers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'follows', 'followed_id', 'follower_id')
            ->withTimestamps();
    }

    /**
     * Get the users this user is following.
     *
     * @return BelongsToMany<User, $this>
     */
    public function following(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'follows', 'follower_id', 'followed_id')
            ->withTimestamps();
    }

    /**
     * Get the reposts this user has made.
     *
     * @return HasMany<Repost, $this>
     */
    public function reposts(): HasMany
    {
        return $this->hasMany(Repost::class);
    }

    /**
     * Get the items in this user's "now playing" queue,
     * ordered by position. Backs the persistent global player.
     *
     * @return HasMany<PlayQueueItem, $this>
     */
    public function queueItems(): HasMany
    {
        return $this->hasMany(PlayQueueItem::class)->orderBy('position');
    }

    /**
     * Communities this user owns (i.e. they were
     * the creator). Source of truth is the
     * `communities.owner_id` column.
     *
     * @return HasMany<Community, $this>
     */
    public function ownedCommunities(): HasMany
    {
        return $this->hasMany(Community::class, 'owner_id');
    }

    /**
     * The pivot rows for this user's community
     * memberships. Each row carries a `role`
     * column (Owner / Admin / Moderator /
     * Member). Used to look up the user's
     * role in a specific community without a
     * join.
     *
     * @return HasMany<CommunityMember, $this>
     */
    public function communityMemberships(): HasMany
    {
        return $this->hasMany(CommunityMember::class);
    }

    /**
     * The communities this user is subscribed to
     * (the user-side of the community_members
     * pivot). Eager-loads the `role` column so
     * mod-side UI can show the user's role
     * without a second query.
     *
     * @return BelongsToMany<Community, $this>
     */
    public function subscribedCommunities(): BelongsToMany
    {
        return $this->belongsToMany(Community::class, 'community_members', 'user_id', 'community_id')
            ->withPivot(['role', 'joined_at']);
    }

    /**
     * Posts this user has authored inside any
     * community. Used by the user's profile page
     * ("posts" tab) and by the discover page to
     * surface prolific posters.
     *
     * @return HasMany<CommunityPost, $this>
     */
    public function communityPosts(): HasMany
    {
        return $this->hasMany(CommunityPost::class);
    }

    /**
     * Comments this user has posted inside any
     * community.
     *
     * @return HasMany<CommunityComment, $this>
     */
    public function communityComments(): HasMany
    {
        return $this->hasMany(CommunityComment::class);
    }

    /**
     * Generate a unique username from the user's name.
     *
     * Mirrors the slug uniqueness pattern used by `Team` / `Track`, but the
     * column is `username` not `slug`. Falls back to "user" when the slug
     * is empty (e.g., the name is entirely non-ASCII).
     */
    protected static function generateUniqueUsername(string $name, ?int $excludeId = null): string
    {
        $defaultSlug = Str::slug($name);
        $defaultSlug = $defaultSlug !== '' ? $defaultSlug : 'user';

        $query = static::query()
            ->where(function ($query) use ($defaultSlug): void {
                $query->where('username', $defaultSlug)
                    ->orWhere('username', 'like', $defaultSlug.'-%');
            });

        if ($excludeId) {
            $query->where('id', '!=', $excludeId);
        }

        $existing = $query->pluck('username');

        $maxSuffix = $existing
            ->map(function (string $username) use ($defaultSlug): ?int {
                if ($username === $defaultSlug) {
                    return 0;
                } elseif (preg_match('/^'.preg_quote($defaultSlug, '/').'-(\d+)$/', $username, $matches)) {
                    return (int) $matches[1];
                }

                return null;
            })
            ->filter(fn (?int $suffix): bool => $suffix !== null)
            ->max() ?? 0;

        return $existing->isEmpty()
            ? $defaultSlug
            : $defaultSlug.'-'.($maxSuffix + 1);
    }
}
