<?php

namespace App\Models;

use App\Concerns\HasTeams;
use App\Enums\PersonaRole;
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
 * @property string $email
 * @property Carbon|null $email_verified_at
 * @property Carbon|null $terms_accepted_at
 * @property Carbon|null $disabled_at
 * @property int|null $storage_limit_seconds
 * @property string $password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property int|null $current_team_id
 * @property int|null $default_persona_id
 * @property int|null $personas_limit
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Team|null $currentTeam
 * @property-read Collection<int, Team> $ownedTeams
 * @property-read Collection<int, Membership> $teamMemberships
 * @property-read Collection<int, Team> $teams
 * @property-read Collection<int, Persona> $personas
 * @property-read Collection<int, PersonaMember> $personaMemberships
 * @property-read Collection<int, PlayQueueItem> $queueItems
 * @property-read Collection<int, Community> $ownedCommunities
 * @property-read Collection<int, CommunityMember> $communityMemberships
 * @property-read Collection<int, Community> $subscribedCommunities
 * @property-read BelongsToMany<MessengerThread, $this> $threads
 * @property-read Collection<int, MessengerMessage> $messages
 * @property-read MorphToMany<Role, $this> $roles
 * @property-read MorphToMany<Permission, $this> $permissions
 */
#[Fillable(['name', 'username', 'email', 'password', 'current_team_id', 'default_persona_id', 'storage_limit_seconds', 'personas_limit', 'terms_accepted_at'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements LaratrustUser, MustVerifyEmail, PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRolesAndPermissions, HasTeams, Messagable, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    /**
     * The session key holding the id of the persona the account is
     * currently acting as.
     */
    public const ACTIVE_PERSONA_SESSION_KEY = 'active_persona_id';

    /**
     * Memoised active persona (one lookup per request).
     */
    private ?Persona $activePersonaCache = null;

    /**
     * Whether `activePersonaCache` has been resolved.
     */
    private bool $activePersonaResolved = false;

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

        static::saving(function (self $user): void {
            // The display name never carries surrounding whitespace:
            // it is shown in the header, on the profile and in the
            // page titles (a trailing space is invisible in a form
            // but visible in a title).
            $user->name = trim($user->name);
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
            'terms_accepted_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
            'disabled_at' => 'datetime',
            'storage_limit_seconds' => 'integer',
            'personas_limit' => 'integer',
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

    /*
    |--------------------------------------------------------------------------
    | Personas
    |--------------------------------------------------------------------------
    |
    | A USER is the account that logs in. A PERSONA is the public
    | musical identity that publishes music and is followed by other
    | personas -- a solo artist, a band, a producer, a label.
    |
    | Everything the public sees belongs to a persona; the account
    | behind it is deliberately invisible. An account manages one or
    | more personas through `persona_members`, and it ACTS as one of
    | them at a time (the ACTIVE persona): likes, reposts, comments,
    | uploads, playlists, articles and events all go into it.
    |
    */

    /**
     * The personas this account may manage.
     *
     * @return BelongsToMany<Persona, $this, PersonaMember, 'pivot'>
     */
    public function personas(): BelongsToMany
    {
        return $this->belongsToMany(Persona::class, 'persona_members')
            ->using(PersonaMember::class)
            ->withPivot(['role', 'status', 'joined_at'])
            ->withTimestamps();
    }

    /**
     * The membership rows (one per persona this account manages).
     *
     * @return HasMany<PersonaMember, $this>
     */
    public function personaMemberships(): HasMany
    {
        return $this->hasMany(PersonaMember::class);
    }

    /**
     * How many personas the account may own.
     *
     * 0 means UNLIMITED (the same convention as the audio storage
     * limit: an administrator who types 0 means "no limit"). A NULL
     * column (Eloquent does NOT read the column default back after
     * an INSERT) falls back to the default allowance.
     */
    public function personaLimit(): int
    {
        return (int) ($this->personas_limit ?? self::DEFAULT_PERSONAS_LIMIT);
    }

    /**
     * How many personas the account OWNS (the ones it created and
     * still owns -- a persona whose ownership was transferred away
     * no longer counts against it).
     */
    public function ownedPersonasCount(): int
    {
        return $this->personaMemberships()
            ->where('role', PersonaRole::Owner->value)
            ->where('status', PersonaMember::STATUS_ACTIVE)
            ->count();
    }

    /**
     * How many personas the account may still create.
     *
     * PHP_INT_MAX when the account has no limit.
     */
    public function personasRemaining(): int
    {
        $limit = $this->personaLimit();

        if ($limit <= 0) {
            return PHP_INT_MAX;
        }

        return max(0, $limit - $this->ownedPersonasCount());
    }

    /**
     * Whether the account may create another persona right now.
     */
    public function canCreatePersona(): bool
    {
        return $this->personasRemaining() > 0;
    }

    /**
     * The persona the account acts as when nothing else is active --
     * the one created at registration.
     */
    public function defaultPersona(): ?Persona
    {
        if ($this->default_persona_id !== null) {
            $persona = $this->personas()
                ->where('personas.id', $this->default_persona_id)
                ->first();

            if ($persona !== null) {
                return $persona;
            }
        }

        return $this->personas()->orderBy('persona_members.id')->first();
    }

    /**
     * How many personas an account may own when the column says
     * nothing.
     */
    public const DEFAULT_PERSONAS_LIMIT = 5;

    /**
     * The persona the account is currently acting as.
     *
     * The choice lives in the session, so it follows the browser
     * across navigations but not across devices. The id is only a
     * HINT: it is validated against the account's memberships on
     * every request, so a stale id (a persona the account no longer
     * manages, or another account's persona after an impersonation
     * switch) falls back to the default persona.
     */
    public function activePersona(): ?Persona
    {
        if ($this->activePersonaResolved) {
            return $this->activePersonaCache;
        }

        $this->activePersonaResolved = true;

        $id = session(self::ACTIVE_PERSONA_SESSION_KEY);

        if ($id !== null) {
            $persona = $this->personas()->where('personas.id', (int) $id)->first();

            if ($persona !== null) {
                $this->activePersonaCache = $persona;

                return $persona;
            }
        }

        $this->activePersonaCache = $this->defaultPersona();

        return $this->activePersonaCache;
    }

    /**
     * Start acting as the given persona.
     *
     * @throws \RuntimeException when the account does not manage it.
     */
    public function setActivePersona(Persona $persona): void
    {
        if (! $this->personas()->where('personas.id', $persona->id)->exists()) {
            throw new \RuntimeException('You do not manage this persona.');
        }

        session()->put(self::ACTIVE_PERSONA_SESSION_KEY, $persona->id);

        $this->activePersonaCache = $persona;
        $this->activePersonaResolved = true;
    }

    /**
     * Go back to the default persona.
     */
    public function clearActivePersona(): void
    {
        session()->forget(self::ACTIVE_PERSONA_SESSION_KEY);

        $this->activePersonaResolved = false;
        $this->activePersonaCache = null;
    }

    /**
     * Whether the account may manage the given persona at all.
     */
    public function managesPersona(Persona $persona): bool
    {
        return $persona->isManagedBy($this);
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
