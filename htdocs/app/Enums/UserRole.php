<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * The application-wide roles.
 *
 * A role is a bundle of permissions (see `UserPermission`). The
 * `value` of every case is the NAME of the row in the `roles`
 * table -- the seeder creates one row per case, so the two never
 * drift apart.
 *
 * The hierarchy is:
 *
 *   super_admin  (4)  -- everything, including role management
 *   admin        (3)  -- user management, moderation
 *   artist       (2)  -- a member recognised as a creator
 *   listener     (1)  -- the default role of every account
 *
 * `super_admin` IMPLIES `admin`, which implies `artist`, which
 * implies `listener` -- see `implies()`. The implication is used
 * by the role management UI (the admin panel hides the checkboxes
 * a role already covers) and by `isAtLeast()`.
 *
 * The roles are STORED in the database (Laratrust), not on the
 * user row: a user may hold several of them at once. This enum is
 * the typed view of that data -- the rest of the codebase never
 * hard-codes a role name as a string.
 */
enum UserRole: string
{
    /** Root role. Can do everything, including editing the roles. */
    case SuperAdmin = 'super_admin';

    /** Staff role. Manages users and content. */
    case Admin = 'admin';

    /** A member recognised as a creator (gets the artist badge). */
    case Artist = 'artist';

    /** The default role of every registered account. */
    case Listener = 'listener';

    /**
     * Display label for the role.
     */
    public function label(): string
    {
        return match ($this) {
            self::SuperAdmin => 'Super Admin',
            self::Admin => 'Admin',
            self::Artist => 'Artist',
            self::Listener => 'Listener',
        };
    }

    /**
     * Hierarchy level. Higher = more privileged.
     */
    public function level(): int
    {
        return match ($this) {
            self::SuperAdmin => 4,
            self::Admin => 3,
            self::Artist => 2,
            self::Listener => 1,
        };
    }

    /**
     * The permissions this role grants.
     *
     * @return array<int, UserPermission>
     */
    public function permissions(): array
    {
        return match ($this) {
            self::SuperAdmin => UserPermission::cases(),
            self::Admin => [
                UserPermission::ViewAdmin,
                UserPermission::ManageUsers,
                UserPermission::DisableUsers,
                UserPermission::AssignRoles,
                UserPermission::ModerateContent,
                UserPermission::PromoteTracks,
                UserPermission::ManagePersonas,
                UserPermission::ReuploadTracks,
                UserPermission::ReviewResearch,
            ],
            // The artist role is the one that runs public
            // identities, so it may create personas and edit them.
            self::Artist => [
                UserPermission::ManagePersonas,
                UserPermission::ReuploadTracks,
            ],
            self::Listener => [],
        };
    }

    /**
     * Whether this role grants the given permission.
     */
    public function hasPermission(UserPermission $permission): bool
    {
        return in_array($permission, $this->permissions(), true);
    }

    /**
     * The roles this one stands in for. A `super_admin` is also an
     * `admin`, an `artist` and a `listener`.
     *
     * @return array<int, self>
     */
    public function implies(): array
    {
        return match ($this) {
            self::SuperAdmin => [self::Admin, self::Artist, self::Listener],
            self::Admin => [self::Artist, self::Listener],
            self::Artist => [self::Listener],
            self::Listener => [],
        };
    }

    /**
     * Whether this role covers the given one (i.e. it is the same
     * role or a more privileged one).
     */
    public function covers(self $role): bool
    {
        return $this === $role || in_array($role, $this->implies(), true);
    }

    /**
     * Whether this role is at least as privileged as another.
     */
    public function isAtLeast(self $role): bool
    {
        return $this->level() >= $role->level();
    }

    /**
     * Whether the role may reach the admin panel.
     */
    public function canAccessAdmin(): bool
    {
        return $this->hasPermission(UserPermission::ViewAdmin);
    }

    /**
     * The roles an administrator may hand out.
     *
     * `super_admin` is EXCLUDED on purpose: promoting somebody to
     * super admin is a deliberate, super-admin-only act (the admin
     * panel refuses to assign it), so a compromised admin account
     * cannot escalate itself.
     *
     * @return array<int, array{value: string, label: string}>
     */
    public static function assignable(): array
    {
        return collect(self::cases())
            ->reject(fn (self $role): bool => $role === self::SuperAdmin)
            ->map(fn (self $role): array => ['value' => $role->value, 'label' => $role->label()])
            ->values()
            ->all();
    }
}
