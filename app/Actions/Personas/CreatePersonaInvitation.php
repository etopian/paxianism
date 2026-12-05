<?php

declare(strict_types=1);

namespace App\Actions\Personas;

use App\Enums\PersonaRole;
use App\Models\Persona;
use App\Models\PersonaInvitation;
use App\Models\User;
use App\Notifications\PersonaInvited;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Invite an ACCOUNT to manage a persona.
 *
 * An invitation is addressed to an EMAIL (the account may not
 * exist yet) and carries the role the invitee will hold once they
 * accept. The OWNER role is never handed out here -- ownership is
 * transferred, never granted.
 */
class CreatePersonaInvitation
{
    public function handle(Persona $persona, User $inviter, string $email, PersonaRole $role): PersonaInvitation
    {
        if ($role === PersonaRole::Owner) {
            throw ValidationException::withMessages([
                'inviteEmail' => __('Ownership is transferred, not invited.'),
            ]);
        }

        $email = mb_strtolower(trim($email));

        $invitee = User::query()->where('email', $email)->first();

        return DB::transaction(function () use ($persona, $inviter, $email, $invitee, $role): PersonaInvitation {
            // One OPEN invitation per persona + email. A stale
            // pending / cancelled / declined row is replaced with a
            // fresh one (new token, new expiry); an ACCEPTED one
            // means the account is already on the team.
            $existing = PersonaInvitation::query()
                ->where('persona_id', $persona->id)
                ->where(function ($query) use ($email, $invitee): void {
                    $query->where('invited_email', $email);

                    if ($invitee !== null) {
                        $query->orWhere('invited_user_id', $invitee->id);
                    }
                })
                ->first();

            if ($existing !== null && $existing->status === PersonaInvitation::STATUS_ACCEPTED) {
                throw ValidationException::withMessages([
                    'inviteEmail' => __('That account already accepted an invitation.'),
                ]);
            }

            $attributes = [
                'persona_id' => $persona->id,
                'invited_by' => $inviter->id,
                'invited_user_id' => $invitee?->id,
                'invited_email' => $email,
                'role' => $role,
            ];

            if ($existing === null) {
                $invitation = PersonaInvitation::mint($attributes);
            } else {
                // A fresh token + expiry, back to pending.
                $invitation = $existing->forceFill([
                    ...$attributes,
                    'status' => PersonaInvitation::STATUS_PENDING,
                    'expires_at' => now()->addDays(PersonaInvitation::LIFETIME_DAYS),
                ]);
                $invitation->save();
            }

            // An existing account is told directly; an email-only
            // invitation is answered by the mailer.
            if ($invitee !== null) {
                $invitee->notify(new PersonaInvited($persona, $invitation));
            }

            return $invitation;
        });
    }
}
