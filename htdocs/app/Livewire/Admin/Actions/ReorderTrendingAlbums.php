<?php

declare(strict_types=1);

namespace App\Livewire\Admin\Actions;

use App\Models\Playlist;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Write the ORDER of the trending albums -- the curated "Hear
 * what's trending" row at the top of the front page.
 *
 * The admin page reorders the list with drag & drop (and with the
 * up / down chevrons on a touch screen, where the native HTML5 drag
 * and drop does not work). The whole order travels to the server at
 * once, and the server persists it: the rows are rendered by the
 * server, so the drop does not move a row on its own.
 *
 * The permission is the `promote-tracks` one -- the same permission
 * the trending flag itself needs.
 */
class ReorderTrendingAlbums
{
    /**
     * Persist the new order.
     *
     * The ids arrive from the browser, so they are untrusted input:
     * only the albums that ARE trending are honoured, and an album
     * that is trending but missing from the list keeps its place at
     * the end (a partial list can never drop an album from the
     * row).
     *
     * @param  list<int|string>  $albumIds
     */
    public function reorder(User $actor, array $albumIds): void
    {
        // The rule lives in the policy (`PlaylistPolicy::reorderTrending`):
        // the `promote-tracks` permission.
        Gate::forUser($actor)->authorize('reorderTrending', Playlist::class);

        $current = Playlist::query()
            ->where('is_album', true)
            ->where('is_trending', true)
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        $ordered = [];

        foreach ($albumIds as $albumId) {
            $albumId = (int) $albumId;

            if (in_array($albumId, $current, true) && ! in_array($albumId, $ordered, true)) {
                $ordered[] = $albumId;
            }
        }

        // Whatever the caller did not mention keeps its place at
        // the end -- an album can never silently disappear from the
        // row because of a reordering.
        foreach ($current as $albumId) {
            if (! in_array($albumId, $ordered, true)) {
                $ordered[] = $albumId;
            }
        }

        DB::transaction(function () use ($ordered): void {
            foreach ($ordered as $index => $albumId) {
                Playlist::query()
                    ->whereKey($albumId)
                    ->update(['trending_position' => $index + 1]);
            }
        });
    }
}
