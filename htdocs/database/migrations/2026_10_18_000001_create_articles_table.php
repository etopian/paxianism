<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Create the `articles` table for the
     * long-form Article content type. The
     * user said: "add a artcile content
     * type that is related to a track, a
     * track can have one or more
     * articles." This is the corresponding
     * table.
     *
     * Articles are markdown documents
     * written by a User, optionally pinned
     * to a Track (the `track_id` FK is
     * nullable). The optional track is
     * rendered as an embedded player at
     * the top of the article -- a "this
     * article is about / accompanies this
     * track" affordance.
     *
     * The body is stored twice: the
     * original `body_markdown` (for
     * re-editing) and the rendered
     * `body_html` (cached at save time so
     * the read view doesn't re-render on
     * every request). Markdown rendering
     * is a synchronous `league/commonmark`
     * call -- ~1ms for typical post sizes
     * -- so caching the result is purely
     * a perf optimisation, not a
     * correctness requirement.
     *
     * Articles can be just text, just
     * images, or a combination. The
     * `body_markdown` is the canonical
     * source: a text-only article has
     * markdown with no images; an
     * image-only article has only
     * `![]()` image links; a combination
     * has both. The `cover_image_path`
     * is for the article's listing card
     * (the OG-style thumbnail) and is
     * optional -- articles with no cover
     * show a typographic title card
     * instead.
     *
     * Counter caches mirror the track
     * pattern: `comments_count` and
     * `reposts_count` are incremented /
     * decremented in the model boot
     * hooks so the read views never have
     * to issue COUNT(*) queries.
     */
    public function up(): void
    {
        Schema::create('articles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // Track is OPTIONAL: an article can stand
            // alone without being tied to a track. The
            // FK uses `nullOnDelete` rather than
            // `cascadeOnDelete` so deleting a track
            // doesn't delete the article -- the
            // article body remains, just with the
            // embedded track player card removed (the
            // view handles a null track_id by skipping
            // the player section).
            $table->foreignId('track_id')->nullable()->constrained()->nullOnDelete();
            $table->string('slug')->unique();
            $table->string('title', 255)->nullable();
            $table->text('body_markdown')->nullable();
            $table->mediumText('body_html')->nullable();
            $table->string('cover_image_path')->nullable();
            $table->boolean('is_public')->default(true);
            $table->unsignedInteger('reposts_count')->default(0);
            $table->unsignedInteger('comments_count')->default(0);
            $table->timestamps();

            // Listing queries: "all my articles,
            // latest first" and "articles tied to
            // this track, latest first". The first
            // covers the profile page's Articles
            // tab; the second is for the track page
            // showing all articles that reference
            // this track. Both are kept narrow
            // (single column, no includes) so the
            // SQLite planner can use them as a
            // range scan.
            $table->index(['user_id', 'created_at']);
            $table->index(['track_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('articles');
    }
};
