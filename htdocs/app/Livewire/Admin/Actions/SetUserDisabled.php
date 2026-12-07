<?php

declare(strict_types=1);

namespace App\Livewire\Admin\Actions;

use App\Models\User;
use App\Policies\UserPolicy;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * Suspend (or restore) a user account.
 *
 * A suspended account keeps all of its data -- tracks, playlists,
 * comments, likes -- but it can no longer sign in, and an open
 * session is terminated on the next request (see
 * `App\Http\Middleware\EnsureUserIsEnabled`).
 *
 * The guards:
 *
 *  1. The actor needs the `disable-users` permission.
 *  2. The actor may NOT suspend themselves. A self-suspension would
 *     end the session the administrator is working in, and the
 *     "restore" action would then be unreachable.
 *  3. Only a `super_admin` may suspend (or restore) a `super_admin`.
 */
class SetUserDisabled
{
    /**
     * Suspend or restore the target account.
     *
     * @throws AuthorizationException when the actor is not allowed to do this.
     */
    public function handle(User $actor, User $target, bool $disabled): void
    {
        // The rule lives in the policy (`UserPolicy::disable`):
        // the `disable-users` permission, never your own account, and
        // only a super admin may suspend a super admin. The policy
        // also carries the MESSAGE, so the reason for the refusal
        // can never drift away from the rule.
        $refusal = app(UserPolicy::class)->disableRefusal($actor, $target);

        if ($refusal !== null) {
            throw new AuthorizationException($refusal);
        }

        if ($disabled) {
            $target->disable();
        } else {
            $target->enable();
        }

        $target->refresh();
    }
}
