<?php

declare(strict_types=1);

namespace Tests\Feature\Migrations;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * MariaDB compatibility of the migrations.
 *
 * The suite runs on SQLite, so nothing here would catch a migration
 * that only breaks on MariaDB -- these tests pin the two rules that
 * actually bit:
 *
 *  1. Laravel ships a DEDICATED `mariadb` driver whose
 *     `getDriverName()` is `mariadb`, NOT `mysql`. A dialect guard that
 *     only checks `=== 'mysql'` lets MySQL-only DDL through on MariaDB
 *     (that is how the partial index on `comments` reached a MariaDB
 *     server and died with a 1064 syntax error).
 *  2. No migration may emit a partial index (`CREATE INDEX ... WHERE`)
 *     without guarding the whole MySQL family.
 */
class MariaDbCompatibilityTest extends TestCase
{
    private const PARTIAL_INDEX_MIGRATION = '2026_10_11_000002_add_partial_index_on_comments_timestamp_ms.php';

    public function test_the_partial_index_migration_is_skipped_on_mariadb(): void
    {
        $this->assertPartialIndexMigrationSkips('mariadb');
    }

    public function test_the_partial_index_migration_is_skipped_on_mysql(): void
    {
        $this->assertPartialIndexMigrationSkips('mysql');
    }

    public function test_no_migration_emits_a_partial_index_without_a_mysql_family_guard(): void
    {
        $offenders = [];

        foreach (glob(database_path('migrations/*.php')) ?: [] as $path) {
            $source = (string) file_get_contents($path);

            if (! preg_match('/CREATE\s+INDEX[^;]*\bWHERE\b/i', $source)) {
                continue;
            }

            // A raw partial index is only portable when the migration
            // refuses to run it on BOTH names of the MySQL family.
            if (! str_contains($source, "'mysql'") || ! str_contains($source, "'mariadb'")) {
                $offenders[] = basename($path);
            }
        }

        $this->assertSame(
            [],
            $offenders,
            'These migrations emit a partial index without guarding both the mysql and the mariadb driver: '
            .implode(', ', $offenders)
        );
    }

    /**
     * Run the migration's `up()` against a connection that claims to be
     * the given driver and assert it issues NO statement at all.
     */
    private function assertPartialIndexMigrationSkips(string $driver): void
    {
        $connection = \Mockery::mock(Connection::class);
        $connection->shouldReceive('getDriverName')->andReturn($driver);
        $connection->shouldNotReceive('statement');

        DB::shouldReceive('connection')->andReturn($connection);

        $migration = require database_path('migrations/'.self::PARTIAL_INDEX_MIGRATION);

        $migration->up();

        $this->assertTrue(true, "The migration ran no DDL on the [{$driver}] driver.");
    }
}
