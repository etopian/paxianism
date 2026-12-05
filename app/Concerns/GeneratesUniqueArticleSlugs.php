<?php

declare(strict_types=1);

namespace App\Concerns;

use Illuminate\Support\Str;

/**
 * Generate a unique slug for an article.
 *
 * Mirrors `GeneratesUniqueTrackSlugs`
 * (no soft-deletes on articles) and
 * the team / playlist variants. The
 * slug is the URL path component for
 * `/p/{persona}/articles/{slug}`, so it
 * must be unique across the whole
 * articles table (not per user -- the
 * URL pattern keeps the user in the
 * path, but the article slug is the
 * disambiguator within the user's
 * namespace, and the DB has a global
 * unique on it).
 */
trait GeneratesUniqueArticleSlugs
{
    protected static function generateUniqueArticleSlug(string $title, ?int $excludeId = null): string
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
            ->filter(fn (?int $suffix) => $suffix !== null)
            ->max() ?? 0;

        return $existingSlugs->isEmpty()
            ? $defaultSlug
            : $defaultSlug.'-'.($maxSuffix + 1);
    }
}
