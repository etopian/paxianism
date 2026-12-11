<?php

declare(strict_types=1);

namespace App\Livewire\Admin\Actions;

use App\Models\Track;
use App\Models\User;
use App\Policies\TrackPolicy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Write the ORDER of the promoted tracks -- the curated list of the
 * front page the visitors see before they sign in.
 *
 * The admin page reorders the list with drag & drop (and with the
 * up / down chevrons on a touch screen, where the native HTML5 drag
 * and drop does not work). The whole order travels to the server at
 * once, and the server persists it: the rows are rendered by the
 * server, so the drop does not move a row on its own.
 *
 * The permission is the `promote-tracks` one -- the same permission
 * the promote button itself needs.
 */
class ReorderPromotedTracks
{
    /**
     * Persist the new order.
     *
     * The ids arrive from the browser, so they are untrusted input:
     * only the tracks that ARE promoted are honoured, and a track
     * that is promoted but missing from the list keeps its place at
     * the end (a partial list can never drop a track).
     *
     * The global scopes are dropped on purpose -- the SAME reason
     * the admin page drops them: a promoted track that is still
     * being processed (or that belongs to a blocked persona) is on
     * the list, so it has to be part of the order. With the scopes
     * in place such a track would keep its old position and jump
     * around the list on every reordering.
     *
     * @param  list<int|string>  $trackIds
     */
    public function reorder(User $actor, array $trackIds): void
    {
        // The rule lives in the policy (`TrackPolicy::reorderPromoted`):
        // the `promote-tracks` permission.
        Gate::forUser($actor)->authorize('reorderPromoted', Track::class);

        $current = Track::withoutGlobalScope('processed')
            ->withoutGlobalScope('persona_not_blocked')
            ->where('is_promoted', true)
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        $ordered = [];

        foreach ($trackIds as $trackId) {
            $trackId = (int) $trackId;

            if (in_array($trackId, $current, true) && ! in_array($trackId, $ordered, true)) {
                $ordered[] = $trackId;
            }
        }

        // Whatever the caller did not mention keeps its place at
        // the end -- a track can never silently disappear from the
        // front page because of a reordering.
        foreach ($current as $trackId) {
            if (! in_array($trackId, $ordered, true)) {
                $ordered[] = $trackId;
            }
        }

        DB::transaction(function () use ($ordered): void {
            foreach ($ordered as $index => $trackId) {
                Track::withoutGlobalScopes()
                    ->whereKey($trackId)
                    ->update(['promoted_position' => $index + 1]);
            }
        });
    }
}
