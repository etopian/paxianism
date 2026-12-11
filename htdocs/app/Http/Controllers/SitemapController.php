<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Support\Sitemap;
use Illuminate\Http\Response;

/**
 * The XML sitemap of the site.
 *
 * `/sitemap.xml` is the INDEX (the list of the parts) and
 * `/sitemap/{part}.xml` is one part. The site is split per
 * content type -- and each type is split further when it outgrows
 * one file -- so a big site never hits the search engines' limit
 * of 50,000 URLs per sitemap.
 *
 * See `App\Support\Sitemap` for the parts and the rules.
 */
class SitemapController extends Controller
{
    /**
     * The sitemap index: the list of the parts.
     */
    public function index(Sitemap $sitemap): Response
    {
        return $this->xml($sitemap->indexXml());
    }

    /**
     * One part of the sitemap (one chunk of one content type).
     */
    public function part(Sitemap $sitemap, string $part): Response
    {
        // The part is "tracks" or "tracks-2": the name, and the
        // chunk of it.
        $chunk = 1;

        if (str_contains($part, '-')) {
            [$name, $number] = explode('-', $part, 2);
            $part = $name;
            $chunk = (int) $number;
        }

        if (! $sitemap->hasPart($part, $chunk)) {
            abort(404);
        }

        return $this->xml($sitemap->partXml($part, $chunk));
    }

    /**
     * The `robots.txt`.
     *
     * It points the crawlers at the sitemap, so the URL has to be
     * absolute -- which is why this is a route and not a static
     * file in `public/` (a static file would have to hard-code
     * the host).
     *
     * `/audio/` and `/embed/` are disallowed for everybody: the audio
     * is not a page to index (the track page is) and the embed is a
     * fragment meant to be framed, not crawled. This only stops
     * POLITE crawlers -- the actual protection is the signed URL, the
     * per-IP budgets and the nginx shaping.
     *
     * The two ElevenLabs agents are named explicitly: they harvest
     * audio for model training, which is not what an artist who
     * uploaded a track here agreed to.
     */
    public function robots(): Response
    {
        $body = "User-agent: *\n"
            ."Disallow: /audio/\n"
            ."Disallow: /embed/\n"
            ."\n"
            ."User-agent: ElevenlabsCrawler\n"
            ."Disallow: /\n"
            ."\n"
            ."User-agent: ElevenlabsBot\n"
            ."Disallow: /\n"
            ."\n"
            .'Sitemap: '.route('sitemap.index')."\n";

        return response($body, 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
        ]);
    }

    /**
     * An XML response.
     */
    private function xml(string $body): Response
    {
        return response($body, 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
        ]);
    }
}
