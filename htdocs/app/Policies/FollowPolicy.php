<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Follow;
use App\Models\User;

/**
 * Authorization for the follows.
 *
 * The question "may this persona follow THAT persona" is asked about
 * the PERSONA, so it lives in `PersonaPolicy::follow()`. This policy
 * owns the FOLLOW itself.
 */
class FollowPolicy extends Policy
{
    /**
     * Whether the account may take the follow back.
     *
     * Un-following stays possible for everybody: an old follower can
     * always leave.
     */
    public function delete(User $actor, Follow $follow): bool
    {
        return $follow->follower->isManagedBy($actor);
    }
}
