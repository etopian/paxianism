<?php

declare(strict_types=1);

namespace App\Concerns;

use Illuminate\Support\Str;

/**
 * Slug generation for the Community model.
 *
 * Mirrors the pattern in
 * `App\Concerns\GeneratesUniqueTeamSlugs` and
 * `App\Concerns\GeneratesUniqueTrackSlugs`:
 *  - on the `creating` event, generate a slug from the
 *    community name (or a generic prefix if the name is
 *    empty);
 *  - on the `updating` event, regenerate when the name
 *    changes so a rename keeps the URL in sync;
 *  - if the chosen slug already exists, append a numeric
 *    suffix (`-2`, `-3`, ...) until a free slot is found;
 *  - the slug must be URL-safe (lowercase ASCII, no
 *    punctuation); we use Laravel's `Str::slug` helper.
 *
 * Communities do NOT use soft deletes (the Communities
 * table does not include `deleted_at`), so we don't pass
 * a ` $ignoreId` arg to scope the uniqueness check the
 * way `GeneratesUniqueTeamSlugs` does.
 */
trait GeneratesUniqueCommunitySlugs
{
    /**
     * Build a unique slug for a community based on its name.
     *
     * If $name is empty, falls back to a generic
     * `community-{random}` slug. The random suffix is six
     * base-36 characters (~2 billion combinations), so
     * collisions on the fallback are astronomically rare.
     */
    public static function generateUniqueCommunitySlug(string $name): string
    {
        $base = Str::slug($name);

        if ($base === '') {
            $base = 'community-'.Str::lower(Str::random(6));
        }

        $slug = $base;
        $suffix = 2;

        while (static::where('slug', $slug)->exists()) {
            $slug = $base.'-'.$suffix;
            $suffix++;
        }

        return $slug;
    }
}
