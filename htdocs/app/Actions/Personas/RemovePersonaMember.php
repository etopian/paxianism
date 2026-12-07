<?php

declare(strict_types=1);

namespace App\Actions\Personas;

use App\Enums\PersonaRole;
use App\Models\Persona;
use App\Models\PersonaMember;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Take a member off a persona's team.
 *
 * The owner cannot be removed -- ownership has to be transferred
 * first -- and a manager cannot remove themselves through this
 * action (leaving a persona you own is the transfer flow).
 */
class RemovePersonaMember
{
    public function handle(Persona $persona, User $actor, int $memberId): void
    {
        // The rule lives in the policy (`PersonaPolicy::manageTeam`):
        // only the owner / admin may change the team.
        if (! Gate::forUser($actor)->allows('manageTeam', $persona)) {
            throw ValidationException::withMessages([
                'member' => __('You may not manage the team of this persona.'),
            ]);
        }

        $member = PersonaMember::query()
            ->where('persona_id', $persona->id)
            ->find($memberId);

        if ($member === null) {
            return;
        }

        if ($member->role === PersonaRole::Owner) {
            throw ValidationException::withMessages([
                'member' => __('The owner cannot be removed. Transfer the ownership first.'),
            ]);
        }

        if ((int) $member->user_id === (int) $actor->id) {
            throw ValidationException::withMessages([
                'member' => __('You cannot remove yourself from the team.'),
            ]);
        }

        $member->forceFill(['status' => PersonaMember::STATUS_SUSPENDED])->save();
    }
}
