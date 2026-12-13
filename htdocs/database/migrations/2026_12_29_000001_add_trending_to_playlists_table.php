<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add the TRENDING flag to the albums.
     *
     * An album is a `playlists` row with the `is_album` flag, and
     * the "Hear what's trending" row at the top of the front page
     * is curated by an administrator -- exactly like the promoted
     * tracks (`tracks.is_promoted` / `tracks.promoted_position`).
     *
     *  - `is_trending` -- whether the album appears in the row. Only
     *    an ALBUM can be flagged (the action and the policy refuse a
     *    playlist), and only a PUBLIC one (the row renders the
     *    cover, the title and the artist).
     *  - `trending_position` -- its place in the curated list. The
     *    column is NULLABLE: an album that is not trending has no
     *    place in it (and `NULL` sorts last, so an un-flagged album
     *    never jumps to the top by accident).
     *
     * The administrator curates the list on `/admin/trending`
     * (add / remove / drag & drop); the order is written here.
     */
    public function up(): void
    {
        Schema::table('playlists', function (Blueprint $table): void {
            $table->boolean('is_trending')->default(false)->after('is_album');
            $table->unsignedInteger('trending_position')->nullable()->after('is_trending');

            // The front page and the explore page read the trending
            // albums in that order -- the index keeps the query off
            // a sort.
            $table->index(['is_trending', 'trending_position']);
        });
    }

    public function down(): void
    {
        Schema::table('playlists', function (Blueprint $table): void {
            $table->dropIndex(['is_trending', 'trending_position']);
            $table->dropColumn(['is_trending', 'trending_position']);
        });
    }
};
