<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Create the `article_reposts` table.
     * Mirrors the `reposts` table pattern
     * (one row per (user, article) pair)
     * rather than going polymorphic so the
     * relationship is explicit in the
     * schema and the indexes are narrow.
     *
     * The user said: "The article card
     * should also [allow] any user to
     * repost articles from another user
     * to their own articles tab." A
     * repost is a record that the
     * `user_id` (reposter) has chosen to
     * surface the `article_id` (original)
     * in their own articles tab. The
     * view layer renders reposts as if
     * they were authored articles, with
     * an "Original by @username" tag
     * pointing back at the source.
     *
     * The composite UNIQUE
     * (user_id, article_id) prevents
     * duplicate reposts from the same
     * user. The model boot hook
     * additionally prevents self-reposts
     * (the unique constraint alone
     * wouldn't catch them).
     */
    public function up(): void
    {
        Schema::create('article_reposts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('article_id')->constrained()->cascadeOnDelete();
            $table->timestamp('created_at')->useCurrent();

            // Composite unique: one repost per
            // (user, article) pair. The model
            // also enforces no-self-reposts at
            // boot time (the unique constraint
            // wouldn't catch a user reposting
            // their own article because the
            // (user_id, article_id) pair is
            // distinct from (article.user_id,
            // article.id)).
            $table->unique(['user_id', 'article_id']);

            // Listing index: "all reposts of this
            // article, latest first" -- for the
            // reposts counter cache lookup and
            // for any future "X people reposted
            // this" UI.
            $table->index(['article_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('article_reposts');
    }
};
