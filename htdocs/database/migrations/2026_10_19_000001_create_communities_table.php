<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Create the `communities` table.
     *
     * A community is a top-level public or private
     * container for posts, comments, and votes -- a
     * Reddit-style subreddit. Each community has an owner
     * (a User) and a settings JSON column that holds the
     * per-community feature toggles (text/image/link posts
     * enabled, voting enabled, etc.).
     *
     * The communities table does NOT use soft deletes
     * because we hard-delete via the file-loss audit
     * pattern (see `App\Livewire\Communities\Actions\
     * DeleteCommunity`). Soft-deletes here would leave
     * orphan `community_members` / `community_posts` rows
     * hanging off a hidden community, which complicates
     * the discover / search pages. The owner has to delete
     * the community explicitly; we never auto-delete.
     *
     * The `subscribers_count` is a counter cache maintained
     * in the `CommunityMember` boot hooks
     * (`created` / `deleted` events) so the community
     * sidebar can render the count without a COUNT(*)
     * query.
     */
    public function up(): void
    {
        Schema::create('communities', function (Blueprint $table): void {
            $table->id();
            $table->string('slug', 80)->unique();
            $table->string('name', 80);
            $table->string('description', 500)->nullable();
            // The owner. The owner's row in `community_members`
            // is created at the same time as the community
            // itself, with role = 'owner', in a single
            // transaction.
            $table->foreignId('owner_id')
                ->constrained('users')
                ->cascadeOnDelete();
            // `is_private` is reserved for a future feature;
            // the MVP treats all communities as public. The
            // column exists so the schema doesn't need a
            // migration when private communities ship.
            $table->boolean('is_private')->default(false);
            // JSON column. The keys are typed accessors on
            // the Community model (allowTextPosts() etc.)
            // so views never have to remember the key
            // names. The defaults below match the keys in
            // `Community::defaultSettings()`.
            $table->json('settings');
            $table->unsignedInteger('subscribers_count')->default(0);
            $table->timestamps();

            // Sorted by subscribers_count DESC for the
            // discover page (list of all communities).
            $table->index('subscribers_count');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('communities');
    }
};
