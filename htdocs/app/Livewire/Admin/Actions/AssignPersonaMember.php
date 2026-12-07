<?php

declare(strict_types=1);

namespace App\Livewire\Admin\Actions;

use App\Enums\PersonaRole;
use App\Models\Persona;
use App\Models\PersonaMember;
use App\Models\PersonaOwnershipHistory;
use App\Models\User;
use App\Policies\PersonaPolicy;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * Put an account into a persona's management team with a role.
 *
 * This is the moderation counterpart of the persona's own team page
 * (`/personas/{slug}/manage`): the administrator does not need to
 * be a member of the persona to put somebody on its team -- which
 * is exactly what a takeover, a handover or a band split comes
 * down to.
 *
 * The guards:
 *
 *  1. The actor needs the `manage-users` permission. It is about
 *     WHO may manage what, so it belongs to the account
 *     administration, not to the content moderation.
 *  2. A persona has EXACTLY ONE owner. Handing out the `owner` role
 *     therefore MOVES the ownership: the previous owner steps down
 *     to `admin` (they keep managing it) and the trail gets its
 *     next entry -- exactly like a transfer the owner performs.
 *
 * The membership is idempotent: assigning a role to somebody who is
 * already on the team changes their role instead of adding a second
 * row.
 */
class AssignPersonaMember
{
    /**
     * Add the account to the persona's team with the given role.
     *
     * @throws AuthorizationException when the actor is not allowed to do this.
     */
    public function handle(User $actor, Persona $persona, User $member, PersonaRole $role): void
    {
        // The rule lives in the policy (`PersonaPolicy::assignMember`):
        // the `manage-users` permission.
        $refusal = app(PersonaPolicy::class)->assignMemberRefusal($actor);

        if ($refusal !== null) {
            throw new AuthorizationException($refusal);
        }

        DB::transaction(function () use ($persona, $member, $role): void {
            $membership = PersonaMember::query()
                ->where('persona_id', $persona->id)
                ->where('user_id', $member->id)
                ->first();

            if ($role === PersonaRole::Owner) {
                $this->handOverOwnership($persona, $member, $membership);

                return;
            }

            if ($membership === null) {
                PersonaMember::create([
                    'persona_id' => $persona->id,
                    'user_id' => $member->id,
                    'role' => $role,
                    'status' => PersonaMember::STATUS_ACTIVE,
                    'joined_at' => now(),
                ]);

                return;
            }

            $membership->forceFill([
                'role' => $role,
                'status' => PersonaMember::STATUS_ACTIVE,
            ])->save();
        });
    }

    /**
     * Move the ownership of the persona to the given account.
     */
    private function handOverOwnership(Persona $persona, User $member, ?PersonaMember $membership): void
    {
        $previous = PersonaMember::query()
            ->where('persona_id', $persona->id)
            ->where('role', PersonaRole::Owner)
            ->first();

        if ($membership === null) {
            $membership = PersonaMember::create([
                'persona_id' => $persona->id,
                'user_id' => $member->id,
                'role' => PersonaRole::Owner,
                'status' => PersonaMember::STATUS_ACTIVE,
                'joined_at' => now(),
            ]);
        } else {
            $membership->forceFill([
                'role' => PersonaRole::Owner,
                'status' => PersonaMember::STATUS_ACTIVE,
            ])->save();
        }

        // The previous owner steps down to admin -- they keep
        // managing the persona, they just do not own it any more.
        if ($previous !== null && $previous->id !== $membership->id) {
            $previous->forceFill(['role' => PersonaRole::Admin])->save();

            PersonaOwnershipHistory::create([
                'persona_id' => $persona->id,
                'previous_owner_id' => $previous->user_id,
                'new_owner_id' => $member->id,
                'transferred_at' => now(),
            ]);
        }
    }
}
