<?php

declare(strict_types=1);

use Cmgmyr\Messenger\Models\Models;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Threads table for cmgmyr/messenger.
 *
 * Published from the package (`vendor:publish --tag=migrations`) and
 * folded into a single migration with the `subject` column made
 * nullable: a one-to-one conversation between two people has no
 * title, and the UI derives the displayed name from the other
 * participant instead of inventing a subject.
 *
 * The table name still goes through `Models::table()` so a custom
 * `messenger.threads_table` keeps working.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create(Models::table('threads'), function (Blueprint $table): void {
            $table->increments('id');
            $table->string('subject')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(Models::table('threads'));
    }
};
