<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * The application-wide permissions.
 *
 * A permission is a *capability* ("may disable an account"), not a
 * role ("is an administrator"). The roles live in `UserRole` and
 * bundle these permissions together; Laratrust stores both in the
 * database and links them with the `permission_role` pivot.
 *
 * The `value` of every case is the NAME of the row in the
 * `permissions` table -- the seeder creates one row per case, so
 * the two never drift apart.
 *
 * NOTE: `laratrust.permissions_as_gates` is deliberately OFF. With
 * it ON, Laratrust installs a `Gate::before` hook that returns
 * `true` for anybody holding the permission, which would silently
 * BYPASS the application's policies (e.g. `TrackPolicy::delete`).
 * The permissions are therefore checked explicitly with
 * `$user->hasPermission(...)`.
 */
enum UserPermission: string
{
    /** See the admin panel at all. */
    case ViewAdmin = 'view-admin';

    /** Edit another user's account details. */
    case ManageUsers = 'manage-users';

    /** Disable and re-enable user accounts. */
    case DisableUsers = 'disable-users';

    /** Grant and revoke roles. */
    case AssignRoles = 'assign-roles';

    /** Create roles and change which permissions they carry. */
    case ManageRoles = 'manage-roles';

    /** Remove or hide content that belongs to other people. */
    case ModerateContent = 'moderate-content';

    /** Promote a track to the front page of the logged-out site. */
    case PromoteTracks = 'promote-tracks';

    /**
     * Create personas and edit the ones the account manages.
     *
     * A persona is a public musical identity. Only an account that
     * holds this permission may run more than the one default
     * persona every registration creates -- an account without it
     * keeps the personas it has (they may be older than the
     * permission) but cannot create new ones or edit them.
     */
    case ManagePersonas = 'manage-personas';

    /**
     * Upload a new audio file for a track you own.
     *
     * This is what lets an artist fix a recording that did not
     * make it to the server (the track row exists, the audio file
     * does not) without deleting the track and starting over.
     */
    case ReuploadTracks = 'reupload-tracks';

    /**
     * Act as an editor of the research journal.
     *
     * The editors read every manuscript, decide on it (accept,
     * request revisions, reject) and publish it. A custom role
     * may hold it -- a journal that is run by one person needs
     * exactly one editor, and a big one needs a board.
     */
    case ReviewResearch = 'review-research';

    /**
     * Display label for the permission.
     */
    public function label(): string
    {
        return match ($this) {
            self::ViewAdmin => 'View admin panel',
            self::ManageUsers => 'Manage users',
            self::DisableUsers => 'Disable users',
            self::AssignRoles => 'Assign roles',
            self::ManageRoles => 'Manage roles',
            self::ModerateContent => 'Moderate content',
            self::PromoteTracks => 'Promote tracks',
            self::ManagePersonas => 'Create and manage personas',
            self::ReuploadTracks => 'Re-upload tracks',
            self::ReviewResearch => 'Act as an editor of the research journal',
        };
    }

    /**
     * What the permission lets the holder do. Shown in the admin
     * panel next to the checkbox.
     */
    public function description(): string
    {
        return match ($this) {
            self::ViewAdmin => 'Open the admin panel and read the statistics.',
            self::ManageUsers => "Edit another user's name, username and email.",
            self::DisableUsers => 'Suspend an account so it can no longer sign in, and restore it.',
            self::AssignRoles => 'Give and take away roles (artist, listener, admin, super admin).',
            self::ManageRoles => 'Create roles and change the permissions attached to them.',
            self::ModerateContent => 'Remove tracks, playlists and comments that belong to other people.',
            self::PromoteTracks => 'Put a track on the front page the visitors see before they sign in.',
            self::ManagePersonas => 'Create personas and edit the public identity of the ones the account manages.',
            self::ReuploadTracks => 'Upload a new audio file for a track you own, to replace a missing or broken recording.',
            self::ReviewResearch => 'Read every research manuscript, decide on it and publish it.',
        };
    }
}
