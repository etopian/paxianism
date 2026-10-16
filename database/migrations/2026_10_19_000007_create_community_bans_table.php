<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Create the `community_bans` table.
     *
     * Per-community user bans. A ban prevents the user
     * from posting, commenting, or voting in the
     * community. They can still VIEW the community.
     *
     * `expires_at` is nullable: a NULL expiry means a
     * permanent ban. A non-NULL expiry is a temporary
     * ban that auto-expires -- the application code
     * (the `Community::userIsBanned()` helper) treats
     * an expired row as "not banned".
     *
     * `reason` is optional free text the mod enters
     * when banning. The text is also written to the
     * mod log so the ban is auditable in two places.
     *
     * There is no unique (community_id, user_id) index
     * because a user can be banned, unbanned, and
     * banned again (each ban is a new row). The
     * "current ban" is the most recent non-expired
     * row for the (community, user) pair.
     */
    public function up(): void
    {
        Schema::create('community_bans', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('community_id')
                ->constrained('communities')
                ->cascadeOnDelete();
            $table->foreignId('user_id')
                ->constrained('users')
                ->cascadeOnDelete();
            $table->foreignId('banned_by')
                ->constrained('users')
                ->cascadeOnDelete();
            $table->string('reason', 500)->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['community_id', 'user_id']);
            $table->index('expires_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('community_bans');
    }
};
