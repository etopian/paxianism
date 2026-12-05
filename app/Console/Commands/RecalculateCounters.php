<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Persona;
use App\Models\Playlist;
use App\Models\Track;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;

/**
 * Recalculate every denormalised counter column from its source
 * data, so a stale cache (e.g. a count that didn't decrement
 * because the change bypassed the action layer) is repaired in
 * place.
 *
 * Usage
 * -----
 *   php artisan counters:recalculate
 *   php artisan counters:recalculate --only=playlists.tracks
 *   php artisan counters:recalculate --only=playlists.tracks,personas.followers
 *   php artisan counters:recalculate --dry-run
 *   php artisan counters:recalculate --chunk=500
 *
 * Why this command exists
 * -----------------------
 * The MVP has eight counter caches (see specs() below). They're
 * maintained by Eloquent model listeners in `app/Models/*::boot()`
 * and by `App\Livewire\Actions\ManagePlaylistTracks` for the
 * playlist case. Each listener does a single SQL UPDATE on the
 * parent row. That works for the happy path.
 *
 * It does NOT work for several realistic cases:
 *   - A `Track` row is deleted with `cascadeOnDelete()` on the
 *     `playlist_track.track_id` FK. The pivot row is auto-removed
 *     by the DB, but `App\Livewire\Actions\ManagePlaylistTracks::remove()`
 *     is never called, so the owning playlist's `tracks_count`
 *     stays at the pre-delete value. Result: a playlist shows
 *     "5 tracks" but only 4 rows render.
 *   - A data import / migration writes pivot rows directly
 *     without going through the action layer.
 *   - A bug in a previous version of the action decremented
 *     `tracks_count` but rolled the transaction back (the pivot
 *     detach persisted but the decrement did not).
 *   - Someone bulk-deleted `likes` / `comments` / `follows` /
 *     `reposts` rows by hand to clean up spam.
 *
 * All of those leave the counter column out of sync with the
 * actual data. This command walks the source data and rewrites
 * the column to match.
 *
 * Output
 * ------
 * For each spec, prints either a one-line "walked N rows, 0
 * mismatches" or a table of (id, name, column, old, new) for
 * every row that was out of sync. The summary at the end reports
 * total owners checked, total mismatches, and total rows
 * updated. With `--dry-run` the mismatches are still reported
 * but no SQL UPDATE is issued.
 *
 * The command NEVER deletes rows or files. It only updates
 * counter columns. This is by design: the `UploadAuditTest`
 * guard forbids any new `Storage::delete` / `unlink` / etc. in
 * `app/`, and even though this command is in `app/Console/`,
 * keeping the surface read-mostly (one UPDATE per mismatch)
 * is the safer invariant for an operator-facing tool.
 */
class RecalculateCounters extends Command
{
    protected $signature = 'counters:recalculate
        {--only= : Comma-separated list of counter keys to recalculate (e.g. "playlists.tracks,personas.followers"). Defaults to all.}
        {--chunk=200 : Number of owner rows to fetch per chunk. Lower this on memory-constrained hosts.}
        {--dry-run : Report mismatches but do not write any updates.}';

    protected $description = 'Recalculate denormalised counter columns (playlists.tracks_count, personas.followers_count, etc.) from source data.';

    public function handle(): int
    {
        $specs = $this->specs();

        try {
            // `option()` returns a mixed bag (`array|bool|float|int|string|null`),
            // so narrow it to a string before casting -- a `--only`
            // flag is always a string, anything else is treated as
            // "not given".
            $onlyOption = $this->option('only');

            $only = $this->parseOnly(
                is_string($onlyOption) ? $onlyOption : '',
                array_keys($specs),
            );
        } catch (\InvalidArgumentException $e) {
            // We deliberately use `$this->line()` here rather
            // than `$this->error()`: the latter writes to
            // stderr, which the test harness
            // (Illuminate\Testing\PendingCommand) does not
            // expose, so any "invalid key" test would have to
            // re-implement output capturing. Sibling commands
            // in this project (e.g. CheckAudioIntegrity) emit
            // user-facing failure messages to stdout for the
            // same reason -- the exit code already signals the
            // failure, and a "Error: " prefix in the message
            // makes the severity obvious in a real terminal.
            $this->line('Error: '.$e->getMessage());

            return self::FAILURE;
        }

        $chunkSize = max(1, (int) $this->option('chunk'));
        $dryRun = (bool) $this->option('dry-run');

        $this->line(sprintf(
            'Recalculating %d counter(s)%s with chunk size %d...',
            count($only),
            $dryRun ? ' [DRY RUN]' : '',
            $chunkSize,
        ));

        $totalOwners = 0;
        $totalMismatches = 0;
        $totalUpdated = 0;

        foreach ($only as $key) {
            $spec = $specs[$key];

            $this->newLine();
            $this->line(sprintf('  %s -- %s', $key, $spec['description']));

            [$owners, $mismatches, $updated] = $this->processSpec(
                $key,
                $spec,
                $chunkSize,
                $dryRun,
            );

            $totalOwners += $owners;
            $totalMismatches += $mismatches;
            $totalUpdated += $updated;
        }

        $this->newLine();
        $this->info(sprintf(
            'Done. Checked %d owner row(s) across %d spec(s); %d mismatched, %d %s.',
            $totalOwners,
            count($only),
            $totalMismatches,
            $totalUpdated,
            $dryRun ? 'would be updated' : 'updated',
        ));

        return self::SUCCESS;
    }

    /**
     * Run one spec end-to-end: chunk the owners, compare the
     * cached counter to a fresh `withCount` subquery, print any
     * mismatches in a table, and (unless --dry-run) write the
     * corrected value back.
     *
     * @param  array{model: class-string<Model>, column: string, relation: string, alias: string, description: string}  $spec
     * @return array{0: int, 1: int, 2: int} [ownersChecked, mismatchesFound, rowsUpdated]
     */
    private function processSpec(string $key, array $spec, int $chunkSize, bool $dryRun): array
    {
        $modelClass = $spec['model'];
        $column = $spec['column'];
        $relation = $spec['relation'];
        $alias = $spec['alias'];

        $owners = 0;
        $mismatches = 0;
        $updated = 0;
        $rows = [];

        // We use `withCount("{$relation} as {$alias}")` rather
        // than the bare `withCount($relation)`. The bare form
        // adds a subquery aliased to `{relation}_count`, which
        // for specs where the relation name maps 1:1 onto the
        // cached column name (every spec except `tracks.plays`,
        // where the source relation is `listens()` and the
        // cached column is `plays_count`) collides with the
        // column. The subquery then SHADOWS the original column
        // value when the model is hydrated -- both
        // `$owner->tracks_count` reads end up pointing at the
        // subquery result, so the comparison always says "no
        // mismatch" and the command silently does nothing. The
        // aliased form keeps the column and the subquery on
        // separate attributes.
        $modelClass::query()
            ->withCount("{$relation} as {$alias}")
            ->chunkById(
                $chunkSize,
                function ($chunk) use (
                    $column,
                    $alias,
                    $dryRun,
                    &$owners,
                    &$mismatches,
                    &$updated,
                    &$rows,
                ): void {
                    foreach ($chunk as $owner) {
                        $owners++;

                        $expected = (int) $owner->{$alias};
                        $actual = (int) $owner->{$column};

                        if ($expected === $actual) {
                            continue;
                        }

                        $mismatches++;
                        $rows[] = [
                            'id' => (int) $owner->getKey(),
                            'name' => $this->ownerName($owner),
                            'column' => $column,
                            'old' => $actual,
                            'new' => $expected,
                        ];

                        if ($dryRun) {
                            continue;
                        }

                        // Update the cached column directly with
                        // a query builder UPDATE so we don't have
                        // to set the attribute on the Eloquent
                        // instance (the withCount subquery is
                        // already stale once we save the row).
                        $owner->newQuery()
                            ->whereKey($owner->getKey())
                            ->update([$column => $expected]);
                        $updated++;
                    }
                },
                column: 'id',
            );

        if ($rows !== []) {
            $this->table(
                ['ID', 'Name', 'Column', 'Old', 'New'],
                $rows,
            );
        } else {
            $verb = $dryRun ? 'would check' : 'checked';
            $this->line(sprintf(
                '    %s %d row(s), 0 mismatches.',
                $verb,
                $owners,
            ));
        }

        return [$owners, $mismatches, $updated];
    }

    /**
     * Pick the most human-readable identifier on a model for
     * the report table. The four common attributes, in order
     * of preference: title (Playlist / Track), name (User),
     * username (User), slug (Track / Playlist). Falls back
     * to the primary key.
     */
    private function ownerName(Model $owner): string
    {
        foreach (['title', 'name', 'username', 'slug'] as $candidate) {
            if (isset($owner->{$candidate}) && (string) $owner->{$candidate} !== '') {
                return (string) $owner->{$candidate};
            }
        }

        return '#'.$owner->getKey();
    }

    /**
     * @param  list<string>  $valid
     * @return list<string>
     */
    private function parseOnly(string $only, array $valid): array
    {
        if (trim($only) === '') {
            return $valid;
        }

        $requested = array_values(array_filter(array_map(
            'trim',
            explode(',', $only),
        )));

        $invalid = array_values(array_diff($requested, $valid));
        if ($invalid !== []) {
            throw new \InvalidArgumentException(sprintf(
                'Unknown counter key(s): %s. Valid keys: %s.',
                implode(', ', $invalid),
                implode(', ', $valid),
            ));
        }

        return $requested;
    }

    /**
     * Every counter cache the system maintains. Each spec is
     * the single source of truth for:
     *   - the owner model class to walk
     *   - the cached counter column to compare + update
     *   - the relation method to use for the `withCount` subquery
     *   - the alias for that subquery (see the long comment in
     *     processSpec() for why the bare `{relation}_count` is
     *     unsafe: it shadows the cached column for every spec
     *     except `tracks.plays`)
     *   - a human-readable description for the report header
     *
     * To add a new counter to this command, append a spec here.
     * The same key is what `--only=` accepts.
     *
     * Note on the `plays` row: the cached column is
     * `plays_count` but the source relation is `listens()`
     * (table `listens`). That's a deliberate naming asymmetry
     * -- the user-facing label is "plays" (the count of play
     * events) but the underlying table is "listens" (one row
     * per deduped listen session). The spec keeps the two
     * pointers independent so the asymmetry is explicit and
     * not hidden behind a rename.
     *
     * @return array<string, array{model: class-string<Model>, column: string, relation: string, alias: string, description: string}>
     */
    private function specs(): array
    {
        return [
            'playlists.tracks' => [
                'model' => Playlist::class,
                'column' => 'tracks_count',
                'relation' => 'tracks',
                'alias' => 'recalculated_tracks',
                'description' => 'Tracks attached to each playlist (pivot: playlist_track).',
            ],
            'tracks.likes' => [
                'model' => Track::class,
                'column' => 'likes_count',
                'relation' => 'likes',
                'alias' => 'recalculated_likes',
                'description' => 'Likes on each track.',
            ],
            'tracks.reposts' => [
                'model' => Track::class,
                'column' => 'reposts_count',
                'relation' => 'reposts',
                'alias' => 'recalculated_reposts',
                'description' => 'Reposts of each track.',
            ],
            'tracks.comments' => [
                'model' => Track::class,
                'column' => 'comments_count',
                'relation' => 'comments',
                'alias' => 'recalculated_comments',
                'description' => 'Comments on each track.',
            ],
            'tracks.plays' => [
                'model' => Track::class,
                'column' => 'plays_count',
                'relation' => 'listens',
                'alias' => 'recalculated_listens',
                'description' => 'Play events on each track (source table: listens).',
            ],
            'personas.tracks' => [
                'model' => Persona::class,
                'column' => 'tracks_count',
                'relation' => 'tracks',
                'alias' => 'recalculated_user_tracks',
                'description' => 'Tracks owned by each persona.',
            ],
            'personas.followers' => [
                'model' => Persona::class,
                'column' => 'followers_count',
                'relation' => 'followers',
                'alias' => 'recalculated_followers',
                'description' => 'Personas following each persona (pivot: follows).',
            ],
            'personas.following' => [
                'model' => Persona::class,
                'column' => 'following_count',
                'relation' => 'following',
                'alias' => 'recalculated_following',
                'description' => 'Personas each persona follows (pivot: follows).',
            ],
        ];
    }
}
