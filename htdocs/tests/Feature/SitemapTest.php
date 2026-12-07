<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Article;
use App\Models\Community;
use App\Models\Playlist;
use App\Models\Track;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\Support\PersonaTest;
use Tests\TestCase;

/**
 * The split XML sitemap.
 *
 * `/sitemap.xml` is the INDEX (the list of the parts) and
 * `/sitemap-{part}.xml` is one part. The parts are per content
 * type, and a type that outgrows one file is split into chunks.
 *
 * The important property is that ONLY PUBLIC content is listed: a
 * private track / playlist / article is a 404 for everybody but
 * its owner, so listing it would leak the existence of a page
 * that does not exist for the crawler.
 */
class SitemapTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // The sitemap is cached; every test needs a fresh one.
        Cache::clear();
    }

    public function test_the_index_is_a_sitemap_index_listing_the_parts(): void
    {
        $response = $this->get('/sitemap.xml');

        $response->assertOk();
        $response->assertHeader('Content-Type', 'application/xml; charset=UTF-8');

        $xml = $response->getContent();

        $this->assertStringStartsWith('<?xml version="1.0" encoding="UTF-8"?>', $xml);
        $this->assertStringContainsString(
            '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">',
            $xml,
        );

        // Every part is listed with an absolute URL.
        foreach (['static', 'users', 'tracks', 'playlists', 'articles', 'communities'] as $part) {
            $this->assertStringContainsString(
                '<loc>'.route('sitemap.part', ['part' => $part.'-1']).'</loc>',
                $xml,
                'The index must list the '.$part.' part',
            );
        }
    }

    public function test_a_part_is_a_urlset_with_the_public_content(): void
    {
        $user = User::factory()->create(['username' => 'sitemap-owner']);
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create(['title' => 'Sitemap Track']);

        $xml = $this->get('/sitemap-tracks-1.xml')->assertOk()->getContent();

        $this->assertStringContainsString(
            '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">',
            $xml,
        );

        $this->assertStringContainsString(
            '<loc>'.route('tracks.show', [
                'persona' => PersonaTest::personaOf($user),
                'track' => $track->slug,
            ]).'</loc>',
            $xml,
            'The public track must be listed',
        );

        $this->assertStringContainsString('<changefreq>', $xml);
        $this->assertStringContainsString('<priority>', $xml);
    }

    public function test_the_static_part_lists_the_fixed_pages(): void
    {
        $xml = $this->get('/sitemap-static-1.xml')->assertOk()->getContent();

        $this->assertStringContainsString('<loc>'.route('home').'</loc>', $xml);
        $this->assertStringContainsString('<loc>'.route('stream.index').'</loc>', $xml);
        $this->assertStringContainsString('<loc>'.route('communities.discover').'</loc>', $xml);
    }

    public function test_the_users_part_lists_the_public_profiles(): void
    {
        $user = User::factory()->create();

        $xml = $this->get('/sitemap-users-1.xml')->assertOk()->getContent();

        $this->assertStringContainsString(
            '<loc>'.route('persona.show', PersonaTest::personaOf($user)).'</loc>',
            $xml,
        );
    }

    public function test_private_content_is_never_listed(): void
    {
        $owner = User::factory()->create(['username' => 'sitemap-private']);

        $publicTrack = Track::factory()->for(PersonaTest::personaOf($owner))->create(['is_public' => true]);
        $privateTrack = Track::factory()->for(PersonaTest::personaOf($owner))->create(['is_public' => false]);

        $publicPlaylist = Playlist::factory()->for(PersonaTest::personaOf($owner))->create(['is_public' => true]);
        $privatePlaylist = Playlist::factory()->for(PersonaTest::personaOf($owner))->create(['is_public' => false]);

        $publicArticle = Article::factory()->for(PersonaTest::personaOf($owner))->create(['is_public' => true]);
        $privateArticle = Article::factory()->for(PersonaTest::personaOf($owner))->create(['is_public' => false]);

        $tracks = $this->get('/sitemap-tracks-1.xml')->assertOk()->getContent();
        $playlists = $this->get('/sitemap-playlists-1.xml')->assertOk()->getContent();
        $articles = $this->get('/sitemap-articles-1.xml')->assertOk()->getContent();

        $this->assertStringContainsString($publicTrack->slug, $tracks);
        $this->assertStringNotContainsString($privateTrack->slug, $tracks);

        $this->assertStringContainsString($publicPlaylist->slug, $playlists);
        $this->assertStringNotContainsString($privatePlaylist->slug, $playlists);

        $this->assertStringContainsString($publicArticle->slug, $articles);
        $this->assertStringNotContainsString($privateArticle->slug, $articles);
    }

    public function test_the_tracks_that_are_still_processing_are_not_listed(): void
    {
        // A track whose waveform is not ready is hidden from every
        // feed (the `processed` global scope) and its page is a
        // 404 for anybody but the owner.
        $owner = User::factory()->create(['username' => 'sitemap-processing']);

        Track::factory()->for(PersonaTest::personaOf($owner))->create(['is_public' => true]);
        Track::factory()->for(PersonaTest::personaOf($owner))->processing()->create(['is_public' => true]);

        $xml = $this->get('/sitemap-tracks-1.xml')->assertOk()->getContent();

        $this->assertSame(
            1,
            substr_count($xml, '<url>'),
            'Only the processed track may be listed',
        );
    }

    public function test_the_communities_part_lists_the_public_communities(): void
    {
        $public = Community::factory()->create(['is_private' => false]);
        $private = Community::factory()->create(['is_private' => true]);

        $xml = $this->get('/sitemap-communities-1.xml')->assertOk()->getContent();

        $this->assertStringContainsString($public->slug, $xml);
        $this->assertStringNotContainsString($private->slug, $xml);
    }

    public function test_a_type_that_outgrows_one_file_is_split_into_chunks(): void
    {
        config(['sitemap.chunk_size' => 2]);

        $user = User::factory()->create(['username' => 'sitemap-chunks']);

        Track::factory()->count(5)->for(PersonaTest::personaOf($user))->create(['is_public' => true]);

        // The index lists every chunk of the tracks part.
        $index = $this->get('/sitemap.xml')->assertOk()->getContent();

        for ($chunk = 1; $chunk <= 3; $chunk++) {
            $this->assertStringContainsString(
                '<loc>'.route('sitemap.part', ['part' => 'tracks-'.$chunk]).'</loc>',
                $index,
                'The index must list chunk '.$chunk,
            );
        }

        $this->assertStringNotContainsString(
            route('sitemap.part', ['part' => 'tracks-4']),
            $index,
            'There is no fourth chunk',
        );

        // Each chunk holds at most `chunk_size` URLs.
        $first = $this->get('/sitemap-tracks-1.xml')->assertOk()->getContent();
        $second = $this->get('/sitemap-tracks-2.xml')->assertOk()->getContent();
        $third = $this->get('/sitemap-tracks-3.xml')->assertOk()->getContent();

        $this->assertSame(2, substr_count($first, '<url>'));
        $this->assertSame(2, substr_count($second, '<url>'));
        $this->assertSame(1, substr_count($third, '<url>'));

        // The chunks do not overlap.
        $this->assertSame(
            5,
            substr_count($first, '<url>')
                + substr_count($second, '<url>')
                + substr_count($third, '<url>'),
        );
    }

    public function test_an_unknown_part_is_a_404(): void
    {
        $this->get('/sitemap-nonsense-1.xml')->assertNotFound();
        $this->get('/sitemap-tracks-9.xml')->assertNotFound();
    }

    public function test_the_robots_txt_points_at_the_sitemap(): void
    {
        $response = $this->get('/robots.txt');

        $response->assertOk();

        $this->assertStringContainsString(
            'Sitemap: '.route('sitemap.index'),
            $response->getContent(),
        );
    }
}
