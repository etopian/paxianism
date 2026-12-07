<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Add an `is_downloadable` flag to the tracks table.
 *
 * The flag is owned by the uploader and exposed in the
 * edit track modal's "Advanced" tab. When true, the
 * track card's "More" dropdown shows a "Download" entry
 * that streams the audio file with a
 * `Content-Disposition: attachment` header so the
 * browser saves it to disk.
 *
 * Default is `true` (matches SoundCloud, and
 * backwards-compat: every track uploaded before this
 * column existed is downloadable by default so the
 * feature is opt-OUT, not opt-in, from the user's
 * perspective).
 *
 * Idempotent: the column guard skips the create when
 * it already exists so re-running the migration on
 * a partially-applied DB is safe.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('tracks', 'is_downloadable')) {
            Schema::table('tracks', function (Blueprint $table): void {
                $table->boolean('is_downloadable')->default(true)->after('is_public');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('tracks', 'is_downloadable')) {
            Schema::table('tracks', function (Blueprint $table): void {
                $table->dropColumn('is_downloadable');
            });
        }
    }
};
