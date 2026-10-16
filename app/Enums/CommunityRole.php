<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * The role a user holds inside a community.
 *
 * Mirrors the TeamRole pattern: each role has a `level()` for
 * hierarchy comparisons, a `permissions()` list, and an
 * `isAtLeast()` helper for the common "is this user at least a
 * moderator?" check.
 *
 * Unlike TeamRole, the `Member` and `Contributor` cases here do
 * not represent a row in `community_members` -- they are
 * implicit. A user is a `Member` while they have a row in
 * `community_members` (regardless of the role column), and a
 * `Contributor` is a non-member who has been granted the
 * `Post` permission (used for AMAs, mod invitations, etc.).
 *
 * The role column on `community_members` therefore only stores
 * `Owner`, `Admin`, or `Moderator` for actual members; a plain
 * subscriber is stored as a row with role = `Member` (the enum
 * default).
 */
enum CommunityRole: string
{
    case Owner = 'owner';
    case Admin = 'admin';
    case Moderator = 'moderator';
    case Contributor = 'contributor';
    case Member = 'member';

    /**
     * Display label for the role.
     */
    public function label(): string
    {
        return match ($this) {
            self::Owner => 'Owner',
            self::Admin => 'Admin',
            self::Moderator => 'Moderator',
            self::Contributor => 'Contributor',
            self::Member => 'Member',
        };
    }

    /**
     * Hierarchy level. Higher = more privileged.
     */
    public function level(): int
    {
        return match ($this) {
            self::Owner => 5,
            self::Admin => 4,
            self::Moderator => 3,
            self::Contributor => 2,
            self::Member => 1,
        };
    }

    /**
     * Permissions granted to this role.
     *
     * @return array<CommunityPermission>
     */
    public function permissions(): array
    {
        return match ($this) {
            self::Owner => CommunityPermission::cases(),
            self::Admin => [
                CommunityPermission::UpdateCommunity,
                CommunityPermission::ManageMods,
                CommunityPermission::ManageBans,
                CommunityPermission::ManagePosts,
                CommunityPermission::PinPost,
                CommunityPermission::LockComments,
                CommunityPermission::BanUsers,
                CommunityPermission::RemoveContent,
                CommunityPermission::ViewModLog,
                CommunityPermission::Post,
            ],
            self::Moderator => [
                CommunityPermission::PinPost,
                CommunityPermission::LockComments,
                CommunityPermission::BanUsers,
                CommunityPermission::RemoveContent,
                CommunityPermission::ViewModLog,
                CommunityPermission::Post,
            ],
            self::Contributor => [
                CommunityPermission::Post,
            ],
            self::Member => [
                CommunityPermission::Post,
            ],
        };
    }

    /**
     * Whether this role grants the given permission.
     */
    public function hasPermission(CommunityPermission $permission): bool
    {
        return in_array($permission, $this->permissions(), true);
    }

    /**
     * Whether this role is at least as privileged as another.
     */
    public function isAtLeast(CommunityRole $role): bool
    {
        return $this->level() >= $role->level();
    }

    /**
     * Roles that can be assigned to a community member by an
     * Owner. Used by the mod-management UI to populate the
     * role picker. Owner is excluded -- only the original
     * creator is the Owner, and that role is not transferable
     * in the MVP.
     *
     * @return array<int, array{value: string, label: string}>
     */
    public static function assignable(): array
    {
        return collect(self::cases())
            ->filter(fn (self $role) => $role === self::Admin || $role === self::Moderator)
            ->map(fn (self $role) => ['value' => $role->value, 'label' => $role->label()])
            ->values()
            ->all();
    }
}
