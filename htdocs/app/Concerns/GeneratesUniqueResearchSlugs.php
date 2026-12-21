<?php

declare(strict_types=1);

namespace App\Concerns;

use Illuminate\Support\Str;

/**
 * Generate a unique slug for a research manuscript.
 *
 * Mirrors `GeneratesUniqueArticleSlugs` (no soft-deletes on
 * manuscripts) and the track / team variants.
 *
 * The slug is the URL path component of
 * `/research/articles/{slug}`, so it must be unique across the
 * whole `research_manuscripts` table -- the article's URL is its
 * permanent address, and the DOI is minted from it.
 */
trait GeneratesUniqueResearchSlugs
{
    /**
     * The unique slug of a title.
     *
     * The first article with a title gets the plain slug; the
     * next one gets `-1`, the one after that `-2`, and so on.
     */
    protected static function generateUniqueResearchSlug(string $title, ?int $excludeId = null): string
    {
        $defaultSlug = Str::slug($title) ?: 'article';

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
            ->filter(fn (?int $suffix): bool => $suffix !== null)
            ->max() ?? 0;

        return $existingSlugs->isEmpty()
            ? $defaultSlug
            : $defaultSlug.'-'.($maxSuffix + 1);
    }
}
