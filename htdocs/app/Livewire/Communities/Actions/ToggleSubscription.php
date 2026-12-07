<?php

declare(strict_types=1);

namespace App\Livewire\Communities\Actions;

use App\Enums\CommunityRole;
use App\Models\Community;
use App\Models\CommunityMember;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

/**
 * Toggle the authenticated user's subscription to
 * a community. Idempotent: calling it twice ends
 * with no membership (the same as the starting
 * state).
 *
 * Counter-cache (`Community.subscribers_count`)
 * is updated automatically by the
 * CommunityMember model's `created` / `deleted`
 * events -- see `App\Models\CommunityMember`.
 *
 * Self-leave protection: the community's owner
 * cannot unsubscribe (they have to delete the
 * community or transfer ownership, neither of
 * which is in the MVP). Trying to unsubscribe
 * the owner is a silent no-op.
 *
 * Banned users cannot subscribe (re-subscribing
 * while banned is also rejected). The ban check
 * is the same `Community::userIsBanned()` helper
 * used by the post / vote / comment routes, so
 * the rule is enforced consistently across the
 * whole feature.
 *
 * For guests (no `Auth::id()`), the toggle is a
 * silent no-op -- the calling Livewire component
 * is expected to redirect to /login before
 * dispatching the action. We return `null` rather
 * than throwing so the action can be wired up
 * as a `wire:click` handler without
 * try/catching the exception in the view.
 */
class ToggleSubscription
{
    public function toggle(Community $community): ?bool
    {
        $userId = Auth::id();

        if ($userId === null) {
            return null;
        }

        // The rule lives in the policy (`CommunityPolicy::subscribe`):
        // a banned user cannot subscribe.
        if (! Gate::forUser(Auth::user())->allows('subscribe', $community)) {
            return null;
        }

        // The owner cannot unsubscribe -- they have
        // to delete the community instead.
        if ($community->userIsOwner(Auth::user())) {
            return null;
        }

        $existing = CommunityMember::query()
            ->where('community_id', $community->id)
            ->where('user_id', $userId)
            ->first();

        if ($existing !== null) {
            $existing->delete();

            return false;
        }

        CommunityMember::create([
            'community_id' => $community->id,
            'user_id' => $userId,
            'role' => CommunityRole::Member->value,
            'joined_at' => now(),
        ]);

        return true;
    }
}
