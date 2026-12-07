<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\UserPermission;
use App\Models\Persona;
use App\Models\User;

/**
 * Authorization for the personas -- the public identities of an
 * account.
 *
 * The persona carries its OWN role ladder (`App\Enums\PersonaRole`:
 * owner, admin, editor, contributor, analyst). The platform adds one
 * more dimension: the `manage-personas` PERMISSION, which an account
 * needs on top of its role before it may edit a public identity.
 *
 * Both are read HERE and nowhere else.
 */
class PersonaPolicy extends Policy
{
    /**
     * Whether the viewer may SEE the persona's public page.
     *
     * A blocked persona is visible to its managers and to the
     * moderators, to nobody else.
     */
    public function view(?User $user, Persona $persona): bool
    {
        return $persona->visibleTo($user);
    }

    /**
     * Whether the account may create a NEW persona.
     *
     * The allowance (how many personas the account may own) is a
     * quota and not a permission -- it is enforced by
     * `App\Actions\Personas\CreatePersona`, which throws a
     * validation error when the limit is reached.
     */
    public function create(User $user): bool
    {
        return $this->permits($user, UserPermission::ManagePersonas);
    }

    /**
     * Whether the account may edit the persona's public identity
     * (name, slug, type, bio, location, avatar, banner, links).
     *
     * Two things have to line up: the ROLE on the persona (owner /
     * admin / editor) and the `manage-personas` permission.
     */
    public function update(User $user, Persona $persona): bool
    {
        return $this->managesPersonaProfile($user, $persona)
            && $this->permits($user, UserPermission::ManagePersonas);
    }

    /**
     * Whether the account may edit the persona's profile from the
     * PROFILE PAGE (the inline "Edit profile" modal).
     *
     * This is the same write as `update`, but the surface is looser:
     * the profile page's own editor asks for the ROLE only, while the
     * manage page -- the full identity editor -- asks for the
     * `manage-personas` permission as well.
     */
    public function editProfile(User $user, Persona $persona): bool
    {
        return $this->managesPersonaProfile($user, $persona);
    }

    /**
     * Whether the account may PUBLISH content on this persona (a
     * track, a playlist, an album, an article or an event).
     *
     * This is the question every creation asks, and it is asked
     * about the PERSONA -- the gate resolves the policy by the model
     * it is given, so an ability that lives on the track's or the
     * playlist's policy could not be asked about a record that does
     * not exist yet.
     */
    public function publish(User $user, Persona $persona): bool
    {
        return $this->managesPersonaContent($user, $persona);
    }

    /**
     * Whether the account may act AS this persona.
     */
    public function activate(User $user, Persona $persona): bool
    {
        return $persona->isManagedBy($user);
    }

    /**
     * Whether the account may delete the persona.
     */
    public function delete(User $user, Persona $persona): bool
    {
        return $persona->roleFor($user)?->canDelete() ?? false;
    }

    /**
     * Whether the account may manage the persona's team (invite a
     * member, revoke an invitation, change a role, remove a member).
     */
    public function manageTeam(User $user, Persona $persona): bool
    {
        return $persona->roleFor($user)?->canManageTeam() ?? false;
    }

    /**
     * Whether the account may hand the persona over to somebody else.
     */
    public function transferOwnership(User $user, Persona $persona): bool
    {
        return $persona->roleFor($user)?->canTransferOwnership() ?? false;
    }

    /**
     * Whether the ACTIVE PERSONA may follow this persona.
     *
     * A blocked persona cannot gain new followers -- its profile
     * page is a 404 for the public, so the follow button is not
     * even reachable for a stranger. Un-following stays possible
     * for everybody (an old follower can always leave).
     */
    public function follow(User $user, Persona $persona): bool
    {
        if ($persona->isBlocked()) {
            return false;
        }

        return $persona->visibleTo($user);
    }

    /**
     * Whether the account may moderate the platform's content (the
     * `moderate-content` permission).
     *
     * The moderators have to see what they blocked, so the rule is
     * asked about the PERSONA -- the models that hide a blocked
     * persona's content (`Persona::visibleTo()` and
     * `Track::isVisibleTo()`) ask it through the gate.
     */
    public function moderate(User $actor): bool
    {
        return $this->permits($actor, UserPermission::ModerateContent);
    }

    /**
     * Whether the account may hide the persona from the public
     * (the moderation block).
     *
     * The target is optional: without one the ability answers the
     * CAPABILITY ("may this actor moderate the personas at all?").
     */
    public function block(User $user, ?Persona $persona = null): bool
    {
        return $this->blockRefusal($user) === null;
    }

    /**
     * Why the actor may not moderate the personas (null when they
     * may).
     */
    public function blockRefusal(User $user): ?string
    {
        if (! $this->moderate($user)) {
            return __('You are not allowed to moderate the personas.');
        }

        return null;
    }

    /**
     * Whether the account may put an account on the persona's team.
     *
     * This is the admin plane's job: it hands out a role on somebody
     * else's persona.
     *
     * The target is optional: without one the ability answers the
     * CAPABILITY ("may this actor assign personas at all?").
     */
    public function assignMember(User $user, ?Persona $persona = null): bool
    {
        return $this->assignMemberRefusal($user) === null;
    }

    /**
     * Why the actor may not put an account on a persona's team (null
     * when they may).
     */
    public function assignMemberRefusal(User $user): ?string
    {
        if (! $this->permits($user, UserPermission::ManageUsers)) {
            return __('You are not allowed to assign personas to accounts.');
        }

        return null;
    }
}
