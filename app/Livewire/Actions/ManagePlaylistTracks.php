<?php

declare(strict_types=1);

namespace App\Livewire\Actions;

use App\Models\Playlist;
use App\Models\Track;
use Illuminate\Support\Facades\DB;

/**
 * Add / remove tracks on a playlist. Both actions bump the
 * playlist's `tracks_count` so the counter cache stays accurate.
 */
class ManagePlaylistTracks
{
    /**
     * Append a track to the end of the playlist. Idempotent: if the
     * track is already in the playlist, no-op.
     */
    public function add(Playlist $playlist, Track $track): bool
    {
        return DB::transaction(function () use ($playlist, $track): bool {
            $existing = $playlist->tracks()->where('tracks.id', $track->id)->exists();

            if ($existing) {
                return false;
            }

            $nextPosition = (int) ($playlist->tracks()->max('playlist_track.position') ?? 0) + 1;

            $playlist->tracks()->attach($track->id, [
                'position' => $nextPosition,
            ]);

            $playlist->increment('tracks_count');

            return true;
        });
    }

    /**
     * Detach a track from a playlist. Idempotent.
     */
    public function remove(Playlist $playlist, Track $track): bool
    {
        return DB::transaction(function () use ($playlist, $track): bool {
            $existing = $playlist->tracks()->where('tracks.id', $track->id)->exists();

            if (! $existing) {
                return false;
            }

            $playlist->tracks()->detach($track->id);
            $playlist->decrement('tracks_count');

            return true;
        });
    }
}
