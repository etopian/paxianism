<?php

declare(strict_types=1);

use Cmgmyr\Messenger\Models\Models;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Messages table for cmgmyr/messenger.
 *
 * One row per message. `user_id` is the author; `thread_id` points
 * at the conversation it belongs to.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create(Models::table('messages'), function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('thread_id');
            $table->unsignedInteger('user_id');
            $table->text('body');
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(Models::table('messages'));
    }
};
