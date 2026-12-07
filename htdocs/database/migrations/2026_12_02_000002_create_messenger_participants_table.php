<?php

declare(strict_types=1);

use Cmgmyr\Messenger\Models\Models;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Participants table for cmgmyr/messenger.
 *
 * One row per (thread, user). `last_read` is the marker the
 * messenger uses to work out which messages a user has not seen yet
 * -- it is what drives the unread badge in the header.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create(Models::table('participants'), function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('thread_id');
            $table->unsignedInteger('user_id');
            $table->timestamp('last_read')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(Models::table('participants'));
    }
};
