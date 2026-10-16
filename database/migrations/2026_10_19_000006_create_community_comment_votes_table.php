<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Create the `community_comment_votes` table.
     *
     * Same pattern as `community_post_votes`: one row
     * per (user, comment) with a `value` of `-1` or
     * `+1`. The CommunityCommentVote model boot hook
     * maintains the `community_comments.score` and
     * `upvotes_count` / `downvotes_count` counter
     * caches in `created` / `updated` / `deleted`
     * listeners.
     */
    public function up(): void
    {
        Schema::create('community_comment_votes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('comment_id')
                ->constrained('community_comments')
                ->cascadeOnDelete();
            $table->foreignId('user_id')
                ->constrained('users')
                ->cascadeOnDelete();
            $table->smallInteger('value'); // -1 or +1

            $table->unique(['comment_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('community_comment_votes');
    }
};
