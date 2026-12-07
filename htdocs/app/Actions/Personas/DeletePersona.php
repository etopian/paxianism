<?php

declare(strict_types=1);

namespace App\Actions\Personas;

use App\Models\Persona;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Delete a persona (owner only).
 *
 * A persona's public content (tracks, playlists, comments, ...)
 * cascades with the row via the foreign keys -- that is the
 * documented behaviour of deleting a public identity. The
 * managing ACCOUNTS are untouched: their logins, their messages,
 * their teams are their own.
 *
 * The DEFAULT persona of an account cannot be deleted while it is
 * still default for its creator unless another persona exists to
 * take over -- an account always needs at least one persona.
 */
class DeletePersona
{
    public function handle(Persona $persona, ?User $actor): void
    {
        if ($actor === null) {
            abort(401);
        }

        // The rule lives in the policy (`PersonaPolicy::delete`):
        // only the owner may delete the persona.
        if (! Gate::forUser($actor)->allows('delete', $persona)) {
            throw ValidationException::withMessages([
                'persona' => __('Only the owner can delete a persona.'),
            ]);
        }

        // Another persona of the same account must take the
        // "default" flag when the default is being deleted.
        DB::transaction(function () use ($persona): void {
            $creator = $persona->created_by !== null ? User::find($persona->created_by) : null;

            if ($creator !== null && (int) $creator->default_persona_id === (int) $persona->id) {
                $replacement = $creator->personas()
                    ->where('personas.id', '!=', $persona->id)
                    ->orderBy('created_at')
                    ->first();

                if ($replacement === null) {
                    throw ValidationException::withMessages([
                        'persona' => __('This is the only persona of the account that created it, so it cannot be deleted.'),
                    ]);
                }

                $creator->forceFill(['default_persona_id' => $replacement->id])->save();
            }

            // Sessions that were ACTING as this persona recover on
            // their own: the active-persona resolver validates the
            // membership on every request and falls back to the
            // account's default persona when the row is gone
            // (see User::activePersona()).
            $persona->delete();
        });
    }
}
