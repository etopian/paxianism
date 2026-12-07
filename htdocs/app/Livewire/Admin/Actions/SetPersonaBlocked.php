<?php

declare(strict_types=1);

namespace App\Livewire\Admin\Actions;

use App\Models\Persona;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Throwable;

/**
 * Block (or unblock) a persona.
 *
 * A persona block is the public-identity counterpart of a user
 * suspension: the account keeps signing in, but the persona is
 * removed from the public site. Its profile page 404s for everybody
 * except its managing accounts and `moderate-content` holders, and
 * its tracks vanish from every feed (the `persona_not_blocked`
 * global scope on `Track`, plus explicit filters on the persona
 * listings). The persona keeps ALL of its data -- unblocking
 * restores everything, nothing is deleted.
 *
 * The guard: the actor needs the `moderate-content` permission.
 * Unlike a user suspension there is no self-target rule -- a persona
 * is not an account, and an administrator who manages a blocked
 * persona through their own account may still block it (the block is
 * about the PUBLIC identity, not the session).
 */
class SetPersonaBlocked
{
    /**
     * Block or unblock the target persona.
     *
     * @throws AuthorizationException when the actor is not allowed to do this.
     */
    public function handle(Persona $persona, bool $blocked): Persona
    {
        $actor = auth()->user();

        // The rule lives in the policy (`PersonaPolicy::block`):
        // the `moderate-content` permission.
        if ($actor === null || ! Gate::forUser($actor)->allows('block', $persona)) {
            throw new AuthorizationException(__('You are not allowed to moderate content.'));
        }

        if ($blocked) {
            // Idempotent: an already-blocked persona keeps the
            // FIRST block timestamp (that is when the moderation
            // decision happened).
            $persona->blocked_at ??= Carbon::now();
        } else {
            $persona->blocked_at = null;
        }

        $persona->save();
        $persona->refresh();

        // The search index follows the moderation decision: a
        // blocked persona must not be findable, and an unblocked one
        // must be findable again.
        //
        // The index is an INDEX, not the source of truth: a failing
        // sync must not fail the moderation (the next import puts
        // the index straight again).
        try {
            if ($blocked) {
                $persona->unsearchable();
            } else {
                $persona->searchable();
            }
        } catch (Throwable $e) {
            report($e);
        }

        return $persona;
    }
}
