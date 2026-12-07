<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The metadata the upload form collects, so the form has somewhere
 * to put everything it asks for.
 *
 * The columns mirror the fields of the SoundCloud upload form:
 *
 *  - `artists`          -- "Main Artist(s)": the performing artist
 *                          (the uploader can publish on behalf of
 *                          a band). A JSON array, like `tags`.
 *  - `primary_genre_id` -- the "Genre" autocomplete.
 *  - `purchase_url`     -- "Buy link".
 *  - `label_name`       -- "Record label".
 *  - `release_title`    -- "Release title" (the album / EP).
 *  - `release_date`     -- "Release date".
 *  - `publisher`        -- "Publisher".
 *  - `composer`         -- "Composer".
 *  - `isrc`             -- the International Standard Recording Code.
 *  - `contains_music`   -- "Contains music" (a spoken-word track
 *                          has no music).
 *  - `is_explicit`      -- "Contains explicit content" (a badge
 *                          next to the title).
 *  - `p_line`           -- the P line (the owner of the rights in
 *                          the original sound recording).
 *  - `license`          -- the licensing choice: "All rights
 *                          reserved" or one of the Creative Commons
 *                          licences.
 *  - `scheduled_release_at` -- when a scheduled track goes public.
 *  - `offline_listening`, `feedable`, `embeddable`,
 *    `api_streamable`, `commentable`, `reveal_comments`,
 *    `reveal_stats` -- the "Permissions" switches.
 *  - `clip_start_ms`, `clip_end_ms` -- the 20 second preview clip.
 *
 * `is_downloadable` already exists (the "Enable direct downloads"
 * switch), so it is reused instead of being duplicated.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tracks', function (Blueprint $table): void {
            // "Main Artist(s)" -- a JSON array, like `tags`.
            $table->json('artists')->nullable();

            // The "Genre" autocomplete.
            $table->foreignId('primary_genre_id')
                ->nullable()
                ->constrained('genres')
                ->nullOnDelete();

            // Advanced details.
            $table->string('purchase_url', 2048)->nullable();
            $table->string('label_name', 255)->nullable();
            $table->string('release_title', 255)->nullable();
            $table->date('release_date')->nullable();
            $table->string('publisher', 255)->nullable();
            $table->string('composer', 255)->nullable();
            $table->string('isrc', 20)->nullable();
            $table->string('p_line', 255)->nullable();
            $table->boolean('contains_music')->default(true);
            $table->boolean('is_explicit')->default(false);

            // Licensing: "all-rights-reserved" or a Creative
            // Commons licence (see App\Enums\TrackLicense).
            $table->string('license', 32)->default('all-rights-reserved');

            // A scheduled track stays private until the moment
            // arrives.
            $table->timestamp('scheduled_release_at')->nullable();

            // The "Permissions" switches.
            $table->boolean('offline_listening')->default(true);
            $table->boolean('feedable')->default(true);
            $table->boolean('embeddable')->default(true);
            $table->boolean('api_streamable')->default(true);
            $table->boolean('commentable')->default(true);
            $table->boolean('reveal_comments')->default(true);
            $table->boolean('reveal_stats')->default(true);

            // The preview clip (start / end, in milliseconds).
            $table->unsignedInteger('clip_start_ms')->nullable();
            $table->unsignedInteger('clip_end_ms')->nullable();
        });
    }

    public function down(): void
    {
        // The foreign key on `primary_genre_id` goes FIRST: MariaDB
        // refuses to drop a column (or the index behind it) while a
        // constraint still uses it -- `1553 Cannot drop index
        // 'tracks_primary_genre_id_foreign': needed in a foreign key
        // constraint`. MySQL and SQLite do that implicitly.
        Schema::table('tracks', function (Blueprint $table): void {
            $table->dropForeign(['primary_genre_id']);
        });

        Schema::table('tracks', function (Blueprint $table): void {
            $table->dropColumn([
                'artists',
                'primary_genre_id',
                'purchase_url',
                'label_name',
                'release_title',
                'release_date',
                'publisher',
                'composer',
                'isrc',
                'p_line',
                'contains_music',
                'is_explicit',
                'license',
                'scheduled_release_at',
                'offline_listening',
                'feedable',
                'embeddable',
                'api_streamable',
                'commentable',
                'reveal_comments',
                'reveal_stats',
                'clip_start_ms',
                'clip_end_ms',
            ]);
        });
    }
};
