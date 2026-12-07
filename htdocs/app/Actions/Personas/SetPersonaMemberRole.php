<?php

declare(strict_types=1);

namespace App\Actions\Personas;

use App\Enums\PersonaRole;
use App\Models\Persona;
use App\Models\PersonaMember;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Change the role of a persona's member.
 *
 * Rules:
 *  - the acting account must hold `canManageTeam()` (owner/admin);
 *  - the OWNER's role cannot be changed here -- ownership is
 *    transferred by `TransferPersonaOwnership`;
 *  - an owner cannot demote THEMSELVES (the persona would be
 *    unmanageable); transferring is the way out.
 */
class SetPersonaMemberRole
{
    public function handle(Persona $persona, User $actor, int $memberId, PersonaRole $role): void
    {
        if ($role === PersonaRole::Owner) {
            throw ValidationException::withMessages([
                'role' => __('Ownership is transferred, not assigned.'),
            ]);
        }

        $member = PersonaMember::query()
            ->where('persona_id', $persona->id)
            ->find($memberId);

        if ($member === null || $member->status !== PersonaMember::STATUS_ACTIVE) {
            return;
        }

        if ($member->role === PersonaRole::Owner) {
            throw ValidationException::withMessages([
                'role' => __('The owner\'s role cannot be changed here. Transfer the ownership instead.'),
            ]);
        }

        if ((int) $member->user_id === (int) $actor->id && $actor->id === $persona->ownerId()) {
            throw ValidationException::withMessages([
                'role' => __('You cannot change your own role as the owner. Transfer the ownership instead.'),
            ]);
        }

        $member->forceFill(['role' => $role])->save();
    }
}
