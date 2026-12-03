<?php

namespace App\Actions\Teams;

use App\Models\Team;
use App\Models\User;

/**
 * Resolve the team a user should be operating in.
 *
 * Every account is supposed to own a personal team -- Fortify's
 * `CreateNewUser` creates one during registration. Accounts that drift
 * out of sync (a `team_members` row removed without updating
 * `users.current_team_id`, a personal team soft-deleted, a row deleted
 * by hand in the database) end up with no team at all, which locks them
 * out of every team-scoped page and turns a login attempt into a 403.
 *
 * This action repairs them on the fly: it reuses the personal team when
 * one is still around, and creates a fresh one when nothing is left.
 */
class EnsureCurrentTeam
{
    public function __construct(private CreateTeam $createTeam)
    {
        //
    }

    /**
     * Get the user's current team, repairing the account when needed.
     */
    public function handle(User $user): Team
    {
        $team = $user->currentTeam ?? $user->personalTeam();

        if (! $team) {
            return $this->createTeam->handle($user, $user->name."'s Team", isPersonal: true);
        }

        // The team exists but is not the active one (e.g. `current_team_id`
        // was nulled out). Re-activate it so the team-scoped URLs resolve.
        if (! $user->isCurrentTeam($team)) {
            $user->switchTeam($team);
        }

        return $team;
    }
}
