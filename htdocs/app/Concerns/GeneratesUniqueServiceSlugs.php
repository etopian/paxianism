<?php

declare(strict_types=1);

namespace App\Concerns;

use Illuminate\Support\Str;

/**
 * Generate a unique slug for a service.
 *
 * Mirrors `GeneratesUniqueArticleSlugs`
 * (no soft-deletes) and the track /
 * playlist variants. The slug is the
 * URL path component for
 * `/p/{persona}/services/{slug}`, so it
 * is unique across the whole services
 * table (the DB has a global unique on
 * it).
 */
trait GeneratesUniqueServiceSlugs
{
    protected static function generateUniqueServiceSlug(string $title, ?int $excludeId = null): string
    {
        $defaultSlug = Str::slug($title) ?: 'service';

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

        // The first collision with an exact
        // match gets `-1`; further ones count
        // up -- the same convention the
        // article slugs use.
        return $existingSlugs->isEmpty()
            ? $defaultSlug
            : $defaultSlug.'-'.($maxSuffix + 1);
    }
}
