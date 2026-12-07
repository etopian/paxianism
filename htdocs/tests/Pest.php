<?php

declare(strict_types=1);

/**
 * The Pest bootstrap.
 *
 * The suite is PHPUnit-first (every test class extends
 * `Tests\TestCase`), and Pest runs it as well -- the browser
 * smoke tests are the Pest-style part.
 *
 * The browser tests live in `tests/Browser` and need the Laravel
 * application (they read the sitemap and they drive the app
 * through the in-process HTTP server of the browser plugin), so
 * they are bound to the same base test case as the rest of the
 * suite.
 *
 * `tests/Pest.php` is picked up by Pest only -- PHPUnit ignores
 * it, so the PHPUnit run is unaffected.
 */

use Tests\TestCase;

uses(TestCase::class)->in('Browser');
