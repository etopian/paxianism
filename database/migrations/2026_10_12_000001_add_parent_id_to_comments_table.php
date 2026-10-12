<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add `parent_id` to the comments table for threaded comments.
     *
     * A comment with `parent_id IS NULL` is a top-level comment
     * on a track; a comment with a non-null `parent_id` is a
     * reply to another comment on the same track. The FK uses
     * `cascadeOnDelete()` so deleting a parent comment removes
     * its replies — this matches the existing `cascadeOnDelete()`
     * pattern on the `track_id` FK (deleting a track already
     * cascades to its comments) and keeps the invariant simple:
     * "if the parent is gone, the reply is meaningless, so drop
     * it".
     *
     * We don't constrain "parent must be on the same track" at
     * the DB level — the composer always passes a parent that
     * belongs to the same track, and the action layer
     * (`App\Livewire\Actions\PostComment::post`) double-checks
     * that the parent's `track_id` matches `$track->id` before
     * allowing a reply. Cross-track references would let a
     * commenter pull a reply out of one thread into another,
     * which is a UI footgun the Livewire surface should never
     * let happen. The check is at the app layer because the
     * project standard is to keep cross-row invariants out of
     * migrations (see AGENTS.md: "Migrations are schema, not
     * policy").
     *
     * Indexes:
     *   - The existing `(track_id, created_at)` index covers
     *     "all comments on this track" (the path the
     *     `#[Computed] comments` takes). Adding a `(parent_id,
     *     created_at)` index would help "all replies to this
     *     parent" — but for the current shape (replies are
     *     loaded via the `replies()` HasMany which is a `where
     *     parent_id = ?` lookup, used at most a handful of
     *     times per track page render) the table scan over a
     *     `comments` set already constrained by `track_id` is
     *     fast enough. If a track accumulates thousands of
     *     replies later, add the index then; the migrations
     *     folder is append-only and SQLite (the dev DB) treats
     *     index additions as cheap rebuilds.
     */
    public function up(): void
    {
        Schema::table('comments', function (Blueprint $table): void {
            $table->foreignId('parent_id')
                ->nullable()
                ->after('timestamp_ms')
                ->constrained('comments')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('comments', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('parent_id');
        });
    }
};
