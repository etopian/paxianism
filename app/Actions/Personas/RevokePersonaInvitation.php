<?php

declare(strict_types=1);

namespace App\Actions\Personas;

use App\Models\Persona;
use App\Models\PersonaInvitation;

/**
 * Cancel an open invitation. A cancelled invitation cannot be
 * accepted; the row stays (it is part of the trail).
 */
class RevokePersonaInvitation
{
    public function handle(Persona $persona, int $invitationId): void
    {
        $invitation = PersonaInvitation::query()
            ->where('persona_id', $persona->id)
            ->find($invitationId);

        if ($invitation === null || ! $invitation->isPending()) {
            return;
        }

        $invitation->forceFill(['status' => PersonaInvitation::STATUS_CANCELLED])->save();
    }
}
