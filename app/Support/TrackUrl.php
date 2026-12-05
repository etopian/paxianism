<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Track;

/**
 * Resolves the canonical URL of a track, for notifications.
 *
 * A notification stores the track's id (plus a snapshot of its
 * title and its owner's username). The URL is built from the
 * LIVE track, so a track that was renamed or re-slugged still
 * resolves, and a deleted track resolves to `null` -- the view
 * then renders the title as plain text instead of a broken link.
 *
 * The lookup is cached per instance: a notifications list can
 * reference the same track more than once, and every miss costs
 * two queries (the track and its owner).
 *
 * Every component that renders notifications keeps its OWN
 * instance, so the cache lives exactly as long as the request
 * that renders them. It must NOT be a container singleton: a
 * Livewire request is a fresh application instance, but two
 * components in the same request (the notifications page and the
 * header's dropdown) each need their own cache lifetime.
 */
final class TrackUrl
{
    /**
     * @var array<int, string|null>
     */
    private array $cache = [];

    public function for(mixed $trackId): ?string
    {
        if ($trackId === null || $trackId === '') {
            return null;
        }

        $trackId = (int) $trackId;

        if (! array_key_exists($trackId, $this->cache)) {
            // The track page resolves a track that is still being
            // processed (the `processed` global scope is dropped
            // there), so the URL helper has to find it too.
            $track = Track::withoutGlobalScope('processed')->withoutGlobalScope('persona_not_blocked')->with('persona:id,name,slug')->find($trackId);

            $this->cache[$trackId] = $track === null
                ? null
                : route('tracks.show', [
                    'persona' => $track->persona->slug,
                    'track' => $track->slug,
                ]);
        }

        return $this->cache[$trackId];
    }
}
