<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * One queue per user (a "now playing" / "up next" list that
     * backs the persistent global player). Each row is one track
     * in the user's queue; `position` orders them. Unique on
     * (user_id, track_id) so re-adding a track that's already
     * queued is a no-op rather than a duplicate.
     *
     * Cascade on user_id: a deleted user drops their queue.
     * Cascade on track_id: a track deleted by its owner is
     * removed from every user's queue automatically.
     */
    public function up(): void
    {
        Schema::create('play_queue_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('track_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('position');
            $table->timestamps();

            $table->unique(['user_id', 'track_id']);
            $table->index(['user_id', 'position']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('play_queue_items');
    }
};
