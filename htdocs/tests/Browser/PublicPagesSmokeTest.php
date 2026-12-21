<?php

declare(strict_types=1);

use App\Models\Track;
use App\Models\User;
use Tests\Support\BrowserSmoke;
use Tests\Support\PersonaTest;

/**
 * The browser smoke tests.
 *
 * Every PUBLIC page of the application must render in a real
 * browser without a console log, a console warning, a console
 * error or an uncaught JavaScript exception.
 *
 * The suite is the guard against the class of bug the CSP-safe
 * Alpine build makes visible: an expression the CSP parser cannot
 * evaluate ("Undefined variable: JSON") fails the WHOLE Alpine
 * scope -- the waveform disappears, the play button stops working
 * -- and the only sign of it is a line in the browser console.
 *
 * Run it with:
 *
 *     ./vendor/bin/pest tests/Browser/PublicPagesSmokeTest.php
 *
 * (add `--trace` to debug a failure in a headed browser).
 *
 * The plugin needs the Playwright binaries:
 *
 *     npx playwright install chromium
 */
it('loads the core public pages without console logs or javascript errors', function () {
    visit(BrowserSmoke::coreUrls())->assertNoSmoke();
});

it('loads every page of the sitemap without console logs or javascript errors', function () {
    $urls = BrowserSmoke::sitemapUrls();

    expect($urls)->not->toBeEmpty('The sitemap must list at least the static pages.');

    visit($urls)->assertNoSmoke();
});

it('loads a track page and a profile page without console logs or javascript errors', function () {
    // The sitemap of the TEST database is empty, so the pages of
    // the CONTENT are covered here: they carry the waveform (the
    // scope that broke the most), the comment composer and the
    // profile's tabs.
    $owner = User::factory()->create();
    $persona = PersonaTest::personaOf($owner);

    $track = Track::factory()->for($persona)->create([
        'title' => 'Smoke Test Track',
        // The browser suite does not reset the test database, so
        // the slug has to be unique -- a second run would
        // collide with the row the first one left behind.
        'slug' => 'smoke-test-track-'.uniqid(),
        'is_public' => true,
    ]);

    visit([
        route('tracks.show', ['persona' => $persona->slug, 'track' => $track->slug]),
        route('persona.show', ['persona' => $persona->slug]),
    ])->assertNoSmoke();
});

it('never writes a console warning or a console error', function () {
    // The browser plugin collects `console.log` and the uncaught
    // exceptions, but not `console.warn` and `console.error` --
    // so the console is patched here (and the page reloaded, so
    // the patch is in place before the page's own scripts run).
    foreach (BrowserSmoke::coreUrls() as $url) {
        $page = BrowserSmoke::visitWithConsolePatch($url);

        $messages = array_values(array_filter(
            $page->page()->consoleLogs(),
            fn (array $log): bool => ! BrowserSmoke::isAllowedMessage((string) ($log['message'] ?? '')),
        ));

        expect($messages)->toBeEmpty(sprintf(
            'The page [%s] wrote to the console: %s',
            $url,
            implode(' | ', array_map(fn (array $log): string => (string) ($log['message'] ?? ''), $messages)),
        ));
    }
});
