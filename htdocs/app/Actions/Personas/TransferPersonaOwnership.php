<?php

declare(strict_types=1);

namespace App\Actions\Personas;

use App\Enums\PersonaRole;
use App\Models\Persona;
use App\Models\PersonaMember;
use App\Models\PersonaOwnershipHistory;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Hand the persona to another account.
 *
 * The transfer is atomic: the previous owner steps down to
 * `admin` (they keep managing, they just do not own any more),
 * the next owner gets the `owner` role, and the trail gets its
 * next entry. A persona always has EXACTLY ONE owner.
 */
class TransferPersonaOwnership
{
    public function handle(Persona $persona, User $actor, User $nextOwner): void
    {
        // The rule lives in the policy
        // (`PersonaPolicy::transferOwnership`): only the current
        // owner may hand the persona over.
        if (! Gate::forUser($actor)->allows('transferOwnership', $persona)) {
            throw ValidationException::withMessages([
                'email' => __('Only the current owner can transfer the ownership.'),
            ]);
        }

        if ((int) $nextOwner->id === (int) $actor->id) {
            throw ValidationException::withMessages([
                'email' => __('You already own this persona.'),
            ]);
        }

        DB::transaction(function () use ($persona, $nextOwner): void {
            $previousOwnerMembership = PersonaMember::query()
                ->where('persona_id', $persona->id)
                ->where('role', PersonaRole::Owner)
                ->first();

            $previousOwnerId = $previousOwnerMembership?->user_id;

            // The next owner joins the team (or is promoted from it).
            $nextMembership = PersonaMember::query()
                ->where('persona_id', $persona->id)
                ->where('user_id', $nextOwner->id)
                ->first();

            if ($nextMembership === null) {
                PersonaMember::create([
                    'persona_id' => $persona->id,
                    'user_id' => $nextOwner->id,
                    'role' => PersonaRole::Owner,
                    'status' => PersonaMember::STATUS_ACTIVE,
                    'joined_at' => now(),
                ]);
            } else {
                $nextMembership->forceFill([
                    'role' => PersonaRole::Owner,
                    'status' => PersonaMember::STATUS_ACTIVE,
                ])->save();
            }

            // The previous owner steps down to admin.
            if ($previousOwnerMembership !== null) {
                $previousOwnerMembership->forceFill(['role' => PersonaRole::Admin])->save();
            }

            PersonaOwnershipHistory::create([
                'persona_id' => $persona->id,
                'previous_owner_id' => $previousOwnerId,
                'new_owner_id' => $nextOwner->id,
                'transferred_at' => now(),
            ]);

            // If the transferring account was ACTING as this
            // persona, that stays fine: they still manage it.
        });
    }
}
