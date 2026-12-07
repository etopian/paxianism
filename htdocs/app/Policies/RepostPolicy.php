<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Repost;
use App\Models\User;

/**
 * Authorization for the reposts.
 *
 * The question "may this persona repost THAT track" is asked about
 * the TRACK (the record the visitor can see), so it lives in
 * `TrackPolicy::repost()`. This policy owns the REPOST itself.
 */
class RepostPolicy extends Policy
{
    /**
     * Whether the account may take the repost back.
     */
    public function delete(User $actor, Repost $repost): bool
    {
        return $repost->persona->isManagedBy($actor);
    }
}
