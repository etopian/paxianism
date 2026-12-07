<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Turn a playlist into an ALBUM.
     *
     * An album is a release: a fixed tracklist with a cover and
     * a release date. A playlist is a curation: the owner can
     * reshuffle it whenever they like.
     *
     * The two share everything else -- the tracks, the pivot,
     * the visibility, the cover -- so an album lives in the SAME
     * table as a playlist instead of in a table of its own. That
     * keeps one track-list implementation (one row component,
     * one "add track" modal, one reorder action) instead of two
     * that would drift apart.
     *
     *  - `is_album` -- what tells the two apart. A playlist that
     *    is NOT an album is a playlist ✓.
     *  - `release_date` -- when the album came out. Optional: a
     *    demo or a live recording has no release date.
     */
    public function up(): void
    {
        Schema::table('playlists', function (Blueprint $table) {
            $table->boolean('is_album')->default(false)->after('is_public');
            $table->date('release_date')->nullable()->after('is_album');

            // The profile's "Albums" and "Playlists" tabs both read
            // the owner's rows and filter on the flag.
            $table->index(['user_id', 'is_album']);
        });
    }

    public function down(): void
    {
        // The index may be GONE already: `2026_12_11_000002` drops
        // `playlists.user_id`, and every driver takes the indexes that
        // name a dropped column with it (MariaDB has to be told to, the
        // others do it themselves). Rolling back past that migration
        // must not fail on an index that no longer exists.
        if (Schema::hasIndex('playlists', ['user_id', 'is_album'])) {
            Schema::table('playlists', function (Blueprint $table) {
                $table->dropIndex(['user_id', 'is_album']);
            });
        }

        Schema::table('playlists', function (Blueprint $table) {
            $table->dropColumn(['is_album', 'release_date']);
        });
    }
};
