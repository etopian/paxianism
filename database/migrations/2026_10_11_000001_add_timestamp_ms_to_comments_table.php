<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Add `timestamp_ms` (playback position in milliseconds at the moment
 * the comment was posted) to the `comments` table.
 *
 * Nullable because:
 *  - existing comments pre-date the feature and have no timestamp;
 *  - visitors who have never started playback post without a
 *    timestamp (the placeholder hides the moment-to-comment affordance
 *    until playback actually starts);
 *  - guests posting from a profile or library page have no
 *    `position` to record even if the global player is on another
 *    track.
 *
 * Indexed by (`track_id`, `timestamp_ms`) so the player-side UI can
 * fetch all timestamps for a track in one query (for the waveform
 * markers feature in a later phase, or for "jump to comments at the
 * chorus" type listings).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('comments', function (Blueprint $table) {
            $table->unsignedInteger('timestamp_ms')
                ->nullable()
                ->after('body');

            $table->index(['track_id', 'timestamp_ms']);
        });
    }

    public function down(): void
    {
        Schema::table('comments', function (Blueprint $table) {
            $table->dropIndex(['track_id', 'timestamp_ms']);
            $table->dropColumn('timestamp_ms');
        });
    }
};
