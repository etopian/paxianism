<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tighten the persona layer.
 *
 *  1. The `persona_id` columns are NOT NULL: every piece of public
 *     content belongs to a persona, always.
 *  2. The public profile columns leave the `users` table. A persona
 *     carries the display name the public sees, the slug, the bio,
 *     the location, the avatar and the banner; the account keeps
 *     only what logging in needs (name, email, password) plus its
 *     internal handle (`username`), teams, roles and the quota.
 */
return new class extends Migration
{
    /**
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
        foreach (self::CONTENT_TABLES as $table) {
            Schema::table($table, function (Blueprint $blueprint): void {
                $blueprint->unsignedBigInteger('persona_id')->nullable(false)->change();
            });
        }

        Schema::table('follows', function (Blueprint $blueprint): void {
            $blueprint->unsignedBigInteger('follower_persona_id')->nullable(false)->change();
            $blueprint->unsignedBigInteger('followed_persona_id')->nullable(false)->change();
        });

        Schema::table('users', function (Blueprint $blueprint): void {
            $blueprint->dropColumn([
                'bio',
                'location',
                'avatar_path',
                'banner_path',
                'tracks_count',
                'followers_count',
                'following_count',
            ]);
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $blueprint): void {
            $blueprint->text('bio')->nullable();
            $blueprint->string('location')->nullable();
            $blueprint->string('avatar_path')->nullable();
            $blueprint->string('banner_path')->nullable();
            $blueprint->unsignedInteger('tracks_count')->default(0);
            $blueprint->unsignedInteger('followers_count')->default(0);
            $blueprint->unsignedInteger('following_count')->default(0);
        });

        foreach (self::CONTENT_TABLES as $table) {
            Schema::table($table, function (Blueprint $blueprint): void {
                $blueprint->unsignedBigInteger('persona_id')->nullable()->change();
            });
        }

        Schema::table('follows', function (Blueprint $blueprint): void {
            $blueprint->unsignedBigInteger('follower_persona_id')->nullable()->change();
            $blueprint->unsignedBigInteger('followed_persona_id')->nullable()->change();
        });
    }
};
