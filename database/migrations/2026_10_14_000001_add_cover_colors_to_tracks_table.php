<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Add three hex color columns to the `tracks` table to
 * store the dominant color and the light / dark
 * derivatives extracted from each track's cover image.
 *
 * Previously the track page extracted these colors
 * client-side via the `colorthief` npm package and
 * published them as Alpine reactive state. We moved
 * the extraction server-side to the
 * `ksubileau/color-thief-php` package so the colors
 * are computed ONCE (at upload / update time) and
 * saved to the DB, not on every page load. The
 * benefit is no JS color-extraction overhead on the
 * client (no canvas taint risk, no CORS required,
 * no async wait for the gradient to appear) and the
 * gradient renders immediately on first paint
 * because the colors are server-rendered into the
 * hero's `:style` binding.
 *
 * The three columns are:
 *   - `cover_dominant_color`  -- the raw dominant
 *     color extracted from the cover (used in the
 *     hero gradient's middle stop at 8% alpha)
 *   - `cover_light_color`     -- dominant mixed
 *     60% toward white (used in the hero gradient's
 *     top stop at 15% alpha, and as the WaveSurfer
 *     `waveColor` for the unplayed bars)
 *   - `cover_dark_color`      -- dominant darkened
 *     by 20% (used as the WaveSurfer `progressColor`
 *     for the played bars)
 *
 * All three are nullable hex strings (`#rrggbb`,
 * exactly 7 chars). They're NULL when the track has
 * no cover image (extraction is impossible) and are
 * populated by `Track::extractAndSaveCoverColors()`
 * (called from `Tracks\Upload::save()` and
 * `UpdateTrack::update()` after the cover is saved).
 *
 * Format is enforced at the application layer
 * (not via a CHECK constraint) because SQLite doesn't
 * support portable regex / format constraints and
 * a single regex that works on both SQLite and
 * Postgres would be brittle. The accessor /
 * mutator pair on the `Track` model normalises
 * case and validates the format on write.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tracks', function (Blueprint $table): void {
            $table->string('cover_dominant_color', 7)->nullable()->after('cover_image_path');
            $table->string('cover_light_color', 7)->nullable()->after('cover_dominant_color');
            $table->string('cover_dark_color', 7)->nullable()->after('cover_light_color');
        });
    }

    public function down(): void
    {
        Schema::table('tracks', function (Blueprint $table): void {
            $table->dropColumn(['cover_dominant_color', 'cover_light_color', 'cover_dark_color']);
        });
    }
};
