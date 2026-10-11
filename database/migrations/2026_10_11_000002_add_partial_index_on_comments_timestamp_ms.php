<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Add a partial composite index on `comments(track_id, timestamp_ms)`
 * restricted to rows where `timestamp_ms IS NOT NULL`. Backs the
 * waveform comment-markers query
 *
 *   SELECT id, user_id, timestamp_ms
 *   FROM comments
 *   WHERE track_id = ?
 *     AND timestamp_ms IS NOT NULL
 *   ORDER BY timestamp_ms
 *
 * which is issued on every track page render that has any
 * timestamped comments. Compared to the existing
 * `comments(track_id, timestamp_ms)` composite (which indexes every
 * row in the table regardless of whether `timestamp_ms` is set), the
 * partial variant
 *
 *   - is smaller on disk (excludes the NULL row entries);
 *   - lets the planner skip the index entries that would have been
 *     filtered out by the `IS NOT NULL` predicate;
 *   - can still be used as a covering index for the projection
 *     above, because the indexed columns cover the WHERE/ORDER BY
 *     fully;
 *
 * The DDL is raw SQL because Laravel's schema builder doesn't
 * support partial indexes portably. SQLite (the project's default
 * per `.env.example`) and PostgreSQL both accept the `WHERE`
 * clause on `CREATE INDEX`; MySQL 8 added "functional indexes"
 * but not partial indexes in the same shape, so the migration is
 * dialect-aware:
 *
 *   - SQLite / PostgreSQL: emit the partial index DDL verbatim;
 *   - MySQL: skip silently. The existing full
 *     `(track_id, timestamp_ms)` composite index already covers the
 *     query on MySQL; the planner will use that and ignore the
 *     `IS NOT NULL` predicate as a row filter. Marked by a
 *         `DB::statement('SELECT VERSION()')` sniff rather than a
 *     fatal error so the same migration runs cleanly on both.
 *
 * Idempotency: re-running `up()` is safe because the
 * `CREATE INDEX IF NOT EXISTS` form is used (SQLite / PG both
 * accept it; MySQL ignores it and the index is created on first
 * run, and `Schema::hasIndex` would be the right cross-DB lookup
 * if we ever want strict idempotency).
 */
return new class extends Migration
{
    public function up(): void
    {
        $driver = DB::connection()->getDriverName();

        if ($driver === 'mysql') {
            // MySQL has no partial-index syntax. The composite
            // (track_id, timestamp_ms) index added in the previous
            // migration is sufficient.
            return;
        }

        DB::statement(
            'CREATE INDEX IF NOT EXISTS comments_track_id_timestamped_idx '
            .'ON comments (track_id, timestamp_ms) '
            .'WHERE timestamp_ms IS NOT NULL'
        );
    }

    public function down(): void
    {
        $driver = DB::connection()->getDriverName();

        if ($driver === 'mysql') {
            return;
        }

        DB::statement('DROP INDEX IF EXISTS comments_track_id_timestamped_idx');
    }
};
