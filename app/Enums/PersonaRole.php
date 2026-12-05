<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * The role a USER holds inside a PERSONA's management team.
 *
 * A persona is a public musical identity; the people who manage it
 * are user accounts. Ownership and management are NOT the same
 * thing: a person can manage a persona without owning it, and the
 * owner can transfer the persona to somebody else while staying on
 * as a manager.
 *
 * The `value` of every case is what the `persona_members.role`
 * column stores.
 */
enum PersonaRole: string
{
    /** Full control, including transferring ownership and deleting the persona. */
    case Owner = 'owner';

    /** Everything except ownership. */
    case Admin = 'admin';

    /** Upload, edit and manage content. */
    case Editor = 'editor';

    /** Upload and manage their own contributions. */
    case Contributor = 'contributor';

    /** Read-only access to the analytics. */
    case Analyst = 'analyst';

    /** Manage comments and community. */
    case Moderator = 'moderator';

    /**
     * Display label for the role.
     */
    public function label(): string
    {
        return match ($this) {
            self::Owner => 'Owner',
            self::Admin => 'Admin',
            self::Editor => 'Editor',
            self::Contributor => 'Contributor',
            self::Analyst => 'Analyst',
            self::Moderator => 'Moderator',
        };
    }

    /**
     * One-line description of what the role may do.
     */
    public function description(): string
    {
        return match ($this) {
            self::Owner => 'Full control, transfer ownership, delete the persona.',
            self::Admin => 'Manage everything except ownership.',
            self::Editor => 'Upload, edit and manage content.',
            self::Contributor => 'Upload and manage their own contributions.',
            self::Analyst => 'View analytics.',
            self::Moderator => 'Manage comments and community.',
        };
    }

    /**
     * The roles an invitation may carry. Analysts and moderators
     * are invited through the same flow; owners are never
     * invited -- ownership is TRANSFERRED, never granted.
     *
     * @return list<self>
     */
    public static function invitable(): array
    {
        return [self::Admin, self::Editor, self::Contributor, self::Analyst, self::Moderator];
    }

    /**
     * Whether the role may edit the persona's public profile
     * (name, slug, bio, avatar, banner, social links).
     */
    public function canManageProfile(): bool
    {
        return in_array($this, [self::Owner, self::Admin, self::Editor], true);
    }

    /**
     * Whether the role may publish and edit the persona's content
     * (tracks, playlists, albums, articles, events).
     */
    public function canManageContent(): bool
    {
        return in_array($this, [self::Owner, self::Admin, self::Editor, self::Contributor], true);
    }

    /**
     * Whether the role may edit content published by OTHER members
     * (a contributor only manages their own contributions).
     */
    public function canManageOthersContent(): bool
    {
        return in_array($this, [self::Owner, self::Admin, self::Editor], true);
    }

    /**
     * Whether the role may manage the management team (invite,
     * change roles, remove members).
     */
    public function canManageTeam(): bool
    {
        return in_array($this, [self::Owner, self::Admin], true);
    }

    /**
     * Whether the role may transfer the ownership of the persona.
     */
    public function canTransferOwnership(): bool
    {
        return $this === self::Owner;
    }

    /**
     * Whether the role may delete the persona.
     */
    public function canDelete(): bool
    {
        return $this === self::Owner;
    }

    /**
     * Whether the role may read the persona's analytics.
     */
    public function canViewAnalytics(): bool
    {
        return in_array($this, [self::Owner, self::Admin, self::Analyst], true);
    }

    /**
     * Whether the role may moderate the persona's comments and
     * community interactions.
     */
    public function canModerate(): bool
    {
        return in_array($this, [self::Owner, self::Admin, self::Moderator], true);
    }
}
