<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Add a `lyrics` column to the tracks table.
 *
 * The lyrics are plain text (the user pastes them in), owned
 * by the uploader and edited in the edit track modal's
 * "Lyrics" tab. They are shown in a modal on the track page
 * (behind the "Lyrics" button next to the Follow button) and
 * from a button on the track card.
 *
 * Nullable: a track without lyrics simply has none, and the
 * modal says so.
 *
 * Idempotent: the column guard skips the create when it
 * already exists so re-running the migration on a
 * partially-applied DB is safe.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('tracks', 'lyrics')) {
            Schema::table('tracks', function (Blueprint $table): void {
                $table->text('lyrics')->nullable()->after('description');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('tracks', 'lyrics')) {
            Schema::table('tracks', function (Blueprint $table): void {
                $table->dropColumn('lyrics');
            });
        }
    }
};
