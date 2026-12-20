<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Support\Sitemap;
use Pest\Browser\Api\PendingAwaitablePage;

/**
 * The helpers of the browser smoke tests.
 *
 * The smoke tests open the PUBLIC pages of the application in a
 * real (headless) browser and check that the page is clean: no
 * console log, no console warning, no console error and no
 * uncaught JavaScript exception.
 *
 * Two things are worth knowing:
 *
 *  - **The browser plugin collects `console.log` and the uncaught
 *    exceptions** (an Alpine expression error is re-thrown by
 *    Alpine, so it shows up as an uncaught exception ✓). It does
 *    NOT collect `console.warn` and `console.error` -- the
 *    `visitWithConsolePatch()` helper below closes that gap: it
 *    patches the console BEFORE the page's own scripts run (with
 *    an init script) and reloads the page.
 *
 *  - **The font preloads produce a browser warning** ("The
 *    resource ... was preloaded using link preload but not used
 *    within a few seconds"). It comes from the browser, not from
 *    the application, and it is in the allow list below.
 */
final class BrowserSmoke
{
    /**
     * The public pages that must always work.
     *
     * @return list<string>
     */
    public static function coreUrls(): array
    {
        return [
            '/',
            '/stream',
            '/communities',
            '/about',
            '/features',
            '/install',
            '/search?q=track',
            '/login',
            '/register',
            '/terms',
            '/privacy',
            '/sitemap.xml',
        ];
    }

    /**
     * Every page the sitemap lists.
     *
     * The sitemap is the site's own list of public pages (the
     * static ones, the personas, the tracks, the playlists, the
     * articles and the communities), so it is the best "list of
     * pages" the application has.
     *
     * @return list<string>
     */
    public static function sitemapUrls(): array
    {
        $sitemap = app(Sitemap::class);

        $urls = [];

        foreach (array_keys(Sitemap::PARTS) as $part) {
            foreach ($sitemap->chunkNumbers($part) as $chunk) {
                foreach ($sitemap->urls($part, $chunk) as $entry) {
                    $path = parse_url((string) ($entry['loc'] ?? ''), PHP_URL_PATH);

                    if (is_string($path) && $path !== '') {
                        $urls[] = $path;
                    }
                }
            }
        }

        return array_values(array_unique($urls));
    }

    /**
     * Open a page with the console patched.
     *
     * The patch turns `console.warn` and `console.error` into
     * `console.log` calls, so the plugin collects them like every
     * other console message. The page is reloaded afterwards: the
     * init script only runs on a navigation, and the first one
     * happened before the patch was installed.
     */
    public static function visitWithConsolePatch(string $url): PendingAwaitablePage
    {
        $page = visit($url);

        // The call creates the page and navigates to it.
        $page->page()->context()->addInitScript(<<<'JS'
            (() => {
                const report = (level, args) => {
                    try {
                        console.log(`[${level}] ` + args.map((arg) => String(arg)).join(' '));
                    } catch (_) {
                        // Never let the patch throw.
                    }
                };

                const originalWarn = console.warn;
                console.warn = function (...args) {
                    report('warn', args);
                    originalWarn.apply(console, args);
                };

                const originalError = console.error;
                console.error = function (...args) {
                    report('error', args);
                    originalError.apply(console, args);
                };
            })();
            JS);

        $page->refresh();

        return $page;
    }

    /**
     * The console messages that are NOT the application's fault.
     *
     * The browser complains about the font preloads Vite emits:
     * the font files are preloaded, but the text that uses them
     * only needs them a moment later. The message comes from the
     * browser, not from the application.
     */
    public static function isAllowedMessage(string $message): bool
    {
        return str_contains($message, 'was preloaded using link preload but not used');
    }
}
