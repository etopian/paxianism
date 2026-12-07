<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\UserPermission;
use App\Models\Persona;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

/**
 * The base of every policy in the application.
 *
 * A policy is the ONLY place that answers "may this account do this
 * to this record". The Livewire components, the Blade views and the
 * action classes all ask the policy -- they never read a role, a
 * permission or an owner column themselves.
 *
 * Three layers, in the order they are consulted:
 *
 *   1. RBAC storage -- Laratrust (`App\Enums\UserPermission`) and the
 *      per-persona / per-community role ladders. The policy READS
 *      them; nothing else does.
 *   2. Domain rules -- this class: what the role means for THIS
 *      record (ownership, visibility, state).
 *   3. Enforcement -- the routes (`can:` middleware), the Livewire
 *      components (`$this->authorize()`) and the Blade views
 *      (`@can`).
 *
 * ## Why there is no blanket super-admin bypass
 *
 * The usual Laravel recipe is a `before()` hook that returns `true`
 * for a super administrator. This application does NOT have one, on
 * purpose:
 *
 *  - a platform administrator is not a member of a persona, and a
 *    persona's content is not the platform's -- `TrackPolicy::delete`
 *    stays owner-only (see the policy's own docblock);
 *  - the admin plane has explicit counter-rules that a bypass would
 *    cancel: only a super admin may change the email address of
 *    another super admin, and nobody may change their own roles.
 *
 * The permissions that DO reach beyond one account (the admin panel)
 * grant them explicitly, in `UserPolicy` and `RolePolicy`.
 */
abstract class Policy
{
    use HandlesAuthorization;

    /**
     * Whether the account may manage the CONTENT of this persona
     * (its tracks, playlists, albums, articles and events).
     */
    protected function managesPersonaContent(User $user, Persona $persona): bool
    {
        return $persona->roleFor($user)?->canManageContent() ?? false;
    }

    /**
     * Whether the account may edit the PUBLIC PROFILE of this
     * persona (its name, slug, bio, avatar, banner and links).
     */
    protected function managesPersonaProfile(User $user, Persona $persona): bool
    {
        return $persona->roleFor($user)?->canManageProfile() ?? false;
    }

    /**
     * Whether the account holds the given platform permission.
     */
    protected function permits(User $user, UserPermission $permission): bool
    {
        return $user->hasUserPermission($permission);
    }
}
