<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add `created_at` (and only `created_at` --
     * no `updated_at`) to the two vote tables.
     *
     * The original migration
     * (`2026_10_19_000004_create_community_post_votes_table.php`)
     * omitted `timestamps()` because the vote
     * model had `$timestamps = false`. After
     * Eloquent's `updated` boot listener proved
     * useful for swapping the score when a user
     * changes their vote direction (+1 -> -1 or
     * vice versa), the model now uses the
     * default timestamps, so the table needs
     * `created_at`.
     *
     * We do NOT add `updated_at` -- the
     * "wasChanged('value')" check on the
     * `updated` listener doesn't require a
     * column; it reads the original attribute
     * from the model. The
     * `CommunityPostVote::UPDATED_AT = null`
     * constant tells Eloquent to skip writing
     * that column.
     */
    public function up(): void
    {
        Schema::table('community_post_votes', function (Blueprint $table): void {
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::table('community_comment_votes', function (Blueprint $table): void {
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::table('community_post_votes', function (Blueprint $table): void {
            $table->dropColumn('created_at');
        });

        Schema::table('community_comment_votes', function (Blueprint $table): void {
            $table->dropColumn('created_at');
        });
    }
};
