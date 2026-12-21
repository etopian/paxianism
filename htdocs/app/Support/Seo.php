<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\PersonaType;
use App\Models\Article;
use App\Models\Community;
use App\Models\Persona;
use App\Models\Playlist;
use App\Models\ResearchManuscript;
use App\Models\Service;
use App\Models\Track;
use Illuminate\Support\Str;

/**
 * The SEO metadata of the public pages.
 *
 * The content types are the ones the sitemap lists (see
 * `App\Support\Sitemap`): the static pages, the personas, the
 * tracks, the playlists (and the albums), the articles and the
 * communities. Every one of them gets a title, a description, a
 * canonical URL, an Open Graph / Twitter card and a structured
 * data block.
 *
 * The metadata is BUILT on the server and rendered into the
 * `<head>`: a crawler does not run JavaScript, so metadata that
 * only appears in the browser is metadata nobody reads.
 *
 * The LYRICS of a track are part of its metadata: an excerpt goes
 * into the description (so the search result can show a line of
 * the song) and the full text goes into the structured data, where
 * the search engines expect it (`lyrics` on a `MusicRecording`).
 * The lyrics are public anyway -- the track page shows them to
 * everybody -- so this leaks nothing that is not on the page
 * already.
 */
final class Seo
{
    /**
     * The tagline of the platform. It is the headline of the
     * About page and the description of the pages that have no
     * content of their own.
     */
    public const TAGLINE = 'Music with a conscience. Culture with a purpose.';

    /**
     * The metadata of a TRACK page.
     *
     * @return array{title: string, description: string, canonical: string, image: ?string, type: string, robots: string, jsonld: ?array<string, mixed>}
     */
    public static function forTrack(Track $track): array
    {
        $artist = $track->displayArtist();

        $canonical = self::absolute(route('tracks.show', [
            'persona' => $track->persona->slug,
            'track' => $track->slug,
        ]));

        $lyrics = $track->lyrics !== null ? trim($track->lyrics) : '';

        $description = self::join([
            self::excerpt($track->description, 160),
            $lyrics !== ''
                ? (string) __('Lyrics: :lyrics', ['lyrics' => self::excerpt($lyrics, 220)])
                : null,
        ]) ?: self::siteDescription();

        $cover = self::publicImage($track->cover_image_path);

        // The Open Graph card needs SOMETHING: without a cover of
        // its own the track falls back to the artist's face.
        $image = $cover ?? self::publicImage($track->persona->avatar_path);

        $jsonld = self::clean([
            '@context' => 'https://schema.org',
            '@type' => 'MusicRecording',
            '@id' => $canonical,
            'name' => $track->title,
            'url' => $canonical,
            'description' => $track->description,
            'image' => $cover,
            'duration' => self::isoDuration($track->duration_ms),
            'genre' => $track->primaryGenre?->name,
            'datePublished' => $track->created_at?->toAtomString(),
            'byArtist' => [
                '@type' => 'MusicGroup',
                '@id' => self::artistId($track->persona),
                'name' => $artist,
                'url' => self::absolute(route('persona.show', ['persona' => $track->persona->slug])),
            ],
            // The full lyrics -- the search engines show them
            // under the track.
            'lyrics' => $lyrics !== '' ? $lyrics : null,
            'interactionStatistic' => self::interactionStatistics([
                ['https://schema.org/LikeAction', $track->likes_count],
                ['https://schema.org/ListenAction', $track->plays_count],
                ['https://schema.org/CommentAction', $track->comments_count],
                ['https://schema.org/ShareAction', $track->reposts_count],
            ]),
        ]);

        return [
            'title' => self::pageTitle($track->title.' by '.$artist),
            'description' => $description,
            'canonical' => $canonical,
            'image' => $image,
            'type' => 'music.song',
            // A private track (and a track whose waveform is not
            // ready yet) is a page only its owner can open -- it
            // must not be indexed.
            'robots' => $track->is_public && $track->isProcessed()
                ? 'index, follow'
                : 'noindex, follow',
            'jsonld' => $jsonld,
        ];
    }

    /**
     * The metadata of a PERSONA page (the public profile).
     *
     * @return array{title: string, description: string, canonical: string, image: ?string, type: string, robots: string, jsonld: ?array<string, mixed>}
     */
    public static function forPersona(Persona $persona): array
    {
        $canonical = self::absolute(route('persona.show', ['persona' => $persona->slug]));

        // The Open Graph card wants a WIDE image, so the banner
        // comes first; the structured data wants the face, so the
        // avatar does.
        $image = self::publicImage($persona->banner_path)
            ?? self::publicImage($persona->avatar_path);

        $portrait = self::publicImage($persona->avatar_path)
            ?? self::publicImage($persona->banner_path);

        $description = self::join([
            self::excerpt(self::plainFromMarkdown($persona->bio), 200),
            __(':tracks tracks · :followers followers', [
                'tracks' => $persona->tracks_count,
                'followers' => $persona->followers_count,
            ]),
        ]) ?: self::siteDescription();

        $jsonld = self::clean([
            '@context' => 'https://schema.org',
            '@type' => 'ProfilePage',
            '@id' => $canonical,
            'url' => $canonical,
            'name' => $persona->name,
            'dateCreated' => $persona->created_at?->toAtomString(),
            'mainEntity' => [
                '@type' => self::personaEntityType($persona),
                '@id' => self::artistId($persona),
                'name' => $persona->name,
                'url' => $canonical,
                'description' => self::plainFromMarkdown($persona->bio),
                'image' => $portrait,
            ],
            'interactionStatistic' => self::interactionStatistics([
                ['https://schema.org/FollowAction', $persona->followers_count],
            ]),
        ]);

        return [
            'title' => self::pageTitle($persona->name),
            'description' => $description,
            'canonical' => $canonical,
            'image' => $image,
            'type' => 'profile',
            // A BLOCKED persona is invisible to the public, so its
            // profile must not be indexed.
            'robots' => $persona->blocked_at === null ? 'index, follow' : 'noindex, follow',
            'jsonld' => $jsonld,
        ];
    }

    /**
     * The metadata of a PLAYLIST page (an album is a playlist row
     * with a flag -- it gets its own wording and its own
     * structured data type).
     *
     * @return array{title: string, description: string, canonical: string, image: ?string, type: string, robots: string, jsonld: ?array<string, mixed>}
     */
    public static function forPlaylist(Playlist $playlist): array
    {
        $isAlbum = $playlist->isAlbum();

        $canonical = self::absolute(route($isAlbum ? 'albums.show' : 'playlists.show', [
            'persona' => $playlist->persona->slug,
            'playlist' => $playlist->slug,
        ]));

        $image = self::publicImage($playlist->banner_path);

        $owner = $playlist->persona->name;

        $description = self::join([
            self::excerpt($playlist->description, 200),
            $isAlbum
                ? __('An album by :owner · :count tracks', ['owner' => $owner, 'count' => $playlist->tracks_count])
                : __('A playlist by :owner · :count tracks', ['owner' => $owner, 'count' => $playlist->tracks_count]),
        ]) ?: self::siteDescription();

        $jsonld = self::clean([
            '@context' => 'https://schema.org',
            '@type' => $isAlbum ? 'MusicAlbum' : 'MusicPlaylist',
            '@id' => $canonical,
            'name' => $playlist->title,
            'url' => $canonical,
            'description' => $playlist->description,
            'image' => $image,
            'numTracks' => $playlist->tracks_count,
            'datePublished' => $playlist->created_at?->toAtomString(),
            'byArtist' => [
                '@type' => 'MusicGroup',
                'name' => $owner,
                'url' => self::absolute(route('persona.show', ['persona' => $playlist->persona->slug])),
            ],
            // The tracklist -- the search engines show it. It is
            // capped: a playlist with 500 tracks would make a
            // very long structured data block.
            'track' => self::playlistTracks($playlist),
        ]);

        return [
            'title' => self::pageTitle($playlist->title.' ('.($isAlbum ? __('Album') : __('Playlist')).') by '.$owner),
            'description' => $description,
            'canonical' => $canonical,
            'image' => $image,
            'type' => 'music.playlist',
            'robots' => $playlist->is_public ? 'index, follow' : 'noindex, follow',
            'jsonld' => $jsonld,
        ];
    }

    /**
     * The metadata of an ARTICLE page.
     *
     * @return array{title: string, description: string, canonical: string, image: ?string, type: string, robots: string, jsonld: ?array<string, mixed>}
     */
    public static function forArticle(Article $article): array
    {
        $canonical = self::absolute(route('articles.show', [
            'persona' => $article->persona->slug,
            'article' => $article->slug,
        ]));

        $image = self::publicImage($article->cover_image_path);

        $description = $article->excerpt(200) ?: self::siteDescription();

        $jsonld = self::clean([
            '@context' => 'https://schema.org',
            '@type' => 'Article',
            '@id' => $canonical,
            'headline' => $article->title,
            'description' => $description,
            'image' => $image,
            'url' => $canonical,
            'mainEntityOfPage' => [
                '@type' => 'WebPage',
                '@id' => $canonical,
            ],
            'datePublished' => $article->created_at?->toAtomString(),
            'dateModified' => $article->updated_at?->toAtomString(),
            'author' => [
                '@type' => 'Person',
                '@id' => self::artistId($article->persona),
                'name' => $article->persona->name,
                'url' => self::absolute(route('persona.show', ['persona' => $article->persona->slug])),
            ],
            'publisher' => [
                '@type' => 'Organization',
                'name' => (string) config('app.name', 'Paxianism'),
                'url' => self::absolute('/'),
            ],
            // The platform is free to read.
            'isAccessibleForFree' => true,
            'wordCount' => self::wordCount($article->body_markdown),
            'interactionStatistic' => self::interactionStatistics([
                ['https://schema.org/CommentAction', $article->comments_count],
                ['https://schema.org/ShareAction', $article->reposts_count],
            ]),
        ]);

        return [
            'title' => self::pageTitle((string) $article->title),
            'description' => $description,
            'canonical' => $canonical,
            'image' => $image,
            'type' => 'article',
            'robots' => $article->is_public ? 'index, follow' : 'noindex, follow',
            'jsonld' => $jsonld,
        ];
    }

    /**
     * The metadata of a RESEARCH ARTICLE.
     *
     * A published article is a scholarly work, so its metadata is
     * the scholarly kind: the `citation_*` tags that Google
     * Scholar reads, the `dc.*` (Dublin Core) tags that the
     * harvestERS read, and the `ScholarlyArticle` structured data
     * that describes the work itself.
     *
     * The `citations` key holds the extra meta tags as
     * `['name' => ..., 'content' => ...]` pairs; the
     * `seo-meta` component renders them. They are rendered on the
     * SERVER: a crawler does not run JavaScript, so metadata that
     * only appears in the browser is metadata nobody reads.
     *
     * @return array{title: string, description: string, canonical: string, image: ?string, type: string, robots: string, jsonld: ?array<string, mixed>, citations: list<array{name: string, content: string}>}
     */
    public static function forResearchArticle(ResearchManuscript $manuscript): array
    {
        $canonical = self::absolute(route('research.show', ['manuscript' => $manuscript->slug]));

        $authors = $manuscript->authorNames();

        $description = self::excerpt($manuscript->abstract, 300) ?: self::siteDescription();

        $journalName = (string) config('research.journal.name', 'Iqra Open Research');

        $jsonld = self::clean([
            '@context' => 'https://schema.org',
            '@type' => 'ScholarlyArticle',
            '@id' => $canonical,
            'headline' => $manuscript->title,
            'name' => $manuscript->title,
            'description' => $description,
            'url' => $canonical,
            'datePublished' => $manuscript->published_at?->toAtomString(),
            'dateModified' => $manuscript->updated_at?->toAtomString(),
            'author' => array_map(
                static fn (string $name): array => [
                    '@type' => 'Person',
                    'name' => $name,
                ],
                $authors,
            ),
            'publisher' => [
                '@type' => 'Organization',
                'name' => (string) config('research.journal.publisher', config('app.name', 'Paxianism')),
                'url' => self::absolute('/'),
            ],
            // The journal the article was published in.
            'isPartOf' => [
                '@type' => 'Periodical',
                'name' => $journalName,
                'issn' => (string) config('research.journal.issn', ''),
            ],
            'identifier' => $manuscript->doi,
            'keywords' => $manuscript->keywords,
            'genre' => $manuscript->discipline,
            // The article is free for the world to read.
            'isAccessibleForFree' => true,
            'license' => (string) config('research.journal.license.url', ''),
            'wordCount' => self::wordCount($manuscript->body_markdown),
        ]);

        return [
            'title' => self::pageTitle($manuscript->title.' | '.$journalName),
            'description' => $description,
            'canonical' => $canonical,
            'image' => null,
            'type' => 'article',
            'robots' => $manuscript->isPublished() ? 'index, follow' : 'noindex, follow',
            'jsonld' => $jsonld,
            'citations' => self::researchCitationTags($manuscript, $authors),
        ];
    }

    /**
     * The Google Scholar and Highwire Press meta tags of a
     * research article.
     *
     * The two sets overlap -- Highwire's tags ARE the
     * `citation_*` family -- so they are built once and emitted
     * once. The `dc.*` (Dublin Core) tags are added for the
     * harvestERS that read them.
     *
     * @param  list<string>  $authors
     * @return list<array{name: string, content: string}>
     */
    private static function researchCitationTags(ResearchManuscript $manuscript, array $authors): array
    {
        $tags = [
            ['name' => 'citation_title', 'content' => $manuscript->title],
            ['name' => 'citation_journal_title', 'content' => (string) config('research.journal.name', 'Iqra Open Research')],
            ['name' => 'citation_publication_date', 'content' => $manuscript->published_at?->toDateString() ?? ''],
            ['name' => 'citation_date', 'content' => $manuscript->published_at?->toDateString() ?? ''],
            ['name' => 'citation_doi', 'content' => (string) $manuscript->doi],
            ['name' => 'citation_abstract_html_url', 'content' => route('research.show', ['manuscript' => $manuscript->slug])],
            ['name' => 'citation_fulltext_html_url', 'content' => route('research.show', ['manuscript' => $manuscript->slug])],
            ['name' => 'citation_publisher', 'content' => (string) config('research.journal.publisher', config('app.name', 'Paxianism'))],
            ['name' => 'citation_license', 'content' => (string) config('research.journal.license.url', '')],
            ['name' => 'citation_language', 'content' => 'en'],
            ['name' => 'citation_issn', 'content' => (string) config('research.journal.issn', '')],
            ['name' => 'dc.title', 'content' => $manuscript->title],
            ['name' => 'dc.creator', 'content' => implode('; ', $authors)],
            ['name' => 'dc.publisher', 'content' => (string) config('research.journal.publisher', config('app.name', 'Paxianism'))],
            ['name' => 'dc.date', 'content' => $manuscript->published_at?->toDateString() ?? ''],
            ['name' => 'dc.description', 'content' => self::excerpt($manuscript->abstract, 500) ?? ''],
            ['name' => 'dc.identifier', 'content' => (string) $manuscript->doi],
            ['name' => 'dc.rights', 'content' => (string) config('research.journal.license.url', '')],
        ];

        // Every author gets its own `citation_author` tag -- the
        // convention the indexes expect.
        foreach ($authors as $author) {
            $tags[] = ['name' => 'citation_author', 'content' => $author];
        }

        foreach ($manuscript->keywords ?? [] as $keyword) {
            $tags[] = ['name' => 'citation_keywords', 'content' => $keyword];
        }

        if ($manuscript->published_at !== null) {
            $tags[] = ['name' => 'citation_online_date', 'content' => $manuscript->published_at->toDateString()];
        }

        // A tag with an empty value carries no information -- the
        // indexes read a missing tag as "not given".
        return array_values(array_filter(
            $tags,
            static fn (array $tag): bool => trim((string) $tag['content']) !== '',
        ));
    }

    /**
     * The metadata of a SERVICE page.
     *
     * The structured data is a schema.org
     * `Service` whose provider is the persona
     * (the same `@id` the persona carries on
     * every page, so the engines see ONE
     * provider).
     *
     * @return array{title: string, description: string, canonical: string, image: ?string, type: string, robots: string, jsonld: ?array<string, mixed>}
     */
    public static function forService(Service $service): array
    {
        $canonical = self::absolute(route('services.show', [
            'persona' => $service->persona->slug,
            'service' => $service->slug,
        ]));

        $image = self::publicImage($service->persona->avatar_path);

        $description = $service->excerpt(200) ?: self::siteDescription();

        $jsonld = self::clean([
            '@context' => 'https://schema.org',
            '@type' => 'Service',
            '@id' => $canonical,
            'name' => $service->title,
            'description' => $description,
            'url' => $canonical,
            'serviceType' => $service->title,
            'provider' => [
                '@type' => self::personaEntityType($service->persona),
                '@id' => self::artistId($service->persona),
                'name' => $service->persona->name,
                'url' => self::absolute(route('persona.show', ['persona' => $service->persona->slug])),
            ],
            'datePublished' => $service->created_at?->toAtomString(),
            'dateModified' => $service->updated_at?->toAtomString(),
            // The service description is free to read.
            'isAccessibleForFree' => true,
        ]);

        return [
            'title' => self::pageTitle($service->title.' by '.$service->persona->name),
            'description' => $description,
            'canonical' => $canonical,
            'image' => $image,
            'type' => 'website',
            'robots' => $service->is_public ? 'index, follow' : 'noindex, follow',
            'jsonld' => $jsonld,
        ];
    }

    /**
     * The metadata of a COMMUNITY page.
     *
     * @return array{title: string, description: string, canonical: string, image: ?string, type: string, robots: string, jsonld: ?array<string, mixed>}
     */
    public static function forCommunity(Community $community): array
    {
        $canonical = self::absolute(route('communities.show', ['community' => $community->slug]));

        // The banner is the wide image (the Open Graph card), the
        // avatar is the face (the structured data).
        $image = self::publicImage($community->banner_path)
            ?? self::publicImage($community->avatar_path);

        $portrait = self::publicImage($community->avatar_path)
            ?? self::publicImage($community->banner_path);

        $description = self::join([
            self::excerpt($community->description, 200),
            __(':count members', ['count' => $community->subscribers_count]),
        ]) ?: self::siteDescription();

        $jsonld = self::clean([
            '@context' => 'https://schema.org',
            '@type' => 'DiscussionForumPosting',
            '@id' => $canonical,
            'name' => $community->name,
            'url' => $canonical,
            'description' => $community->description,
            'image' => $portrait,
            'datePublished' => $community->created_at?->toAtomString(),
            'author' => [
                '@type' => 'Organization',
                'name' => $community->name,
                'url' => $canonical,
            ],
        ]);

        return [
            'title' => self::pageTitle($community->name),
            'description' => $description,
            'canonical' => $canonical,
            'image' => $image,
            'type' => 'website',
            'robots' => $community->is_private ? 'noindex, follow' : 'index, follow',
            'jsonld' => $jsonld,
        ];
    }

    /**
     * The metadata of one of the FIXED pages (the front page,
     * the About page, the legal pages, the install guide, the
     * communities directory).
     *
     * @return array{title: string, description: string, canonical: string, image: ?string, type: string, robots: string, jsonld: ?array<string, mixed>}
     */
    public static function forStaticPage(string $title, string $description, string $canonicalPath): array
    {
        $canonical = self::absolute($canonicalPath);

        $jsonld = self::clean([
            '@context' => 'https://schema.org',
            '@type' => 'WebPage',
            '@id' => $canonical,
            'name' => $title,
            'description' => $description,
            'url' => $canonical,
        ]);

        return [
            'title' => self::pageTitle($title),
            'description' => $description,
            'canonical' => $canonical,
            'image' => null,
            'type' => 'website',
            'robots' => 'index, follow',
            'jsonld' => $jsonld,
        ];
    }

    /**
     * The metadata of the FRONT PAGE.
     *
     * @return array{title: string, description: string, canonical: string, image: ?string, type: string, robots: string, jsonld: ?array<string, mixed>}
     */
    public static function forHomePage(string $canonicalPath): array
    {
        $canonical = self::absolute($canonicalPath);

        $jsonld = [
            '@context' => 'https://schema.org',
            '@type' => 'WebSite',
            '@id' => self::absolute('/').'#website',
            'name' => (string) config('app.name', 'Paxianism'),
            'url' => $canonical,
            'description' => self::siteDescription(),
            'potentialAction' => [
                '@type' => 'SearchAction',
                'target' => [
                    '@type' => 'EntryPoint',
                    'urlTemplate' => self::absolute('/search?q={search_term_string}'),
                ],
                'query-input' => 'required name=search_term_string',
            ],
        ];

        return [
            'title' => (string) config('app.name', 'Paxianism').' — '.self::TAGLINE,
            'description' => self::siteDescription(),
            'canonical' => $canonical,
            'image' => null,
            'type' => 'website',
            'robots' => 'index, follow',
            'jsonld' => $jsonld,
        ];
    }

    /**
     * The structured data of the tracks of a playlist.
     *
     * @return list<array<string, mixed>>
     */
    private static function playlistTracks(Playlist $playlist): array
    {
        $tracks = $playlist->tracks()->with('persona:id,name,slug')->limit(50)->get();

        $items = [];

        foreach ($tracks as $track) {
            $items[] = self::clean([
                '@type' => 'MusicRecording',
                'name' => $track->title,
                'url' => self::absolute(route('tracks.show', [
                    'persona' => $track->persona->slug,
                    'track' => $track->slug,
                ])),
                'duration' => self::isoDuration($track->duration_ms),
                'byArtist' => [
                    '@type' => 'MusicGroup',
                    'name' => $track->displayArtist(),
                ],
            ]);
        }

        return $items;
    }

    /**
     * The structured data type of a persona.
     *
     * An artist, a band, a producer, a label and a collective are
     * all `MusicGroup`; anybody else is a `Person`.
     */
    private static function personaEntityType(Persona $persona): string
    {
        return match ($persona->type) {
            PersonaType::Artist, PersonaType::Band, PersonaType::Producer, PersonaType::Label, PersonaType::Collective => 'MusicGroup',
            default => 'Person',
        };
    }

    /**
     * The description the pages without content of their own get.
     */
    private static function siteDescription(): string
    {
        return __(':site — :tagline A community for music with a conscience: artists publish, listeners discover, and nobody is ranked by an algorithm.', [
            'site' => (string) config('app.name', 'Paxianism'),
            'tagline' => self::TAGLINE,
        ]);
    }

    /**
     * The title of the page, with the name of the site behind it.
     */
    private static function pageTitle(string $title): string
    {
        return $title.' | '.(string) config('app.name', 'Paxianism');
    }

    /**
     * An ABSOLUTE url. The Open Graph tags and the structured
     * data need one -- a relative path means nothing to a crawler
     * that fetched the page from another host.
     */
    private static function absolute(string $path): string
    {
        return url()->to($path);
    }

    /**
     * The absolute url of a file on the public disk, or null when
     * there is none.
     */
    private static function publicImage(?string $path): ?string
    {
        if ($path === null || trim($path) === '') {
            return null;
        }

        $url = StorageUrl::public($path);

        return $url === '' ? null : self::absolute($url);
    }

    /**
     * The PLAIN text of a markdown document, for the
     * metadata fields. The persona bio is markdown
     * (rendered as HTML on the page), but a meta
     * description or a JSON-LD `description` must not
     * carry the syntax -- `**bold**` reads as
     * punctuation there. Renders through the sanctioned
     * renderer and strips the tags (raw HTML inside the
     * markdown comes out escaped / stripped with the
     * rest).
     */
    private static function plainFromMarkdown(?string $markdown): ?string
    {
        if ($markdown === null || trim($markdown) === '') {
            return null;
        }

        $plain = trim((string) strip_tags(app(MarkdownRenderer::class)->render($markdown)));

        return $plain === '' ? null : $plain;
    }

    /**
     * A short, single-line excerpt of a text.
     */
    private static function excerpt(?string $text, int $limit): ?string
    {
        if ($text === null) {
            return null;
        }

        $clean = trim((string) preg_replace('/\s+/u', ' ', $text));

        if ($clean === '') {
            return null;
        }

        return Str::limit($clean, $limit);
    }

    /**
     * The identifier of a persona in the structured data.
     *
     * It is the SAME identifier on every page the persona is on
     * (the profile, its tracks, its playlists, its articles), so
     * the search engines see ONE artist and not a dozen of them.
     */
    private static function artistId(Persona $persona): string
    {
        return self::absolute(route('persona.show', ['persona' => $persona->slug])).'#persona';
    }

    /**
     * The interaction counters of a structured data block.
     *
     * The shape schema.org expects:
     * `[{"@type":"InteractionCounter","interactionType":"...","userInteractionCount":12}]`
     *
     * A counter of zero is left out: an empty counter tells the
     * search engine nothing.
     *
     * @param  list<array{0: string, 1: int}>  $counters
     * @return list<array<string, mixed>>
     */
    private static function interactionStatistics(array $counters): array
    {
        $statistics = [];

        foreach ($counters as [$type, $count]) {
            if ($count <= 0) {
                continue;
            }

            $statistics[] = [
                '@type' => 'InteractionCounter',
                'interactionType' => $type,
                'userInteractionCount' => $count,
            ];
        }

        return $statistics;
    }

    /**
     * The number of words of a body.
     */
    private static function wordCount(?string $body): ?int
    {
        if ($body === null || trim($body) === '') {
            return null;
        }

        $words = preg_split('/\s+/', trim($body), -1, PREG_SPLIT_NO_EMPTY);

        return $words === false ? null : count($words);
    }

    /**
     * The pieces of a description, joined into one sentence.
     *
     * @param  list<?string>  $parts
     */
    private static function join(array $parts): string
    {
        $kept = array_values(array_filter(
            $parts,
            fn (?string $part): bool => $part !== null && trim($part) !== '',
        ));

        return trim(implode(' ', $kept));
    }

    /**
     * Drop the empty values of a structured data block.
     *
     * A `null` or an empty string is not a valid value for a
     * schema.org property, so those keys are left out entirely
     * (the search engines read a missing property as "not
     * given", a `null` as a broken block).
     *
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private static function clean(array $values): array
    {
        $clean = [];

        foreach ($values as $key => $value) {
            if ($value === null || $value === '') {
                continue;
            }

            if (is_array($value) && $value === []) {
                continue;
            }

            $clean[$key] = $value;
        }

        return $clean;
    }

    /**
     * A duration in the ISO 8601 shape the structured data wants
     * ("PT3M20S").
     */
    private static function isoDuration(?int $milliseconds): ?string
    {
        if ($milliseconds === null || $milliseconds <= 0) {
            return null;
        }

        $seconds = intdiv($milliseconds, 1000);

        $hours = intdiv($seconds, 3600);
        $minutes = intdiv($seconds % 3600, 60);
        $rest = $seconds % 60;

        return sprintf(
            'PT%s%s%s',
            $hours > 0 ? $hours.'H' : '',
            $minutes > 0 ? $minutes.'M' : '',
            $rest > 0 ? $rest.'S' : '',
        );
    }
}
