<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\UserPermission;
use App\Enums\UserRole;
use App\Models\User;

/**
 * Authorization for the accounts (the admin plane).
 *
 * The rules are deliberately NOT a blanket super-admin bypass -- the
 * admin plane has counter-rules that such a bypass would cancel:
 *
 *  - nobody may change their OWN roles (an admin could promote
 *    themselves, or lock the whole panel out by demoting themselves);
 *  - only a super admin may hand out the root role, or change
 *    another super admin;
 *  - only a super admin may change the email address of a super
 *    admin -- changing somebody else's address is a takeover, since
 *    the actor would receive the password-reset mail.
 *
 * Every one of those is an ability below, and the actions ask the
 * policy instead of re-implementing the comparison.
 */
class UserPolicy extends Policy
{
    /**
     * Whether the account may open the account menu (the header's
     * overflow popup).
     *
     * The menu shows the account's OWN settings, so every signed-in
     * account may open it.
     */
    public function viewAny(User $actor): bool
    {
        return true;
    }

    /**
     * Whether the actor may open the admin panel at all.
     *
     * This is the rule behind the `view-admin` gate and behind
     * `App\Http\Middleware\EnsureUserCanAccessAdmin`.
     */
    public function viewAdmin(User $actor): bool
    {
        return $this->permits($actor, UserPermission::ViewAdmin);
    }

    /**
     * Whether the actor may open the account's admin sheet.
     */
    public function view(?User $actor, User $target): bool
    {
        if ($actor === null) {
            return false;
        }

        return $actor->id === $target->id || $this->permits($actor, UserPermission::ManageUsers);
    }

    /**
     * Whether the actor may edit the account (name, username, bio,
     * location).
     *
     * The target is optional: without one the ability answers the
     * CAPABILITY ("may this actor edit accounts at all?" -- the flag
     * behind the admin panel's buttons), with one it answers the
     * per-account question.
     */
    public function update(User $actor, ?User $target = null): bool
    {
        return $this->updateRefusal($actor) === null;
    }

    /**
     * Why the actor may not edit the account (null when they may).
     *
     * The refusal is the SOURCE of truth -- the ability above is
     * built on it, and the action asks it for the message it shows
     * to the administrator. A component (or an action) that re-read
     * the permission itself could drift away from the rule.
     */
    public function updateRefusal(User $actor): ?string
    {
        if (! $this->permits($actor, UserPermission::ManageUsers)) {
            return __('You are not allowed to edit the accounts.');
        }

        return null;
    }

    /**
     * Whether the actor may change the account's email address.
     */
    public function changeEmail(User $actor, User $target): bool
    {
        return $this->changeEmailRefusal($actor, $target) === null;
    }

    /**
     * Why the actor may not change the account's email address
     * (null when they may).
     */
    public function changeEmailRefusal(User $actor, User $target): ?string
    {
        if (! $this->permits($actor, UserPermission::ManageUsers)) {
            return __('You are not allowed to edit the accounts.');
        }

        if ($this->isSuperAdmin($target) && ! $this->isSuperAdmin($actor)) {
            return __('Only a super admin can change the email address of a super admin.');
        }

        return null;
    }

    /**
     * Whether the actor may create a new account.
     */
    public function create(User $actor): bool
    {
        return $this->createRefusal($actor) === null;
    }

    /**
     * Why the actor may not create an account (null when they may).
     */
    public function createRefusal(User $actor): ?string
    {
        if (! $this->permits($actor, UserPermission::ManageUsers)) {
            return __('You are not allowed to create accounts.');
        }

        return null;
    }

    /**
     * Whether the actor may suspend (or restore) the account.
     *
     * The target is optional: without one the ability answers the
     * CAPABILITY ("may this actor suspend accounts at all?"), with
     * one it adds the per-account rules -- never your own account,
     * and only a super admin may suspend a super admin.
     */
    public function disable(User $actor, ?User $target = null): bool
    {
        if ($target === null) {
            return $this->permits($actor, UserPermission::DisableUsers);
        }

        return $this->disableRefusal($actor, $target) === null;
    }

    /**
     * Why the actor may not suspend (or restore) the account
     * (null when they may).
     */
    public function disableRefusal(User $actor, User $target): ?string
    {
        if (! $this->permits($actor, UserPermission::DisableUsers)) {
            return __('You are not allowed to disable accounts.');
        }

        if ($actor->id === $target->id) {
            return __('You cannot disable your own account.');
        }

        if ($this->isSuperAdmin($target) && ! $this->isSuperAdmin($actor)) {
            return __('Only a super admin can disable a super admin.');
        }

        return null;
    }

    /**
     * Whether the actor may replace the account's roles.
     *
     * The target is optional: without one the ability answers the
     * CAPABILITY ("may this actor hand out roles at all?"), with one
     * it adds the per-account rules -- never your own account, and
     * only a super admin may touch a super admin.
     */
    public function assignRoles(User $actor, ?User $target = null): bool
    {
        if ($target === null) {
            return $this->assignRolesCapabilityRefusal($actor) === null;
        }

        return $this->assignRolesRefusal($actor, $target) === null;
    }

    /**
     * Why the actor may not hand out roles AT ALL (null when they
     * may).
     *
     * This is the class-level question ("may this actor assign
     * roles?"), without the per-account rules -- it is the rule
     * behind the "create account" form's role picker.
     */
    public function assignRolesCapabilityRefusal(User $actor): ?string
    {
        if (! $this->permits($actor, UserPermission::AssignRoles)) {
            return __('You are not allowed to assign roles.');
        }

        return null;
    }

    /**
     * Why the actor may not replace the account's roles (null when
     * they may).
     */
    public function assignRolesRefusal(User $actor, User $target): ?string
    {
        if (! $this->permits($actor, UserPermission::AssignRoles)) {
            return __('You are not allowed to assign roles.');
        }

        if ($actor->id === $target->id) {
            return __('You cannot change your own roles.');
        }

        if ($this->isSuperAdmin($target) && ! $this->isSuperAdmin($actor)) {
            return __('Only a super admin can change the roles of a super admin.');
        }

        return null;
    }

    /**
     * Whether the actor may hand out the root role.
     */
    public function grantSuperAdmin(User $actor): bool
    {
        return $this->grantSuperAdminRefusal($actor) === null;
    }

    /**
     * Why the actor may not hand out the root role (null when they
     * may).
     */
    public function grantSuperAdminRefusal(User $actor): ?string
    {
        if (! $this->isSuperAdmin($actor)) {
            return __('Only a super admin can assign the super admin role.');
        }

        return null;
    }

    /**
     * Whether the actor may sign in as the account.
     *
     * The target is optional: without one the ability answers the
     * CAPABILITY ("may this actor impersonate at all?" -- only a
     * super admin, and not while they impersonate somebody
     * themselves), with one it adds the per-account rules.
     */
    public function impersonate(User $actor, ?User $target = null): bool
    {
        if (! $this->isSuperAdmin($actor)) {
            return false;
        }

        if (is_impersonating()) {
            return false;
        }

        if ($target === null) {
            return true;
        }

        if ($actor->id === $target->id) {
            return false;
        }

        return ! $target->isDisabled();
    }

    /**
     * Whether the actor may open a conversation with the account.
     *
     * Everybody may write to everybody else -- there is no "private
     * inbox" -- but nobody may write to themselves.
     */
    public function message(User $actor, User $target): bool
    {
        return $actor->id !== $target->id;
    }

    /**
     * Whether the account holds the root role.
     */
    private function isSuperAdmin(User $user): bool
    {
        return $user->hasUserRole(UserRole::SuperAdmin);
    }
}
