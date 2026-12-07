<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add the `is_promoted` flag to the tracks table.
     *
     * A PROMOTED track is the one an administrator puts on the front
     * page of the logged-out site: the visitors who are not signed in
     * see ONLY the promoted tracks (the signed-in feed keeps showing
     * the latest tracks).
     *
     * The flag is a plain boolean with a `false` default, so every
     * existing track is un-promoted and the logged-out front page
     * starts out empty until an administrator curates it.
     */
    public function up(): void
    {
        Schema::table('tracks', function (Blueprint $table): void {
            $table->boolean('is_promoted')->default(false)->after('is_public');

            // The logged-out front page queries the promoted tracks
            // only -- the index keeps that query off a full scan.
            $table->index('is_promoted');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('tracks', function (Blueprint $table): void {
            $table->dropIndex(['is_promoted']);
            $table->dropColumn('is_promoted');
        });
    }
};
