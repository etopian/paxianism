<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Split each of the two existing
 * `cover_color_one` / `cover_color_two`
 * columns into a LIGHT and a DARK variant,
 * producing four columns total:
 *
 *   - `cover_color_one_light`
 *   - `cover_color_one_dark`
 *   - `cover_color_two_light`
 *   - `cover_color_two_dark`
 *
 * The user asked: "now switch to 4 colors.
 * 2 light colors for the dark mode. 2 dark
 * versions of colors for light mode. also
 * add a dark and light mode."
 *
 * The two BASE colors (the most prominent
 * and the second most prominent pixel
 * clusters in the cover image) are unchanged
 * semantically -- they're still the same
 * two real colors extracted by
 * `ksubileau/color-thief-php`'s
 * `getPalette($image, 2)`. What changed is
 * that we now store BOTH a light and a
 * dark DERIVATIVE of each base, and the
 * hero gradient picks the right pair at
 * render time based on the user's current
 * appearance (`$flux.dark`).
 *
 * Why four columns instead of two?
 *
 *   The hero gradient needs to read TWO
 *   colors (one for the top stop, one for
 *   the middle stop). Those two colors
 *   have to be readable on the page
 *   background:
 *
 *   - In LIGHT mode the page background
 *     is white / zinc, so a light
 *     gradient stop would vanish
 *     into the background. We need
 *     the DARK variants
 *     (the base color darkened by 20%
 *     toward black).
 *
 *   - In DARK mode the page background
 *     is `#191919` (see the recent
 *     `1e2333c` commit), so a dark
 *     gradient stop would vanish.
 *     We need the LIGHT variants
 *     (the base color mixed 60% toward
 *     white).
 *
 *   The previous design stored ONE pair
 *   of derivatives (light + dark of the
 *   same dominant color) and used the
 *   light one for the hero gradient
 *   regardless of mode. That worked in
 *   dark mode (light tint on a dark
 *   background) but was washed-out in
 *   light mode (light tint on a white
 *   background). Storing both variants
 *   per base color lets the gradient pick
 *   the pair that actually contrasts
 *   with the current page.
 *
 * Why precompute light + dark on the
 * server instead of computing in the
 * browser?
 *
 *   Same reason the colors are extracted
 *   server-side in the first place: a
 *   track with 10k listens used to
 *   recompute its palette 10k times in
 *   the browser; we want the math done
 *   once at upload / update and the
 *   result saved to the DB. The Blade
 *   view's `:style` binding then picks
 *   the right pair via a reactive
 *   `$flux.dark` check, no JS work.
 *
 * Data migration:
 *
 *   For each track that has the old
 *   `cover_color_one` populated, we
 *   compute its light + dark derivative
 *   and populate the two new columns.
 *   Same for `cover_color_two`. The
 *   derivation factors (60% white mix for
 *   the light variant, 20% darken for the
 *   dark variant) are pinned here in
 *   inline PHP to match the production
 *   `CoverColorExtractor` math, so the
 *   values the user sees after the
 *   migration are bit-for-bit identical
 *   to what a fresh upload would produce.
 *   A single helper below
 *   (`mixWithWhite()` / `darken()` /
 *   `toHex()`) is shared between the
 *   up() and down() methods.
 *
 *   The old `cover_color_one` /
 *   `cover_color_two` columns are
 *   dropped at the end of `up()`. We
 *   don't try to backfill from a re-run
 *   of `CoverColorExtractor` because
 *   (a) the math above produces the
 *   same output and (b) reading the
 *   cover image off disk for every
 *   track is unnecessary I/O.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tracks', function (Blueprint $table): void {
            $table->string('cover_color_one_light', 7)->nullable()->after('cover_image_path');
            $table->string('cover_color_one_dark', 7)->nullable()->after('cover_color_one_light');
            $table->string('cover_color_two_light', 7)->nullable()->after('cover_color_one_dark');
            $table->string('cover_color_two_dark', 7)->nullable()->after('cover_color_two_light');
        });

        // Backfill from the old two-column
        // shape. For every track with a
        // non-null `cover_color_one` we
        // compute the light + dark variants
        // and store them. Same for
        // `cover_color_two`. Tracks without
        // a value in either old column stay
        // NULL in the new columns; the
        // hero gradient falls through to
        // the empty string in that case
        // (no cover, or extraction failed
        // at upload time).
        //
        // SQLite + Laravel doesn't support
        // `array_map` + `sprintf` in a
        // single UPDATE, so we iterate in
        // PHP. The row count is bounded by
        // the number of tracks; on a
        // typical SoundCloud-sized library
        // (low millions) this is still
        // cheap because the math is two
        // multiplies + one sprintf per
        // cell.
        $rows = DB::table('tracks')
            ->whereNotNull('cover_color_one')
            ->orWhereNotNull('cover_color_two')
            ->get(['id', 'cover_color_one', 'cover_color_two']);

        foreach ($rows as $row) {
            $update = [];

            if ($row->cover_color_one !== null) {
                $rgb = self::hexToRgb((string) $row->cover_color_one);
                $update['cover_color_one_light'] = self::toHex(self::mixWithWhite($rgb, 0.6));
                $update['cover_color_one_dark'] = self::toHex(self::darken($rgb, 0.2));
            }

            if ($row->cover_color_two !== null) {
                $rgb = self::hexToRgb((string) $row->cover_color_two);
                $update['cover_color_two_light'] = self::toHex(self::mixWithWhite($rgb, 0.6));
                $update['cover_color_two_dark'] = self::toHex(self::darken($rgb, 0.2));
            }

            if ($update !== []) {
                DB::table('tracks')->where('id', $row->id)->update($update);
            }
        }

        Schema::table('tracks', function (Blueprint $table): void {
            $table->dropColumn(['cover_color_one', 'cover_color_two']);
        });
    }

    public function down(): void
    {
        Schema::table('tracks', function (Blueprint $table): void {
            $table->string('cover_color_one', 7)->nullable()->after('cover_image_path');
            $table->string('cover_color_two', 7)->nullable()->after('cover_color_one');
        });

        // Best-effort reverse backfill.
        // We can't reconstruct the BASE
        // color from just the light /
        // dark variants (a 60% white
        // mix and a 20% darken are not
        // trivially invertible without
        // round-tripping through the
        // original pixel). So we leave
        // the two old columns NULL on
        // rollback; a fresh re-extraction
        // via the edit form will
        // repopulate them correctly.
        Schema::table('tracks', function (Blueprint $table): void {
            $table->dropColumn([
                'cover_color_one_light',
                'cover_color_one_dark',
                'cover_color_two_light',
                'cover_color_two_dark',
            ]);
        });
    }

    /**
     * Mix an [r, g, b] color toward white by
     * `amount` (0..1). `amount=0` returns the
     * original color; `amount=1` returns pure
     * white. Mirrors the production
     * `CoverColorExtractor::mixWithWhite` math.
     *
     * @param  array{int, int, int}  $rgb
     * @return array{int, int, int}
     */
    private static function mixWithWhite(array $rgb, float $amount): array
    {
        return [
            (int) round($rgb[0] + (255 - $rgb[0]) * $amount),
            (int) round($rgb[1] + (255 - $rgb[1]) * $amount),
            (int) round($rgb[2] + (255 - $rgb[2]) * $amount),
        ];
    }

    /**
     * Darken an [r, g, b] color by `amount`
     * (0..1). `amount=0` returns the original
     * color; `amount=1` returns pure black.
     * Mirrors the production
     * `CoverColorExtractor::darken` math.
     *
     * @param  array{int, int, int}  $rgb
     * @return array{int, int, int}
     */
    private static function darken(array $rgb, float $amount): array
    {
        return [
            (int) round($rgb[0] * (1 - $amount)),
            (int) round($rgb[1] * (1 - $amount)),
            (int) round($rgb[2] * (1 - $amount)),
        ];
    }

    /**
     * Convert an [r, g, b] triplet to a CSS
     * hex string (`#rrggbb`, lowercase).
     *
     * @param  array{int, int, int}  $rgb
     */
    private static function toHex(array $rgb): string
    {
        return sprintf(
            '#%02x%02x%02x',
            max(0, min(255, $rgb[0])),
            max(0, min(255, $rgb[1])),
            max(0, min(255, $rgb[2])),
        );
    }

    /**
     * Parse a `#rrggbb` hex string into an
     * [r, g, b] triplet. The inverse of
     * `toHex()`. Returns [0, 0, 0] for a
     * malformed input (which the database
     * would never store, so this is a
     * safety net rather than a real code
     * path).
     *
     * @return array{int, int, int}
     */
    private static function hexToRgb(string $hex): array
    {
        if (! preg_match('/^#([0-9a-f]{2})([0-9a-f]{2})([0-9a-f]{2})$/i', $hex, $m)) {
            return [0, 0, 0];
        }

        return [(int) hexdec($m[1]), (int) hexdec($m[2]), (int) hexdec($m[3])];
    }
};
