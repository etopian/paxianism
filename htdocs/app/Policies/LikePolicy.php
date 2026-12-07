<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Like;
use App\Models\User;

/**
 * Authorization for the likes.
 *
 * A like belongs to the ACTIVE PERSONA, not to the account: a band
 * and its manager's solo project can like the same track
 * independently.
 *
 * The question "may this persona like THAT track" is asked about the
 * TRACK (the record the visitor can see), so it lives in
 * `TrackPolicy::like()`. This policy owns the LIKE itself.
 */
class LikePolicy extends Policy
{
    /**
     * Whether the account may take the like back.
     */
    public function delete(User $actor, Like $like): bool
    {
        return $like->persona->isManagedBy($actor);
    }
}
