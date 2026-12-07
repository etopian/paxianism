<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Create the `community_members` pivot table.
     *
     * Rows represent a user's membership in a community
     * with a specific role. Subscribers without a special
     * role are stored as `role = 'member'` (the default).
     * Owners / Admins / Moderators have their role set on
     * this row.
     *
     * The (community_id, user_id) unique index is the
     * source of truth for "is this user subscribed to this
     * community?" -- a duplicate subscribe is rejected at
     * the DB level, and the CommunityMember model boot
     * hook relies on this constraint to fire the
     * `created` / `deleted` events exactly once per
     * subscribe / unsubscribe.
     *
     * Counter cache: `communities.subscribers_count` is
     * maintained in the `created` / `deleted` listeners on
     * this model (see `App\Models\CommunityMember::boot`).
     */
    public function up(): void
    {
        Schema::create('community_members', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('community_id')
                ->constrained('communities')
                ->cascadeOnDelete();
            $table->foreignId('user_id')
                ->constrained('users')
                ->cascadeOnDelete();
            // Stored as a string matching the CommunityRole
            // enum's value. We use a string column (not
            // an integer) so the row is human-readable
            // when inspected directly (e.g. via
            // tinker / psql).
            $table->string('role', 20);
            $table->timestamp('joined_at')->useCurrent();

            $table->unique(['community_id', 'user_id']);
            // For "list all moderators of community X" lookups.
            $table->index(['community_id', 'role']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('community_members');
    }
};
