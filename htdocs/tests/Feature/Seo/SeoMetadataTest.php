<?php

declare(strict_types=1);

namespace Tests\Feature\Seo;

use App\Models\Article;
use App\Models\Community;
use App\Models\Persona;
use App\Models\Playlist;
use App\Models\Track;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\PersonaTest;
use Tests\TestCase;

/**
 * The SEO metadata of the public pages.
 *
 * The content types are the ones the sitemap lists, so the tests
 * walk them one by one: the track page, the profile, the playlist
 * (and the album), the article, the community and the fixed
 * pages.
 */
class SeoMetadataTest extends TestCase
{
    use RefreshDatabase;

    /**
     * The JSON-LD block of a page, decoded.
     *
     * @return array<string, mixed>
     */
    private function jsonLd(string $html): array
    {
        $this->assertMatchesRegularExpression(
            '/<script type="application\/ld\+json">(.*?)<\/script>/s',
            $html,
            'the page carries no structured data'
        );

        preg_match('/<script type="application\/ld\+json">(.*?)<\/script>/s', $html, $matches);

        $decoded = json_decode(html_entity_decode($matches[1], ENT_QUOTES | ENT_HTML5), true);

        $this->assertIsArray($decoded, 'the structured data is not valid JSON');

        return $decoded;
    }

    public function test_a_markdown_persona_bio_is_stripped_in_the_metadata(): void
    {
        // The persona bio is MARKDOWN on the page, but the
        // meta description and the JSON-LD `description` are
        // plain-text fields -- the syntax must not leak into
        // them (`**bold**` reads as punctuation there).
        $owner = User::factory()->create();
        $persona = PersonaTest::personaOf($owner);
        $persona->forceFill(['bio' => 'Bold **welcome** and a [link](https://example.com).'])->save();

        $html = $this->get(route('persona.show', ['persona' => $persona->slug]))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString(
            '<meta name="description" content="Bold welcome and a link',
            $html,
        );
        $this->assertStringNotContainsString('**welcome**', $html);

        $jsonld = $this->jsonLd($html);
        $entity = $jsonld['mainEntity'] ?? [];
        $this->assertSame('Bold welcome and a link.', $entity['description'] ?? null);
    }

    public function test_the_track_page_carries_its_metadata(): void
    {
        $owner = User::factory()->create();
        $persona = PersonaTest::personaOf($owner);

        $track = Track::factory()->for($persona)->create([
            'title' => 'Midnight Drive',
            'description' => 'A slow drive through a city that never sleeps.',
            'duration_ms' => 200000,
            'waveform_path' => 'tracks/midnight.peaks.json',
            'is_public' => true,
        ]);

        $response = $this->get(route('tracks.show', ['persona' => $persona->slug, 'track' => $track->slug]));

        $response->assertOk();

        $html = $response->getContent();

        $this->assertStringContainsString('<title>', $html);
        $this->assertStringContainsString('Midnight Drive', $html);

        // The description.
        $this->assertStringContainsString(
            '<meta name="description" content="A slow drive through a city that never sleeps.">',
            $html
        );

        // The canonical url.
        $this->assertStringContainsString(
            '<link rel="canonical" href="'.route('tracks.show', ['persona' => $persona->slug, 'track' => $track->slug]).'">',
            $html
        );

        // The Open Graph card.
        $this->assertStringContainsString('<meta property="og:type" content="music.song">', $html);
        // The name is escaped in the attribute -- a persona whose
        // name carries an apostrophe ("O'Connell") would
        // otherwise fail this assertion on some runs only.
        $this->assertStringContainsString('<meta property="og:title" content="Midnight Drive by '.e($persona->name), $html);
        $this->assertStringContainsString('<meta name="robots" content="index, follow">', $html);

        // The structured data.
        $jsonld = $this->jsonLd($html);

        $this->assertSame('MusicRecording', $jsonld['@type']);
        $this->assertSame('Midnight Drive', $jsonld['name']);
        $this->assertSame('PT3M20S', $jsonld['duration']);
        $this->assertSame($persona->name, $jsonld['byArtist']['name']);
    }

    public function test_the_structured_data_carries_the_interaction_counters(): void
    {
        $owner = User::factory()->create();
        $persona = PersonaTest::personaOf($owner);

        $track = Track::factory()->for($persona)->create([
            'waveform_path' => 'tracks/midnight.peaks.json',
            'likes_count' => 12,
            'plays_count' => 340,
            'comments_count' => 0,
        ]);

        $html = $this->get(route('tracks.show', ['persona' => $persona->slug, 'track' => $track->slug]))
            ->assertOk()
            ->getContent();

        $counters = collect($this->jsonLd($html)['interactionStatistic'])->keyBy('interactionType');

        $this->assertSame(12, $counters['https://schema.org/LikeAction']['userInteractionCount']);
        $this->assertSame(340, $counters['https://schema.org/ListenAction']['userInteractionCount']);

        // A counter of zero is left out -- it tells the search
        // engine nothing.
        $this->assertArrayNotHasKey('https://schema.org/CommentAction', $counters->all());
    }

    public function test_the_article_page_counts_its_words(): void
    {
        $owner = User::factory()->create();
        $persona = PersonaTest::personaOf($owner);

        $article = Article::factory()->for($persona)->create([
            'title' => 'On the Ethics of Streaming',
            'body_markdown' => 'One two three four five.',
            'is_public' => true,
        ]);

        $html = $this->get(route('articles.show', [
            'persona' => $persona->slug,
            'article' => $article->slug,
        ]))->assertOk()->getContent();

        $jsonld = $this->jsonLd($html);

        $this->assertSame(5, $jsonld['wordCount']);
        $this->assertTrue($jsonld['isAccessibleForFree']);
    }

    public function test_the_artist_is_one_entity_across_the_pages(): void
    {
        $owner = User::factory()->create();
        $persona = PersonaTest::personaOf($owner);

        $track = Track::factory()->for($persona)->create([
            'waveform_path' => 'tracks/midnight.peaks.json',
            'is_public' => true,
        ]);

        $artistId = route('persona.show', ['persona' => $persona->slug]).'#persona';

        $trackJsonld = $this->jsonLd(
            $this->get(route('tracks.show', ['persona' => $persona->slug, 'track' => $track->slug]))
                ->assertOk()
                ->getContent()
        );

        $profileJsonld = $this->jsonLd(
            $this->get(route('persona.show', ['persona' => $persona->slug]))
                ->assertOk()
                ->getContent()
        );

        // The track points at the artist...
        $this->assertSame($artistId, $trackJsonld['byArtist']['@id']);

        // ... and the profile IS that artist.
        $this->assertSame($artistId, $profileJsonld['mainEntity']['@id']);
    }

    public function test_the_track_page_publishes_the_lyrics(): void
    {
        $owner = User::factory()->create();
        $persona = PersonaTest::personaOf($owner);

        $track = Track::factory()->for($persona)->create([
            'title' => 'Midnight Drive',
            'lyrics' => "First line of the song\nSecond line of the song",
            'waveform_path' => 'tracks/midnight.peaks.json',
        ]);

        $html = $this->get(route('tracks.show', ['persona' => $persona->slug, 'track' => $track->slug]))
            ->assertOk()
            ->getContent();

        // The lyrics are part of the description.
        $this->assertStringContainsString('Lyrics: First line of the song', $html);

        // ... and of the structured data, in full.
        $jsonld = $this->jsonLd($html);

        $this->assertSame("First line of the song\nSecond line of the song", $jsonld['lyrics']);
    }

    public function test_a_track_without_lyrics_has_no_lyrics_in_its_metadata(): void
    {
        $owner = User::factory()->create();
        $persona = PersonaTest::personaOf($owner);

        $track = Track::factory()->for($persona)->create([
            'lyrics' => null,
            'waveform_path' => 'tracks/midnight.peaks.json',
        ]);

        $html = $this->get(route('tracks.show', ['persona' => $persona->slug, 'track' => $track->slug]))
            ->assertOk()
            ->getContent();

        $this->assertStringNotContainsString('Lyrics:', $html);

        $jsonld = $this->jsonLd($html);

        $this->assertArrayNotHasKey('lyrics', $jsonld);
    }

    public function test_a_private_track_is_not_indexable(): void
    {
        $owner = User::factory()->create();
        $persona = PersonaTest::personaOf($owner);

        $track = Track::factory()->for($persona)->create([
            'is_public' => false,
            'waveform_path' => 'tracks/midnight.peaks.json',
        ]);

        // A private track is a 404 for everybody but its owner --
        // and the owner must not have it indexed either.
        $this->get(route('tracks.show', ['persona' => $persona->slug, 'track' => $track->slug]))
            ->assertNotFound();

        $html = $this->actingAs($owner)
            ->get(route('tracks.show', ['persona' => $persona->slug, 'track' => $track->slug]))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('<meta name="robots" content="noindex, follow">', $html);
    }

    public function test_the_profile_page_carries_its_metadata(): void
    {
        $owner = User::factory()->create();
        $persona = PersonaTest::personaOf($owner);

        $html = $this->get(route('persona.show', ['persona' => $persona->slug]))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('<meta property="og:type" content="profile">', $html);
        $this->assertStringContainsString(
            '<link rel="canonical" href="'.route('persona.show', ['persona' => $persona->slug]).'">',
            $html
        );

        $jsonld = $this->jsonLd($html);

        $this->assertSame('ProfilePage', $jsonld['@type']);
        $this->assertSame($persona->name, $jsonld['mainEntity']['name']);
    }

    public function test_the_playlist_page_carries_its_metadata(): void
    {
        $owner = User::factory()->create();
        $persona = PersonaTest::personaOf($owner);

        $playlist = Playlist::factory()->for($persona)->create([
            'title' => 'Night Drive',
            'description' => 'Tracks for the long way home.',
        ]);

        $html = $this->get(route('playlists.show', ['persona' => $persona->slug, 'playlist' => $playlist->slug]))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('<meta property="og:type" content="music.playlist">', $html);

        $jsonld = $this->jsonLd($html);

        $this->assertSame('MusicPlaylist', $jsonld['@type']);
        $this->assertSame('Night Drive', $jsonld['name']);
    }

    public function test_the_album_page_carries_album_metadata(): void
    {
        $owner = User::factory()->create();
        $persona = PersonaTest::personaOf($owner);

        $album = Playlist::factory()->for($persona)->create([
            'title' => 'Midnight Drive',
            'is_album' => true,
        ]);

        $html = $this->get(route('albums.show', ['persona' => $persona->slug, 'playlist' => $album->slug]))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString(
            '<link rel="canonical" href="'.route('albums.show', ['persona' => $persona->slug, 'playlist' => $album->slug]).'">',
            $html
        );

        $jsonld = $this->jsonLd($html);

        $this->assertSame('MusicAlbum', $jsonld['@type']);
    }

    public function test_the_article_page_carries_its_metadata(): void
    {
        $owner = User::factory()->create();
        $persona = PersonaTest::personaOf($owner);

        $article = Article::factory()->for($persona)->create([
            'title' => 'Why independent music matters',
        ]);

        $html = $this->get(route('articles.show', ['persona' => $persona->slug, 'article' => $article->slug]))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('<meta property="og:type" content="article">', $html);

        $jsonld = $this->jsonLd($html);

        $this->assertSame('Article', $jsonld['@type']);
        $this->assertSame('Why independent music matters', $jsonld['headline']);
        $this->assertSame($persona->name, $jsonld['author']['name']);
    }

    public function test_the_community_page_carries_its_metadata(): void
    {
        $community = Community::factory()->create([
            'name' => 'Indie Music Hub',
            'description' => 'A place for the independent scene.',
        ]);

        $html = $this->get(route('communities.show', ['community' => $community->slug]))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString(
            '<link rel="canonical" href="'.route('communities.show', ['community' => $community->slug]).'">',
            $html
        );

        $jsonld = $this->jsonLd($html);

        $this->assertSame('DiscussionForumPosting', $jsonld['@type']);
        $this->assertSame('Indie Music Hub', $jsonld['name']);
    }

    public function test_the_fixed_pages_carry_their_metadata(): void
    {
        foreach ([
            route('about') => 'About',
            route('terms.show') => 'Terms of Service',
            route('policy.show') => 'Privacy Policy',
            route('install.show') => 'Add the app',
            route('communities.discover') => 'Communities',
        ] as $url => $title) {
            $html = $this->get($url)->assertOk()->getContent();

            $this->assertStringContainsString('<link rel="canonical" href="'.$url.'">', $html);
            $this->assertStringContainsString('<meta name="robots" content="index, follow">', $html);
            $this->assertStringContainsString('<meta property="og:title" content="'.$title, $html);

            $jsonld = $this->jsonLd($html);

            $this->assertSame('WebPage', $jsonld['@type']);
        }
    }

    public function test_the_front_page_carries_the_site_metadata(): void
    {
        $html = $this->get(route('home'))->assertOk()->getContent();

        $this->assertStringContainsString('<link rel="canonical" href="'.route('home').'">', $html);

        $jsonld = $this->jsonLd($html);

        $this->assertSame('WebSite', $jsonld['@type']);
        $this->assertArrayHasKey('potentialAction', $jsonld);
    }

    public function test_a_page_that_is_not_in_the_sitemap_is_not_indexable(): void
    {
        $html = $this->get(route('search.index'))->assertOk()->getContent();

        $this->assertStringContainsString('<meta name="robots" content="noindex, follow">', $html);
        $this->assertStringNotContainsString('<link rel="canonical"', $html);
    }

    public function test_a_blocked_persona_is_not_indexable(): void
    {
        $owner = User::factory()->create();
        $persona = PersonaTest::personaOf($owner);

        $persona->forceFill(['blocked_at' => now()])->save();

        // A blocked persona is a 404 for the public -- its
        // managers keep the page, but it must not be indexed.
        $this->get(route('persona.show', ['persona' => $persona->slug]))->assertNotFound();

        $html = $this->actingAs($owner)
            ->get(route('persona.show', ['persona' => $persona->slug]))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('<meta name="robots" content="noindex, follow">', $html);
    }

    public function test_the_metadata_of_one_page_never_leaks_into_the_next(): void
    {
        $owner = User::factory()->create();
        $persona = PersonaTest::personaOf($owner);

        $track = Track::factory()->for($persona)->create([
            'title' => 'Midnight Drive',
            'lyrics' => 'A line nobody else may read',
            'waveform_path' => 'tracks/midnight.peaks.json',
        ]);

        // The track page carries the lyrics...
        $this->get(route('tracks.show', ['persona' => $persona->slug, 'track' => $track->slug]))
            ->assertOk()
            ->assertSee('A line nobody else may read', escape: false);

        // ... the next page must not.
        $html = $this->get(route('search.index'))->assertOk()->getContent();

        $this->assertStringNotContainsString('A line nobody else may read', $html);
        $this->assertStringNotContainsString('Midnight Drive', $html);
    }

    public function test_the_open_graph_image_is_the_absolute_cover_url(): void
    {
        $owner = User::factory()->create();
        $persona = PersonaTest::personaOf($owner);

        $track = Track::factory()->for($persona)->create([
            'cover_image_path' => 'covers/cover-of-the-track.jpg',
            'waveform_path' => 'tracks/midnight.peaks.json',
        ]);

        $html = $this->get(route('tracks.show', ['persona' => $persona->slug, 'track' => $track->slug]))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString(
            '<meta property="og:image" content="'.url('/storage/covers/cover-of-the-track.jpg').'">',
            $html
        );

        $this->assertStringContainsString('<meta name="twitter:card" content="summary_large_image">', $html);
    }
}
