<?php

namespace App\Concerns;

use Illuminate\Support\Str;

trait GeneratesUniqueTrackSlugs
{
    /**
     * Generate a unique slug for the track.
     *
     * Public: the upload form calls it directly, so a slug that still
     * FOLLOWS the title (and collides with an existing track) gets the
     * same -2 suffix a generated slug would get -- while a hand-typed
     * slug is never silently rewritten (it fails validation instead).
     *
     * Mirrors App\Concerns\GeneratesUniqueTeamSlugs but does not consult
     * soft-deleted rows (tracks are not soft-deleted — owner deletes are
     * hard deletes with file cleanup, post-MVP).
     */
    public static function generateUniqueTrackSlug(string $title, ?int $excludeId = null): string
    {
        $defaultSlug = Str::slug($title) ?: 'track';

        $query = static::query()
            ->where(function ($query) use ($defaultSlug) {
                $query->where('slug', $defaultSlug)
                    ->orWhere('slug', 'like', $defaultSlug.'-%');
            });

        if ($excludeId) {
            $query->where('id', '!=', $excludeId);
        }

        $existingSlugs = $query->pluck('slug');

        $maxSuffix = $existingSlugs
            ->map(function (string $slug) use ($defaultSlug): ?int {
                if ($slug === $defaultSlug) {
                    return 0;
                } elseif (preg_match('/^'.preg_quote($defaultSlug, '/').'-(\d+)$/', $slug, $matches)) {
                    return (int) $matches[1];
                }

                return null;
            })
            ->filter(fn (?int $suffix) => $suffix !== null)
            ->max() ?? 0;

        return $existingSlugs->isEmpty()
            ? $defaultSlug
            : $defaultSlug.'-'.($maxSuffix + 1);
    }
}
