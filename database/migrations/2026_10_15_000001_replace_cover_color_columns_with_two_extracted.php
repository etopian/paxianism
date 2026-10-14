<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Replace the three "one dominant + two derived"
 * cover-color columns
 * (`cover_dominant_color` /
 * `cover_light_color` /
 * `cover_dark_color`) with two "both found in
 * the image" columns (`cover_color_one` /
 * `cover_color_two`).
 *
 * Why the redesign?
 *
 * The user asked: "the gradient on the track
 * should be between two colors found in the
 * image, both should be storeed."
 *
 * The previous design extracted a SINGLE color
 * (the dominant) and then derived a light
 * variant (mixed 60% toward white) and a dark
 * variant (darkened 20%). The derived colors
 * were NOT in the image -- they were math
 * operations on the dominant. The user wants
 * the gradient's two stops to be two colors that
 * actually appear in the cover, not synthetic
 * lighter / darker versions of one.
 *
 * The new design extracts a 2-color palette
 * from the cover (the two most prominent
 * clusters returned by the MMCQ quantizer in
 * `ksubileau/color-thief-php`) and stores them
 * as `cover_color_one` and `cover_color_two`.
 * Both are real pixels from the image. The
 * track-page hero gradient then becomes:
 *
 *   linear-gradient(180deg,
 *     color_one XX 0%,
 *     color_two XX 50%,
 *     transparent 100%)
 *
 * -- a real "two-color tint" between two real
 * colors, not a synthetic gradient.
 *
 * The WaveSurfer waveform bars also use the two
 * colors: `waveColor = color_one` (unplayed
 * bars) and `progressColor = color_two` (played
 * bars). This means the played portion of the
 * waveform shifts to the second image color as
 * the track plays, which makes the gradient and
 * the played bars visually consistent.
 *
 * Data migration:
 *
 *   For tracks that already have a
 *   `cover_dominant_color` (the previous
 *   extraction succeeded at upload), we
 *   backfill `cover_color_one` from that value.
 *   `cover_color_two` is left NULL because the
 *   old data didn't extract a second color -- a
 *   NULL second color makes the gradient
 *   fall through to the default background
 *   (the existing `:style` binding's falsy
 *   check). The next time the user edits the
 *   track and re-saves the cover, both new
 *   columns get populated correctly.
 *
 *   Tracks without a `cover_dominant_color`
 *   (extraction failed, no cover, etc.) stay
 *   NULL for both new columns.
 *
 * The three old columns are dropped at the end
 * of the migration. We don't try to
 * automatically re-extract covers for existing
 * tracks because:
 *
 *   1. The extraction is O(pixels) per track
 *      and re-running it for every existing
 *      track in one migration is slow.
 *   2. The user can re-extract trivially via
 *      the edit form (saving the track re-runs
 *      `extractAndSaveCoverColors`).
 *   3. A NULL `cover_color_two` is a graceful
 *      degradation -- the gradient falls
 *      through to the default and nothing
 *      visually breaks.
 *
 * All columns are nullable hex strings
 * (`#rrggbb`, exactly 7 chars). Format is
 * enforced at the application layer (not via a
 * CHECK constraint) because SQLite doesn't
 * support portable regex / format constraints
 * and a single regex that works on both SQLite
 * and Postgres would be brittle. The extractor
 * (`App\Support\CoverColorExtractor`) always
 * emits the canonical lowercase form.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tracks', function (Blueprint $table): void {
            $table->string('cover_color_one', 7)->nullable()->after('cover_image_path');
            $table->string('cover_color_two', 7)->nullable()->after('cover_color_one');
        });

        // Backfill `cover_color_one` from the
        // old `cover_dominant_color` for tracks
        // that have one. We can't recover a
        // second color from the old data (we
        // never stored one), so `cover_color_two`
        // is left NULL -- the gradient falls
        // through to its default until the user
        // re-saves the cover via the edit form.
        DB::table('tracks')
            ->whereNotNull('cover_dominant_color')
            ->update([
                'cover_color_one' => DB::raw('cover_dominant_color'),
            ]);

        Schema::table('tracks', function (Blueprint $table): void {
            $table->dropColumn([
                'cover_dominant_color',
                'cover_light_color',
                'cover_dark_color',
            ]);
        });
    }

    public function down(): void
    {
        Schema::table('tracks', function (Blueprint $table): void {
            $table->string('cover_dominant_color', 7)->nullable()->after('cover_image_path');
            $table->string('cover_light_color', 7)->nullable()->after('cover_dominant_color');
            $table->string('cover_dark_color', 7)->nullable()->after('cover_light_color');
        });

        // Best-effort reverse backfill:
        // `cover_dominant_color` <- the most
        // prominent of the two new colors. The
        // light / dark columns are left NULL
        // because we can't reconstruct the
        // derived mix / darken operations.
        DB::table('tracks')
            ->whereNotNull('cover_color_one')
            ->update([
                'cover_dominant_color' => DB::raw('cover_color_one'),
            ]);

        Schema::table('tracks', function (Blueprint $table): void {
            $table->dropColumn([
                'cover_color_one',
                'cover_color_two',
            ]);
        });
    }
};
