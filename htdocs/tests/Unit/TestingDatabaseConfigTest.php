<?php

declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Pin the test database wiring so future refactors of
 * phpunit.xml / .env / config/database.php can't silently
 * regress the test environment back to :memory: (which
 * hides a real class of cross-connection / persistent-state
 * bugs) or to the dev database (which would destroy live
 * data the moment `composer test` runs `migrate:fresh`).
 *
 * The expected state is documented in phpunit.xml's
 * comment next to the DB_DATABASE env value.
 */
class TestingDatabaseConfigTest extends TestCase
{
    public function test_testing_phpunit_xml_points_at_an_independent_sqlite_file(): void
    {
        $xml = file_get_contents(base_path('phpunit.xml'));
        $this->assertNotFalse($xml);

        // The two regressed states we want to catch:
        //   1. DB_DATABASE=":memory:" -- the historic default.
        //      A file-based DB surfaces cross-connection
        //      bugs and transaction visibility issues that
        //      :memory: hides, so the project deliberately
        //      moved away.
        //   2. DB_DATABASE=database/database.sqlite -- the
        //      dev DB. A test run would then drop and
        //      re-migrate the dev data.
        $this->assertStringNotContainsString(
            'value=":memory:"',
            $xml,
            'phpunit.xml must not use :memory: -- tests are wired to a file-based SQLite so the dev DB stays untouched and persistent-state bugs surface.',
        );
        $this->assertStringNotContainsString(
            'value="database/database.sqlite"',
            $xml,
            'phpunit.xml must not point at the dev database file -- the test runner would otherwise drop and re-migrate live data on every composer test run.',
        );

        // And the positive pin: the test DB lives in
        // database/ alongside the dev file, with a distinct
        // name. The exact filename is part of the public
        // contract (CI logs, debug recipes, .gitignore
        // review), so assert it literally.
        $this->assertStringContainsString(
            'value="database/database.testing.sqlite"',
            $xml,
            'phpunit.xml must point DB_DATABASE at the dedicated test file at database/database.testing.sqlite.',
        );
    }

    public function test_testing_sqlite_file_is_gitignored(): void
    {
        // The dev DB file (database/database.sqlite) and the
        // test DB file (database/database.testing.sqlite) must
        // NEVER be committed. A repo-wide grep for the
        // `*.sqlite*` rule under database/.gitignore is the
        // expected mechanism -- this test fails if someone
        // narrows the rule to a single filename and a future
        // test DB is created that slips past.
        $this->assertFileExists(base_path('database/.gitignore'));

        $contents = file_get_contents(base_path('database/.gitignore'));
        $this->assertNotFalse($contents);

        $this->assertStringContainsString(
            '*.sqlite*',
            $contents,
            'database/.gitignore must contain a *.sqlite* rule so both the dev DB and any future test DB files are excluded from commits.',
        );
    }

    public function test_testing_db_file_exists_at_the_documented_path(): void
    {
        // The file may be empty (SQLite creates it on
        // first connection) but it must exist on disk so
        // the test runner can open it. If a `git clean`
        // or filesystem migration has wiped it, a fresh
        // test run will silently re-create it -- this
        // assertion is a developer-experience guard, not
        // a correctness one: it tells whoever is
        // wondering "why is my test DB at <X>" that
        // <X> is the canonical path.
        $this->assertFileExists(
            base_path('database/database.testing.sqlite'),
        );
    }
}
