<?php

declare(strict_types=1);

namespace App\Livewire\Actions;

use App\Models\Playlist;
use App\Models\Track;
use Illuminate\Support\Facades\DB;

/**
 * Add / remove tracks on a playlist. Both actions bump the
 * playlist's `tracks_count` so the counter cache stays accurate.
 *
 * An ALBUM is a RELEASE by its owner: its tracks have to belong to
 * the album's own persona. A PLAYLIST is a curation and may hold
 * anybody's public track. The rule is enforced HERE, so every path
 * into an album's tracklist obeys it -- the pickers already only
 * suggest the owner's tracks.
 */
class ManagePlaylistTracks
{
    /**
     * May this track go into this playlist? A playlist takes any
     * track; an album takes only the tracks of its owner persona.
     */
    private function accepts(Playlist $playlist, Track $track): bool
    {
        if (! $playlist->isAlbum()) {
            return true;
        }

        return (int) $track->persona_id === (int) $playlist->persona_id;
    }

    /**
     * Append a track to the end of the playlist. Idempotent: if the
     * track is already in the playlist, no-op.
     */
    public function add(Playlist $playlist, Track $track): bool
    {
        if (! $this->accepts($playlist, $track)) {
            return false;
        }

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
     * Append many tracks in one go, preserving the given order.
     *
     * Used by "save the queue as a playlist": the whole queue is
     * added with a single INSERT instead of one query per track.
     * Tracks that are already in the playlist are skipped (the
     * playlist's `tracks_count` only counts what was really
     * added).
     *
     * @param  list<Track>  $tracks
     * @return int The number of tracks that were added.
     */
    public function addMany(Playlist $playlist, array $tracks): int
    {
        if ($tracks === []) {
            return 0;
        }

        return DB::transaction(function () use ($playlist, $tracks): int {
            $existing = $playlist->tracks()->pluck('tracks.id')->all();

            $nextPosition = (int) ($playlist->tracks()->max('playlist_track.position') ?? 0);

            $rows = [];
            $now = now();

            foreach ($tracks as $track) {
                if (in_array($track->id, $existing, true)) {
                    continue;
                }

                // An album only holds its owner persona's tracks.
                if (! $this->accepts($playlist, $track)) {
                    continue;
                }

                $nextPosition++;

                $rows[] = [
                    'track_id' => $track->id,
                    'position' => $nextPosition,
                ];
            }

            if ($rows === []) {
                return 0;
            }

            $playlist->tracks()->attach($rows);
            $playlist->increment('tracks_count', count($rows));

            return count($rows);
        });
    }

    /**
     * Reorder the tracks of a playlist.
     *
     * The drag & drop list in the playlist edit modal sends the
     * new order as a list of track ids. Only the tracks that are
     * actually in the playlist are honoured -- an id that is not
     * in the playlist is ignored (and a track that is in the
     * playlist but missing from the list keeps its place at the
     * end, so a partial list can never drop a track).
     *
     * The positions are rewritten densely (1..N) so the playlist
     * page's "ordered by position" stays correct.
     *
     * @param  list<int|string>  $trackIds
     */
    public function reorder(Playlist $playlist, array $trackIds): void
    {
        $current = $playlist->tracks()->pluck('tracks.id')->map(fn ($id): int => (int) $id)->all();

        $ordered = [];

        foreach ($trackIds as $trackId) {
            $trackId = (int) $trackId;

            if (in_array($trackId, $current, true) && ! in_array($trackId, $ordered, true)) {
                $ordered[] = $trackId;
            }
        }

        // Whatever the caller did not mention keeps its place at
        // the end -- a track can never silently disappear from the
        // playlist because of a reordering.
        foreach ($current as $trackId) {
            if (! in_array($trackId, $ordered, true)) {
                $ordered[] = $trackId;
            }
        }

        DB::transaction(function () use ($playlist, $ordered): void {
            foreach ($ordered as $index => $trackId) {
                $playlist->tracks()->updateExistingPivot($trackId, [
                    'position' => $index + 1,
                ]);
            }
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
