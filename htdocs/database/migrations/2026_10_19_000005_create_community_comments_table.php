<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Create the `community_comments` table.
     *
     * Threaded comments on a community post. `parent_id`
     * is nullable: a NULL parent means the comment is a
     * top-level reply to the post; a non-NULL parent
     * means it's a reply to another comment. We support
     * one level of `parent_id` -- a comment has at most
     * one parent -- but a `depth` column caches the
     * depth of the comment in the thread (1 = top-level,
     * 2 = reply to top-level, etc.) so the read view
     * doesn't need a recursive query to indent replies.
     *
     * `depth` is computed at save time from the parent
     * chain and clamped to `settings.comment_max_depth`
     * (default 5). Enforced in the model boot hook
     * because SQLite CHECK constraints aren't portable
     * across MySQL / PostgreSQL.
     *
     * Counter caches: `score`, `upvotes_count`,
     * `downvotes_count` mirror the post fields; same
     * vote model boot-hook pattern.
     *
     * `removed_at` / `removed_by` are the soft-delete
     * state for a mod-removed comment. The body is
     * still in the table (so a mod can un-remove it and
     * restore the original text) but the read view
     * shows "[removed]" instead.
     */
    public function up(): void
    {
        Schema::create('community_comments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('post_id')
                ->constrained('community_posts')
                ->cascadeOnDelete();
            $table->foreignId('user_id')
                ->constrained('users')
                ->cascadeOnDelete();
            $table->foreignId('parent_id')
                ->nullable()
                ->constrained('community_comments')
                ->cascadeOnDelete();
            $table->text('body');
            $table->unsignedSmallInteger('depth')->default(1);

            $table->integer('score')->default(0);
            $table->unsignedInteger('upvotes_count')->default(0);
            $table->unsignedInteger('downvotes_count')->default(0);

            $table->timestamp('removed_at')->nullable();
            $table->foreignId('removed_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->timestamps();

            // The two main read queries are:
            //   "all comments on post X" (sort by score
            //     DESC, created_at ASC) -- indexed by
            //     (post_id, score).
            //   "all replies to comment Y" (sort by
            //     created_at ASC) -- indexed by
            //     (parent_id, created_at).
            $table->index(['post_id', 'score']);
            $table->index(['parent_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('community_comments');
    }
};
