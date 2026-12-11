<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The opaque key the audio stream is addressed by.
 *
 * `GET /audio/{track:stream_key}` used to be `GET /audio/{track:slug}`,
 * and a slug is derived from the title -- so anybody could walk the
 * catalogue by guessing names (and the sitemap hands out every public
 * track page anyway). The stream key is 40 random hex characters: it
 * cannot be guessed, and it is not derivable from anything public.
 *
 * It is NOT a secret that authorizes anything: the visibility rule
 * still lives in `AudioStreamController::visibilityDenial()`, and the URL
 * itself is signed. It only removes the "guess the URL" step.
 *
 * The column stays NULLABLE in the database (a row that could not be
 * backfilled must not break the migration), but every write path fills
 * it -- `Track`'s `saving` hook generates one whenever it is empty.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tracks', function (Blueprint $table): void {
            $table->string('stream_key', 64)->nullable()->unique()->after('slug');
        });

        // Backfill the rows that already exist. Done row by row (and
        // not with a single UPDATE) because every key has to be
        // DIFFERENT -- the unique index would reject a constant.
        DB::table('tracks')
            ->whereNull('stream_key')
            ->select('id')
            ->chunkById(200, function ($rows): void {
                foreach ($rows as $row) {
                    DB::table('tracks')
                        ->where('id', $row->id)
                        ->update(['stream_key' => bin2hex(random_bytes(20))]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('tracks', function (Blueprint $table): void {
            $table->dropUnique(['stream_key']);
            $table->dropColumn('stream_key');
        });
    }
};
