<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The audience of a play.
 *
 * The `listens` table is the source of truth for the analytics, but it
 * only knew WHO played (the account) and WHEN. It now also knows WHERE
 * the play came from -- the country, the city, the page (the source)
 * and the site it was referred from.
 *
 * The columns are NULLABLE on purpose: a play from a deployment without
 * the geocoding database (or from a listener whose address is not in
 * it) is still a play, it just has no place attached to it.
 *
 * Only the COUNTRY is resolved -- the database is the country database
 * (GeoLite2), and a city would be more identifying than a country is
 * worth.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('listens', function (Blueprint $table): void {
            // The ISO 3166-1 alpha-2 code of the listener ("EG").
            $table->string('country_code', 2)->nullable()->after('session_token');

            // Where the play came from: "profile", "playlist",
            // "search", "embed", "external", "direct".
            $table->string('source', 24)->nullable()->after('country_code');

            // The host the play was referred from ("twitter.com").
            $table->string('referrer_host', 120)->nullable()->after('source');

            // The analytics queries filter by track and by date; the
            // existing indexes start with the listener, so they cannot
            // answer a date range on their own.
            $table->index(['track_id', 'played_at'], 'listens_track_played_index');
            $table->index(['track_id', 'country_code'], 'listens_track_country_index');
        });
    }

    public function down(): void
    {
        Schema::table('listens', function (Blueprint $table): void {
            $table->dropIndex('listens_track_played_index');
            $table->dropIndex('listens_track_country_index');

            $table->dropColumn(['country_code', 'source', 'referrer_host']);
        });
    }
};
