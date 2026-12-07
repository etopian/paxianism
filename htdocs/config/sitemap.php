<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Sitemap
    |--------------------------------------------------------------------------
    |
    | The XML sitemap of the site is SPLIT: `/sitemap.xml` is the
    | index and every content type lives in its own part
    | (`/sitemap-tracks.xml`, ...). A type that outgrows one file
    | is split into chunks of `chunk_size` URLs
    | (`/sitemap-tracks-1.xml`, `/sitemap-tracks-2.xml`, ...) and
    | the index lists every chunk.
    |
    | The search engines accept at most 50,000 URLs (and 50 MB)
    | per sitemap, so the split is what keeps a growing site
    | inside the limit.
    |
    */

    /*
    |--------------------------------------------------------------------------
    | Sitemap chunk size
    |--------------------------------------------------------------------------
    |
    | The maximum number of URLs in one sitemap file. Google's
    | limit is 50,000; a smaller number keeps the files small
    | enough to be generated (and cached) quickly.
    |
    */

    'chunk_size' => (int) env('SITEMAP_CHUNK_SIZE', 10000),

    /*
    |--------------------------------------------------------------------------
    | Sitemap cache
    |--------------------------------------------------------------------------
    |
    | The sitemap is generated on demand and cached for this many
    | minutes -- a new upload shows up in the sitemap after at
    | most this long. The cache is keyed per part, so a big
    | tracks part does not hold the whole sitemap.
    |
    */

    'cache_minutes' => (int) env('SITEMAP_CACHE_MINUTES', 10),

];
