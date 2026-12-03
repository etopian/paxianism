<?php

declare(strict_types=1);

namespace App\Livewire\Admin\Actions;

use App\Enums\UserPermission;
use App\Enums\UserRole;
use App\Models\User;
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
        if (! $actor->hasUserPermission(UserPermission::DisableUsers)) {
            throw new AuthorizationException(__('You are not allowed to disable accounts.'));
        }

        if ($actor->id === $target->id) {
            throw new AuthorizationException(__('You cannot disable your own account.'));
        }

        $targetIsSuperAdmin = $target->roles()
            ->where('name', UserRole::SuperAdmin->value)
            ->exists();

        if ($targetIsSuperAdmin && ! $actor->hasUserRole(UserRole::SuperAdmin)) {
            throw new AuthorizationException(__('Only a super admin can disable a super admin.'));
        }

        if ($disabled) {
            $target->disable();
        } else {
            $target->enable();
        }

        $target->refresh();
    }
}
