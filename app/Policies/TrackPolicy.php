<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Track;
use App\Models\User;

/**
 * Authorization for Track actions. Phase 3 only needs `delete`; the rest
 * of the matrix is filled out as new actions land.
 */
class TrackPolicy
{
    /**
     * Only the owner can delete a track. Cascade-deletes on the migration
     * (likes, comments) handle the rest.
     */
    public function delete(User $user, Track $track): bool
    {
        return $user->id === $track->user_id;
    }
}
