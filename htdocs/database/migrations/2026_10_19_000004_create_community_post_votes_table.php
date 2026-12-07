<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Create the `community_post_votes` table.
     *
     * One row per (user, post) with a `value` of `-1`
     * (downvote) or `+1` (upvote). The unique
     * (post_id, user_id) index enforces "one vote per
     * user per post".
     *
     * The model `App\Models\CommunityPostVote` is the
     * single source of truth for the
     * `community_posts.score` counter cache. The model's
     * `created` / `updated` / `deleted` listeners
     * recompute the score in a single transaction:
     *
     *  - `created`: increment `score` by `value`,
     *    increment `upvotes_count` or `downvotes_count`
     *    by 1.
     *  - `updated` (the user changed their vote from +1
     *    to -1 or vice versa): the delta is
     *    `new - old`, applied to `score`; the up/down
     *    counts are swapped.
     *  - `deleted` (the user removed their vote):
     *    decrement `score` by `value`, decrement the
     *    matching up/down count.
     *
     * We use `value` (not a boolean) because the
     * upgrade path is to allow 0 ("no vote") rows
     * without changing the schema. Today, "no vote"
     * simply means "no row".
     */
    public function up(): void
    {
        Schema::create('community_post_votes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('post_id')
                ->constrained('community_posts')
                ->cascadeOnDelete();
            $table->foreignId('user_id')
                ->constrained('users')
                ->cascadeOnDelete();
            $table->smallInteger('value'); // -1 or +1

            $table->unique(['post_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('community_post_votes');
    }
};
