<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Create the `community_mod_log` table.
     *
     * Audit trail for every state-changing action a
     * mod takes on a community. Every row corresponds
     * to a single CommunityModAction enum value.
     *
     * `target_type` and `target_id` are a polymorphic
     * pair that points at the thing that was acted on
     * (e.g. `post` -> `community_posts.id`,
     * `comment` -> `community_comments.id`, `user` ->
     * `users.id` for bans). The mod-log view joins on
     * these to render a human-readable description of
     * each action ("Pinned post #42 'My first post' by
     *
     * @alice").
     *
     * `reason` is optional free text. For bans, the
     * same text is also written to the `community_bans`
     * row, so the reason is in both places.
     *
     * The table is append-only -- we never UPDATE or
     * DELETE rows. A future artisan command
     * (`community:prune-modlog`) can archive rows
     * older than 6 months if the table grows too
     * large.
     */
    public function up(): void
    {
        Schema::create('community_mod_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('community_id')
                ->constrained('communities')
                ->cascadeOnDelete();
            $table->foreignId('actor_id')
                ->constrained('users')
                ->cascadeOnDelete();
            // The action enum value (string).
            $table->string('action', 40);
            // Polymorphic target. target_type is a short
            // string ('post' / 'comment' / 'user' /
            // 'settings'); target_id is the row's PK.
            $table->string('target_type', 20)->nullable();
            $table->unsignedBigInteger('target_id')->nullable();
            $table->string('reason', 500)->nullable();
            $table->timestamp('created_at')->useCurrent();

            // For the mod-log page (read by mods):
            // sorted by (community_id, created_at DESC).
            $table->index(['community_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('community_mod_logs');
    }
};
