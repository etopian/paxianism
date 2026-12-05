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

        foreach (self::CONTENT_TABLES as $table) {
            $this->dropColumns($table, ['user_id']);
        }

        $this->addIndexes();
        $this->recount();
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
     * The foreign keys that use a dropped column are removed first on
     * every driver: SQLite refuses to drop such a column, and MySQL
     * refuses with "needed in a foreign key constraint" as well.
     *
     * The INDEXES are only removed by hand on SQLite, which refuses to
     * drop a column an index still names. MySQL does not need it -- it
     * shrinks or drops those indexes itself -- and it actively REFUSES
     * when the index is still needed by a foreign key that survives the
     * drop (`SQLSTATE[HY000]: 1553 Cannot drop index
     * 'community_post_votes_post_id_user_id_unique': needed in a foreign
     * key constraint`). Dropping the column afterwards leaves the
     * surviving key with a usable index either way.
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
                $blueprint->dropForeign($foreignKey['columns']);
            });
        }

        $dropIndexesByHand = Schema::getConnection()->getDriverName() === 'sqlite';

        foreach ($dropIndexesByHand ? Schema::getIndexes($table) : [] as $index) {
            if ($index['name'] === 'primary') {
                continue;
            }

            if (array_intersect($index['columns'], $columns) === []) {
                continue;
            }

            Schema::table($table, function (Blueprint $blueprint) use ($index): void {
                $blueprint->dropIndex($index['name']);
            });
        }

        Schema::table($table, function (Blueprint $blueprint) use ($columns): void {
            foreach ($columns as $column) {
                $blueprint->dropColumn($column);
            }
        });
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
