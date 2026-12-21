<?php

declare(strict_types=1);

namespace App\Support\Research;

/**
 * The DOI minting.
 *
 * A published article carries a DOI. The engine mints one from
 * the journal's prefix (configured in `config/research.php`) and
 * the article's slug:
 *
 *   10.5555/iqra/midnight-drive
 *
 * A journal that has registered a real prefix with Crossref or
 * DataCite puts it in the configuration and the DOIs it mints are
 * the real ones. Without a registered prefix the DOI still
 * identifies the article inside the journal and is published
 * with it -- the engine does not pretend to have registered
 * anything.
 */
final class ResearchDoi
{
    /**
     * The DOI of a manuscript.
     */
    public static function forSlug(string $slug): string
    {
        $prefix = rtrim(trim((string) config('research.journal.doi_prefix')), '/');

        if ($prefix === '') {
            $prefix = '10.5555/iqra';
        }

        return $prefix.'/'.trim($slug);
    }

    /**
     * The URL a DOI resolves at.
     */
    public static function url(string $doi): string
    {
        return 'https://doi.org/'.trim($doi);
    }
}
