<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Move every PUBLIC piece of content from the user account to the
 * persona.
 *
 * A persona is the identity the public sees; the account behind it
 * must not be evident anywhere on the site. So the content tables
 * stop pointing at `users` and point at `personas` instead:
 *
 *   tracks, playlists, comments, likes, reposts, events, articles,
 *   article_reposts, community_posts, community_comments,
 *   community_post_votes, community_comment_votes
 *
 * `follows` becomes persona -> persona (followers follow personas,
 * never accounts).
 *
 * What stays on the account: the play queue, the listens (who
 * listened, not who published), notifications, messages, community
 * membership / bans / moderation, teams and roles.
 *
 * The migration is data-preserving: every existing account gets a
 * persona that carries its current public profile, and every
 * existing row is re-pointed at the persona of the account that
 * owned it.
 */
return new class extends Migration
{
    /**
     * The content tables that gain a `persona_id` and lose their
     * `user_id`.
     *
     * @var array<int, string>
     */
    private const CONTENT_TABLES = [
        'tracks',
        'playlists',
        'comments',
        'likes',
        'reposts',
        'events',
        'articles',
        'article_reposts',
        'community_posts',
        'community_comments',
        'community_post_votes',
        'community_comment_votes',
    ];

    public function up(): void
    {
        $map = $this->createPersonasForUsers();

        foreach (self::CONTENT_TABLES as $table) {
            Schema::table($table, function (Blueprint $blueprint): void {
                $blueprint->foreignId('persona_id')
                    ->nullable()
                    ->after('id')
                    ->constrained('personas')
                    ->cascadeOnDelete();
            });

            $this->backfill($table, 'persona_id', 'user_id', $map);
        }

        $this->moveFollows($map);

        // The new indexes go in BEFORE the old columns leave: the
        // `unique(post_id, persona_id)` created here is what keeps the
        // `post_id` foreign key indexed once
        // `unique(post_id, user_id)` is dropped together with the
        // `user_id` column, so no replacement index has to be built.
        $this->addIndexes();
        $this->recount();

        foreach (self::CONTENT_TABLES as $table) {
            $this->dropColumns($table, ['user_id']);
        }
    }

    public function down(): void
    {
        foreach (self::CONTENT_TABLES as $table) {
            Schema::table($table, function (Blueprint $blueprint): void {
                $blueprint->foreignId('user_id')->nullable()->after('id')->constrained('users')->cascadeOnDelete();
            });

            DB::table($table)->update(['user_id' => DB::raw('(select created_by from personas where personas.id = '.$table.'.persona_id)')]);
        }

        Schema::table('follows', function (Blueprint $blueprint): void {
            $blueprint->foreignId('follower_id')->nullable()->after('id')->constrained('users')->cascadeOnDelete();
            $blueprint->foreignId('followed_id')->nullable()->after('follower_id')->constrained('users')->cascadeOnDelete();
        });

        DB::table('follows')->update([
            'follower_id' => DB::raw('(select created_by from personas where personas.id = follows.follower_persona_id)'),
            'followed_id' => DB::raw('(select created_by from personas where personas.id = follows.followed_persona_id)'),
        ]);

        foreach (self::CONTENT_TABLES as $table) {
            $this->dropColumns($table, ['persona_id']);
        }

        $this->dropColumns('follows', ['follower_persona_id', 'followed_persona_id']);
    }

    /**
     * Give every existing account a persona that carries its current
     * public profile, and make it the account's default.
     *
     * @return array<int, int> user id => persona id
     */
    private function createPersonasForUsers(): array
    {
        $map = [];
        $taken = DB::table('personas')->pluck('slug')->all();

        foreach (DB::table('users')->orderBy('id')->get() as $user) {
            $base = Str::slug((string) ($user->username ?: $user->name));
            $base = $base !== '' ? $base : 'persona';
            $slug = $base;
            $suffix = 1;

            while (in_array($slug, $taken, true)) {
                $slug = $base.'-'.(++$suffix);
            }

            $taken[] = $slug;

            $personaId = (int) DB::table('personas')->insertGetId([
                'name' => (string) $user->name,
                'slug' => $slug,
                'type' => 'artist',
                'bio' => $user->bio ?? null,
                'location' => $user->location ?? null,
                'avatar_path' => $user->avatar_path ?? null,
                'banner_path' => $user->banner_path ?? null,
                'is_verified' => false,
                'tracks_count' => 0,
                'followers_count' => 0,
                'following_count' => 0,
                'created_by' => $user->id,
                'created_at' => $user->created_at ?? now(),
                'updated_at' => $user->updated_at ?? now(),
            ]);

            DB::table('persona_members')->insert([
                'persona_id' => $personaId,
                'user_id' => $user->id,
                'role' => 'owner',
                'status' => 'active',
                'joined_at' => $user->created_at ?? now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('persona_ownership_history')->insert([
                'persona_id' => $personaId,
                'previous_owner_id' => null,
                'new_owner_id' => $user->id,
                'transferred_at' => $user->created_at ?? now(),
            ]);

            DB::table('users')->where('id', $user->id)->update(['default_persona_id' => $personaId]);

            $map[(int) $user->id] = $personaId;
        }

        return $map;
    }

    /**
     * Re-point every row of a table at the persona of the account
     * that used to own it. A row whose account no longer exists is
     * dropped (the foreign key would have cascaded it away anyway).
     *
     * @param  array<int, int>  $map
     */
    private function backfill(string $table, string $personaColumn, string $userColumn, array $map): void
    {
        DB::table($table)
            ->select(['id', $userColumn])
            ->orderBy('id')
            ->chunk(500, function ($rows) use ($table, $personaColumn, $userColumn, $map): void {
                foreach ($rows as $row) {
                    $personaId = $map[(int) $row->{$userColumn}] ?? null;

                    if ($personaId === null) {
                        DB::table($table)->where('id', $row->id)->delete();

                        continue;
                    }

                    DB::table($table)->where('id', $row->id)->update([$personaColumn => $personaId]);
                }
            });
    }

    /**
     * `follows` becomes persona -> persona.
     *
     * @param  array<int, int>  $map
     */
    private function moveFollows(array $map): void
    {
        Schema::table('follows', function (Blueprint $blueprint): void {
            $blueprint->foreignId('follower_persona_id')
                ->nullable()
                ->after('id')
                ->constrained('personas')
                ->cascadeOnDelete();
            $blueprint->foreignId('followed_persona_id')
                ->nullable()
                ->after('follower_persona_id')
                ->constrained('personas')
                ->cascadeOnDelete();
        });

        $seen = [];

        DB::table('follows')
            ->select(['id', 'follower_id', 'followed_id'])
            ->orderBy('id')
            ->chunk(500, function ($rows) use ($map, &$seen): void {
                foreach ($rows as $row) {
                    $follower = $map[(int) $row->follower_id] ?? null;
                    $followed = $map[(int) $row->followed_id] ?? null;

                    // A self-follow (both sides resolve to the same
                    // persona) or a row whose account is gone cannot
                    // exist in the new world.
                    if ($follower === null || $followed === null || $follower === $followed) {
                        DB::table('follows')->where('id', $row->id)->delete();

                        continue;
                    }

                    $key = $follower.':'.$followed;

                    if (isset($seen[$key])) {
                        DB::table('follows')->where('id', $row->id)->delete();

                        continue;
                    }

                    $seen[$key] = true;

                    DB::table('follows')->where('id', $row->id)->update([
                        'follower_persona_id' => $follower,
                        'followed_persona_id' => $followed,
                    ]);
                }
            });

        $this->dropColumns('follows', ['follower_id', 'followed_id']);
    }

    /**
     * Drop the given columns together with the foreign keys and the
     * indexes that use them.
     *
     * The order matters on EVERY driver:
     *
     *  1. the foreign keys that USE a dropped column go first -- SQLite
     *     and MySQL/MariaDB both refuse to drop such a column while the
     *     constraint is there;
     *  2. the indexes that NAME a dropped column go next. SQLite refuses
     *     to drop a column an index still names, and **MariaDB refuses
     *     too** (`SQLSTATE[42000]: 1072 Key column 'user_id' doesn't
     *     exist in table`) whenever the index spans MORE than the
     *     dropped column -- MySQL silently shrinks such an index, MariaDB
     *     does not. Dropping the indexes by hand is therefore the only
     *     portable way;
     *  3. a SURVIVING foreign key may RELY on one of those doomed
     *     indexes (InnoDB needs an index whose leftmost columns are the
     *     key's -- `community_post_votes_post_id_user_id_unique` is the
     *     only index of `post_id` there). Both MySQL and MariaDB then
     *     refuse the drop with `1553 Cannot drop index ...: needed in a
     *     foreign key constraint`, so a replacement index is created
     *     BEFORE the doomed one goes away;
     *  4. the columns are dropped in ONE `ALTER TABLE` -- MariaDB can
     *     drop two columns of the same composite index only when they go
     *     together.
     *
     * @param  array<int, string>  $columns
     */
    private function dropColumns(string $table, array $columns): void
    {
        $foreignKeys = Schema::getForeignKeys($table);

        foreach ($foreignKeys as $foreignKey) {
            if (array_intersect($foreignKey['columns'], $columns) === []) {
                continue;
            }

            Schema::table($table, function (Blueprint $blueprint) use ($foreignKey): void {
                // By COLUMNS, not by name: SQLite's grammar refuses to
                // drop a foreign key by name. Laravel derives the
                // conventional `{table}_{columns}_foreign` name.
                $blueprint->dropForeign($foreignKey['columns']);
            });
        }

        $survivingForeignKeys = array_values(array_filter(
            $foreignKeys,
            static fn (array $foreignKey): bool => array_intersect($foreignKey['columns'], $columns) === []
        ));

        $indexes = Schema::getIndexes($table);

        $doomed = array_values(array_filter(
            $indexes,
            static fn (array $index): bool => $index['name'] !== 'primary'
                && array_intersect($index['columns'], $columns) !== []
        ));

        if ($doomed !== []) {
            $doomedNames = array_column($doomed, 'name');

            $kept = array_values(array_filter(
                $indexes,
                static fn (array $index): bool => $index['name'] !== 'primary'
                    && ! in_array($index['name'], $doomedNames, true)
            ));

            foreach ($survivingForeignKeys as $foreignKey) {
                if ($this->hasCoveringIndex($kept, $foreignKey['columns'])) {
                    continue;
                }

                if (! $this->hasCoveringIndex($doomed, $foreignKey['columns'])) {
                    continue;
                }

                // The key would be left without an index once the
                // doomed one is gone -- give it a replacement first.
                $name = $this->supportIndexName($table, $foreignKey['columns'], $indexes);

                Schema::table($table, function (Blueprint $blueprint) use ($foreignKey, $name): void {
                    $blueprint->index($foreignKey['columns'], $name);
                });

                $kept[] = ['name' => $name, 'columns' => $foreignKey['columns']];
            }

            foreach ($doomed as $index) {
                Schema::table($table, function (Blueprint $blueprint) use ($index): void {
                    $blueprint->dropIndex($index['name']);
                });
            }
        }

        Schema::table($table, function (Blueprint $blueprint) use ($columns): void {
            $blueprint->dropColumn($columns);
        });
    }

    /**
     * Whether one of the given indexes can serve a foreign key on the
     * given columns -- InnoDB needs them as the LEFTMOST prefix.
     *
     * @param  array<int, array{name: string, columns: array<int, string>}>  $indexes
     * @param  array<int, string>  $columns
     */
    private function hasCoveringIndex(array $indexes, array $columns): bool
    {
        foreach ($indexes as $index) {
            $indexColumns = array_values($index['columns']);

            if (count($indexColumns) < count($columns)) {
                continue;
            }

            if (array_slice($indexColumns, 0, count($columns)) === $columns) {
                return true;
            }
        }

        return false;
    }

    /**
     * A deterministic, unique and <= 64 character name for the index
     * that keeps a surviving foreign key usable.
     *
     * @param  array<int, string>  $columns
     * @param  array<int, array{name: string, columns: array<int, string>}>  $indexes
     */
    private function supportIndexName(string $table, array $columns, array $indexes): string
    {
        $name = $table.'_'.implode('_', $columns).'_support_index';

        if (strlen($name) > 64) {
            $name = substr($table, 0, 40).'_'.substr(md5($name), 0, 16).'_support_index';
        }

        $taken = array_column($indexes, 'name');

        return in_array($name, $taken, true) ? $name.'_'.substr(md5($name), 0, 8) : $name;
    }

    /**
     * The indexes the persona-keyed tables need.
     */
    private function addIndexes(): void
    {
        Schema::table('tracks', function (Blueprint $blueprint): void {
            $blueprint->index(['persona_id', 'created_at']);
        });

        Schema::table('playlists', function (Blueprint $blueprint): void {
            $blueprint->index(['persona_id', 'created_at']);
        });

        Schema::table('articles', function (Blueprint $blueprint): void {
            $blueprint->index(['persona_id', 'created_at']);
        });

        Schema::table('events', function (Blueprint $blueprint): void {
            $blueprint->index(['persona_id', 'starts_at']);
        });

        Schema::table('likes', function (Blueprint $blueprint): void {
            $blueprint->unique(['persona_id', 'track_id']);
        });

        Schema::table('reposts', function (Blueprint $blueprint): void {
            $blueprint->unique(['persona_id', 'track_id']);
        });

        Schema::table('article_reposts', function (Blueprint $blueprint): void {
            $blueprint->unique(['persona_id', 'article_id']);
        });

        Schema::table('follows', function (Blueprint $blueprint): void {
            $blueprint->unique(['follower_persona_id', 'followed_persona_id']);
            $blueprint->index('followed_persona_id');
        });

        Schema::table('community_post_votes', function (Blueprint $blueprint): void {
            $blueprint->unique(['post_id', 'persona_id']);
        });

        Schema::table('community_comment_votes', function (Blueprint $blueprint): void {
            $blueprint->unique(['comment_id', 'persona_id']);
        });
    }

    /**
     * Recompute the persona counter caches from the rows that are
     * actually there -- the account counters were maintained by
     * model events and may already have drifted.
     */
    private function recount(): void
    {
        DB::table('personas')->update([
            'tracks_count' => DB::raw('(select count(*) from tracks where tracks.persona_id = personas.id)'),
            'followers_count' => DB::raw('(select count(*) from follows where follows.followed_persona_id = personas.id)'),
            'following_count' => DB::raw('(select count(*) from follows where follows.follower_persona_id = personas.id)'),
        ]);
    }
};
