<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Create the `community_posts` table.
     *
     * A post lives inside one community, authored by one
     * user. Posts can be one of three `kind`s
     * (`text` / `image` / `link`), with a `link_url`
     * (for `link` posts), an optional `pinned_track_id`
     * and `pinned_article_id` (mutually exclusive -- a
     * post can pin a track OR an article, not both), an
     * optional `flair` (a short label rendered next to
     * the title, e.g. "Announcement" or "Question"), and
     * a markdown `body` (used by `text` posts and as
     * optional context for `image` / `link` posts).
     *
     * Counter caches:
     *  - `score` is the net upvotes minus downvotes. It
     *    is the single source of truth for "top" / "hot"
     *    sorts.
     *  - `upvotes_count` and `downvotes_count` are kept
     *    separately so we can compute the
     *    "controversial" sort without a SUM() / GROUP BY
     *    on the votes table.
     *  - `comments_count` is the number of non-removed
     *    comments on the post. The `last_activity_at`
     *    column is updated on every new comment (and is
     *    the sort key for the "active" feed, which we
     *    may add in a later phase).
     *
     * Mod state:
     *  - `is_pinned` keeps the post at the top of the
     *    community feed regardless of score.
     *  - `is_locked` prevents new comments (existing
     *    comments remain visible).
     *  - `removed_at` / `removed_by` are the soft-delete
     *    state for a mod-removed post. The post is still
     *    in the table so the mod log can reference it
     *    and the comment thread structure is preserved.
     */
    public function up(): void
    {
        Schema::create('community_posts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('community_id')
                ->constrained('communities')
                ->cascadeOnDelete();
            $table->foreignId('user_id')
                ->constrained('users')
                ->cascadeOnDelete();
            $table->string('title', 300)->nullable();
            $table->text('body')->nullable(); // markdown for text posts
            $table->string('kind', 10); // CommunityPostKind value
            $table->string('link_url', 2000)->nullable();
            // Pinned to a track or article. Both nullable,
            // and the application enforces "exactly one or
            // neither" -- the DB allows both to be null but
            // not both to be set in a CHECK-style constraint
            // (SQLite CHECK constraints aren't portable, so
            // we enforce in the model boot hook).
            $table->foreignId('pinned_track_id')
                ->nullable()
                ->constrained('tracks')
                ->nullOnDelete();
            $table->foreignId('pinned_article_id')
                ->nullable()
                ->constrained('articles')
                ->nullOnDelete();
            $table->string('flair', 64)->nullable();

            $table->integer('score')->default(0);
            $table->unsignedInteger('upvotes_count')->default(0);
            $table->unsignedInteger('downvotes_count')->default(0);
            $table->unsignedInteger('comments_count')->default(0);
            $table->timestamp('last_activity_at')->useCurrent();

            $table->boolean('is_pinned')->default(false);
            $table->boolean('is_locked')->default(false);
            $table->timestamp('removed_at')->nullable();
            $table->foreignId('removed_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->timestamps();

            // Hot / new / top feeds query by (community_id,
            // created_at) or (community_id, score).
            $table->index(['community_id', 'is_pinned', 'score']);
            $table->index(['community_id', 'created_at']);
            $table->index(['community_id', 'last_activity_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('community_posts');
    }
};
