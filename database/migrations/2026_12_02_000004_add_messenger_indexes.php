<?php

declare(strict_types=1);

use Cmgmyr\Messenger\Models\Models;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Indexes for the messenger tables.
 *
 * The package ships its migrations without any index, but the
 * messenger runs at least one query on EVERY page render -- the
 * unread-message count behind the header badge. Without these
 * indexes that count is a full table scan of `messages` joined
 * against `participants`.
 *
 *   messages.user_id     -- "messages not written by me"
 *   messages.thread_id   -- loading a conversation, latest first
 *   participants.user_id -- "my threads" / "my unread messages"
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table(Models::table('messages'), function (Blueprint $table): void {
            $table->index('user_id');
            $table->index('thread_id');
        });

        Schema::table(Models::table('participants'), function (Blueprint $table): void {
            $table->index('user_id');
            $table->index('thread_id');
        });
    }

    public function down(): void
    {
        Schema::table(Models::table('messages'), function (Blueprint $table): void {
            $table->dropIndex(['user_id']);
            $table->dropIndex(['thread_id']);
        });

        Schema::table(Models::table('participants'), function (Blueprint $table): void {
            $table->dropIndex(['user_id']);
            $table->dropIndex(['thread_id']);
        });
    }
};
