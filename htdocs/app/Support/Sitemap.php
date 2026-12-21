<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Article;
use App\Models\Community;
use App\Models\Persona;
use App\Models\Playlist;
use App\Models\ResearchManuscript;
use App\Models\Service;
use App\Models\Track;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * The XML sitemap of the site, split into several files.
 *
 * A sitemap is a sitemap INDEX plus one or more SITEMAPS (the
 * "parts"). The index lists the parts, the parts list the URLs.
 * Splitting is what keeps the thing inside the search engines'
 * limits: a single sitemap may hold at most 50,000 URLs and
 * 50 MB (uncompressed), and a site that outgrows that has to
 * split -- which is exactly what this class does.
 *
 * The parts are per CONTENT TYPE, and each type is further split
 * into chunks of `sitemap.chunk_size` URLs when it outgrows one
 * file:
 *
 *   /sitemap.xml                  the index
 *   /sitemap-static-1.xml         the fixed pages
 *   /sitemap-users-1.xml          the public profiles
 *   /sitemap-tracks-1.xml         the public tracks
 *   /sitemap-playlists-1.xml      the public playlists
 *   /sitemap-articles-1.xml       the public articles
 *   /sitemap-services-1.xml       the public services
 *   /sitemap-communities-1.xml    the public communities
 *
 * When a type has more than `chunk_size` URLs it becomes
 * `sitemap-tracks-1.xml`, `sitemap-tracks-2.xml`, ... and the
 * index lists every chunk.
 *
 * ONLY PUBLIC CONTENT goes in. A private track, a private playlist
 * and a private article are 404 for everybody but their owner, so
 * listing them would be a leak (and a "page not found" in the
 * search results).
 */
class Sitemap
{
    /**
     * The content types of the sitemap, in the order they appear
     * in the index.
     *
     * The key is the part's name (`tracks`), the value the label
     * used in the index (not shown to the search engines, but it
     * makes the XML readable).
     *
     * @var array<string, string>
     */
    public const PARTS = [
        'static' => 'Static pages',
        'users' => 'User profiles',
        'tracks' => 'Tracks',
        'playlists' => 'Playlists',
        'articles' => 'Articles',
        'services' => 'Services',
        'communities' => 'Communities',
        'research' => 'Research articles',
    ];

    /**
     * The `changefreq` and `priority` per part. The search
     * engines use them as hints; they are ignored by most.
     *
     * @var array<string, array{changefreq: string, priority: string}>
     */
    private const HINTS = [
        'static' => ['changefreq' => 'daily', 'priority' => '0.8'],
        'users' => ['changefreq' => 'weekly', 'priority' => '0.6'],
        'tracks' => ['changefreq' => 'weekly', 'priority' => '0.9'],
        'playlists' => ['changefreq' => 'weekly', 'priority' => '0.7'],
        'articles' => ['changefreq' => 'weekly', 'priority' => '0.7'],
        'services' => ['changefreq' => 'weekly', 'priority' => '0.6'],
        'communities' => ['changefreq' => 'weekly', 'priority' => '0.6'],
        'research' => ['changefreq' => 'weekly', 'priority' => '0.8'],
    ];

    /**
     * The XML sitemap index: the list of the parts.
     */
    public function indexXml(): string
    {
        return Cache::remember(
            'sitemap:index',
            now()->addMinutes((int) config('sitemap.cache_minutes')),
            function (): string {
                $urls = '';

                foreach (array_keys(self::PARTS) as $part) {
                    foreach ($this->chunkNumbers($part) as $chunk) {
                        $urls .= "  <sitemap>\n"
                            .'    <loc>'.self::escape($this->partUrl($part, $chunk))."</loc>\n"
                            .'    <lastmod>'.Carbon::now()->toAtomString()."</lastmod>\n"
                            ."  </sitemap>\n";
                    }
                }

                return $this->document('sitemapindex', $urls);
            },
        );
    }

    /**
     * The XML of one part (one chunk of one content type).
     */
    public function partXml(string $part, int $chunk): string
    {
        return Cache::remember(
            'sitemap:part:'.$part.':'.$chunk,
            now()->addMinutes((int) config('sitemap.cache_minutes')),
            function () use ($part, $chunk): string {
                $hint = self::HINTS[$part] ?? self::HINTS['static'];
                $urls = '';

                foreach ($this->urls($part, $chunk) as $url) {
                    $urls .= "  <url>\n"
                        .'    <loc>'.self::escape($url['loc'])."</loc>\n"
                        .($url['lastmod'] ? '    <lastmod>'.$url['lastmod']."</lastmod>\n" : '')
                        .'    <changefreq>'.$hint['changefreq']."</changefreq>\n"
                        .'    <priority>'.$hint['priority']."</priority>\n"
                        ."  </url>\n";
                }

                return $this->document('urlset', $urls);
            },
        );
    }

    /**
     * Whether a part (and a chunk of it) exists.
     */
    public function hasPart(string $part, int $chunk = 1): bool
    {
        if (! array_key_exists($part, self::PARTS)) {
            return false;
        }

        return $chunk >= 1 && $chunk <= count($this->chunkNumbers($part));
    }

    /**
     * The chunk numbers a part is split into: `[1]` for a part
     * that fits in one file, `[1, 2, 3]` for one that does not.
     *
     * @return list<int>
     */
    public function chunkNumbers(string $part): array
    {
        $size = max(1, (int) config('sitemap.chunk_size'));
        $total = $this->count($part);

        return $total === 0 ? [1] : range(1, (int) ceil($total / $size));
    }

    /**
     * The URL of a part's file.
     */
    public function partUrl(string $part, int $chunk): string
    {
        return route('sitemap.part', ['part' => $part.'-'.$chunk]);
    }

    /**
     * The URLs of one chunk of one part.
     *
     * @return list<array{loc: string, lastmod: ?string}>
     */
    public function urls(string $part, int $chunk): array
    {
        $size = max(1, (int) config('sitemap.chunk_size'));
        $offset = ($chunk - 1) * $size;

        return match ($part) {
            'static' => $this->staticUrls(),
            'users' => $this->userUrls($size, $offset),
            'tracks' => $this->trackUrls($size, $offset),
            'playlists' => $this->playlistUrls($size, $offset),
            'articles' => $this->articleUrls($size, $offset),
            'services' => $this->serviceUrls($size, $offset),
            'communities' => $this->communityUrls($size, $offset),
            'research' => $this->researchUrls($size, $offset),
            default => [],
        };
    }

    /**
     * How many URLs a part holds (the static pages count as one).
     */
    public function count(string $part): int
    {
        return match ($part) {
            'static' => count($this->staticUrls()),
            'users' => $this->personaQuery()->count(),
            'tracks' => $this->trackQuery()->count(),
            'playlists' => $this->playlistQuery()->count(),
            'articles' => $this->articleQuery()->count(),
            'services' => $this->serviceQuery()->count(),
            'communities' => Community::query()->where('is_private', false)->count(),
            'research' => $this->researchQuery()->count(),
            default => 0,
        };
    }

    /**
     * The fixed pages of the site.
     *
     * @return list<array{loc: string, lastmod: ?string}>
     */
    private function staticUrls(): array
    {
        $now = Carbon::now()->toAtomString();

        return [
            ['loc' => route('home'), 'lastmod' => $now],
            ['loc' => route('stream.index'), 'lastmod' => $now],
            ['loc' => route('albums.index'), 'lastmod' => $now],
            ['loc' => route('communities.discover'), 'lastmod' => $now],
            ['loc' => route('services.index'), 'lastmod' => $now],
            ['loc' => route('research.index'), 'lastmod' => $now],
            ['loc' => route('about'), 'lastmod' => $now],
            ['loc' => route('features.show'), 'lastmod' => $now],
            ['loc' => route('pricing.show'), 'lastmod' => $now],
            ['loc' => route('terms.show'), 'lastmod' => $now],
            ['loc' => route('policy.show'), 'lastmod' => $now],
            ['loc' => route('install.show'), 'lastmod' => $now],
        ];
    }

    /**
     * The public profiles.
     *
     * @return list<array{loc: string, lastmod: ?string}>
     */
    private function userUrls(int $limit, int $offset): array
    {
        // The public identities are the PERSONAS -- the accounts
        // behind them never appear on any public page, so they are
        // never in the sitemap either. A BLOCKED persona is not
        // public either: its profile page 404s for the crawler.
        $personas = $this->personaQuery()
            ->orderBy('id')
            ->skip($offset)
            ->take($limit)
            ->get();

        $urls = [];

        foreach ($personas as $persona) {
            $urls[] = [
                'loc' => route('persona.show', ['persona' => $persona->slug]),
                'lastmod' => $persona->updated_at?->toAtomString(),
            ];
        }

        return $urls;
    }

    /**
     * The public tracks.
     *
     * The `processed` global scope applies: a track whose waveform
     * is not ready yet is hidden from every feed, and its page is
     * a 404 for anybody but the owner.
     *
     * @return list<array{loc: string, lastmod: ?string}>
     */
    private function trackUrls(int $limit, int $offset): array
    {
        $tracks = $this->trackQuery()
            ->with('persona:id,slug')
            ->orderBy('id')
            ->skip($offset)
            ->take($limit)
            ->get();

        $urls = [];

        foreach ($tracks as $track) {
            $urls[] = [
                'loc' => route('tracks.show', [
                    'persona' => $track->persona->slug,
                    'track' => $track->slug,
                ]),
                'lastmod' => $track->updated_at?->toAtomString(),
            ];
        }

        return $urls;
    }

    /**
     * The public playlists.
     *
     * @return list<array{loc: string, lastmod: ?string}>
     */
    private function playlistUrls(int $limit, int $offset): array
    {
        $playlists = $this->playlistQuery()
            ->with('persona:id,slug')
            ->orderBy('id')
            ->skip($offset)
            ->take($limit)
            ->get();

        $urls = [];

        foreach ($playlists as $playlist) {
            $urls[] = [
                // An album has its own URL (`/p/{persona}/album/{slug}`)
                // -- the playlist URL 404s for an album.
                'loc' => route($playlist->isAlbum() ? 'albums.show' : 'playlists.show', [
                    'persona' => $playlist->persona->slug,
                    'playlist' => $playlist->slug,
                ]),
                'lastmod' => $playlist->updated_at?->toAtomString(),
            ];
        }

        return $urls;
    }

    /**
     * The public articles.
     *
     * @return list<array{loc: string, lastmod: ?string}>
     */
    private function articleUrls(int $limit, int $offset): array
    {
        $articles = $this->articleQuery()
            ->with('persona:id,slug')
            ->orderBy('id')
            ->skip($offset)
            ->take($limit)
            ->get();

        $urls = [];

        foreach ($articles as $article) {
            $urls[] = [
                'loc' => route('articles.show', [
                    'persona' => $article->persona->slug,
                    'article' => $article->slug,
                ]),
                'lastmod' => $article->updated_at?->toAtomString(),
            ];
        }

        return $urls;
    }

    /**
     * The public services.
     *
     * @return list<array{loc: string, lastmod: ?string}>
     */
    private function serviceUrls(int $limit, int $offset): array
    {
        $services = $this->serviceQuery()
            ->with('persona:id,slug')
            ->orderBy('id')
            ->skip($offset)
            ->take($limit)
            ->get();

        $urls = [];

        foreach ($services as $service) {
            $urls[] = [
                'loc' => route('services.show', [
                    'persona' => $service->persona->slug,
                    'service' => $service->slug,
                ]),
                'lastmod' => $service->updated_at?->toAtomString(),
            ];
        }

        return $urls;
    }

    /**
     * The published research articles.
     *
     * ONLY the published ones: an unpublished manuscript is a
     * 404 for everybody but its author and the editors, so
     * listing it would leak the existence of a page that does
     * not exist for the crawler.
     *
     * @return list<array{loc: string, lastmod: ?string}>
     */
    private function researchUrls(int $limit, int $offset): array
    {
        $articles = $this->researchQuery()
            ->orderBy('id')
            ->skip($offset)
            ->take($limit)
            ->get();

        $urls = [];

        foreach ($articles as $article) {
            $urls[] = [
                'loc' => route('research.show', ['manuscript' => $article->slug]),
                'lastmod' => $article->updated_at?->toAtomString(),
            ];
        }

        return $urls;
    }

    /**
     * The public communities.
     *
     * @return list<array{loc: string, lastmod: ?string}>
     */
    private function communityUrls(int $limit, int $offset): array
    {
        $communities = Community::query()
            ->where('is_private', false)
            ->orderBy('id')
            ->skip($offset)
            ->take($limit)
            ->get();

        $urls = [];

        foreach ($communities as $community) {
            $urls[] = [
                'loc' => route('communities.show', ['community' => $community->slug]),
                'lastmod' => $community->updated_at?->toAtomString(),
            ];
        }

        return $urls;
    }

    /**
     * The query the public tracks are read from.
     *
     * @return Builder<Track>
     */
    private function trackQuery(): Builder
    {
        // The `persona_not_blocked` global scope applies: a blocked
        // persona's tracks are hidden from every feed, the sitemap
        // included.
        return Track::query()->where('is_public', true);
    }

    /**
     * Only UNBLOCKED personas are listed -- their profile page is
     * the only URL the sitemap hands out for them, and a blocked
     * persona's page 404s for everybody but its managers.
     */
    /**
     * @return Builder<Persona>
     */
    private function personaQuery(): Builder
    {
        return Persona::query()->whereNull('blocked_at');
    }

    /**
     * Only playlists of UNBLOCKED personas -- the playlist page
     * 404s for a blocked persona's rows.
     */
    /**
     * @return Builder<Playlist>
     */
    private function playlistQuery(): Builder
    {
        return Playlist::query()
            ->where('is_public', true)
            ->whereHas('persona', fn (Builder $query) => $query->whereNull('blocked_at'));
    }

    /**
     * Only articles of UNBLOCKED personas -- the article page
     * 404s for a blocked persona's rows.
     */
    /**
     * @return Builder<Article>
     */
    private function articleQuery(): Builder
    {
        return Article::query()
            ->public()
            ->whereHas('persona', fn (Builder $query) => $query->whereNull('blocked_at'));
    }

    /**
     * Only services of UNBLOCKED personas -- the service page
     * 404s for a blocked persona's rows, like the articles.
     *
     * @return Builder<Service>
     */
    private function serviceQuery(): Builder
    {
        return Service::query()
            ->public()
            ->whereHas('persona', fn (Builder $query) => $query->whereNull('blocked_at'));
    }

    /**
     * Only the PUBLISHED research articles.
     *
     * @return Builder<ResearchManuscript>
     */
    private function researchQuery(): Builder
    {
        return ResearchManuscript::query()->published();
    }

    /**
     * Wrap the body of a sitemap document.
     */
    private function document(string $root, string $body): string
    {
        return '<?xml version="1.0" encoding="UTF-8"?>'."\n"
            .'<'.$root.' xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n"
            .$body
            .'</'.$root.'>'."\n";
    }

    /**
     * Escape a value for XML.
     */
    private static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
