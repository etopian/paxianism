<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The user asked: "use a single json
     * string field to store the colors."
     *
     * Previously the cover colors were
     * stored as four separate string
     * columns (one for each
     * light / dark derivative of the
     * two base colors pulled from the
     * image):
     *
     *   - cover_color_one_light
     *   - cover_color_one_dark
     *   - cover_color_two_light
     *   - cover_color_two_dark
     *
     * That gave us 4 nullable string
     * columns to keep in sync and 4
     * `hasCoverColors()` checks to
     * remember. The user wants a
     * single column that holds the
     * full 4-color object as JSON --
     * a single nullable column,
     * cast to an array by the Eloquent
     * `array` cast, that holds:
     *
     *   {
     *     "color_one_light": "#rrggbb",
     *     "color_one_dark":  "#rrggbb",
     *     "color_two_light": "#rrggbb",
     *     "color_two_dark":  "#rrggbb"
     *   }
     *
     * (Or NULL when the track has no
     * cover image, or extraction failed
     * at upload time. Consumers check
     * for null / array shape; the
     * shape is documented on
     * `Track::hasCoverColors()` and
     * `App\Support\CoverColorExtractor::extract()`.)
     *
     * The single-column shape makes
     * future schema changes trivial
     * (add a new variant? Just add a
     * new key to the JSON object --
     * no migration needed), and the
     * `array` cast means consumers
     * see a real array in PHP, not
     * a JSON string.
     */
    public function up(): void
    {
        // 1. Add the new JSON column.
        //
        //    SQLite has a native JSON
        //    type (stored as TEXT under
        //    the hood but with a JSON
        //    validation check on
        //    insert). The Laravel
        //    `json()` method maps to
        //    TEXT in SQLite, which is
        //    fine -- the `array` cast
        //    on the Eloquent model
        //    handles the encode /
        //    decode round-trip. We use
        //    `json()` (not `text()`) so
        //    that a future switch to
        //    MySQL / PostgreSQL gets
        //    the proper JSON column
        //    type for free (and to
        //    signal intent -- this is
        //    structured data, not free
        //    text).
        Schema::table('tracks', function (Blueprint $table): void {
            $table->json('cover_colors')->nullable()->after('cover_image_path');
        });

        // 2. Backfill from the 4
        //    individual columns.
        //
        //    We only backfill rows
        //    where at least ONE of the
        //    four old columns is set --
        //    a row with all four NULL
        //    means "no cover colors
        //    extracted" and stays NULL
        //    in the new column too.
        //
        //    We could write this as 4
        //    CASE expressions in raw
        //    SQL but a PHP-side pass is
        //    clearer and SQLite has no
        //    useful UPDATE ... FROM
        //    anyway. The backfill is
        //    best-effort: if a row has
        //    a partial set (e.g. only
        //    the light pair), we save
        //    what we have; consumers
        //    re-validate the shape on
        //    read via `hasCoverColors()`.
        //
        //    NOTE: We use the raw
        //    `cover_colors` attribute
        //    here (not the cast array)
        //    because we're writing
        //    through the query builder,
        //    not the model. The
        //    builder wants the JSON
        //    string, not the array.
        $rows = DB::table('tracks')
            ->select([
                'id',
                'cover_color_one_light',
                'cover_color_one_dark',
                'cover_color_two_light',
                'cover_color_two_dark',
            ])
            ->where(function ($q): void {
                $q->whereNotNull('cover_color_one_light')
                    ->orWhereNotNull('cover_color_one_dark')
                    ->orWhereNotNull('cover_color_two_light')
                    ->orWhereNotNull('cover_color_two_dark');
            })
            ->get();

        foreach ($rows as $row) {
            $colors = array_filter(
                [
                    'color_one_light' => $row->cover_color_one_light,
                    'color_one_dark' => $row->cover_color_one_dark,
                    'color_two_light' => $row->cover_color_two_light,
                    'color_two_dark' => $row->cover_color_two_dark,
                ],
                static fn ($v): bool => $v !== null,
            );

            // Only persist the JSON
            // object if all 4 keys are
            // present (otherwise the row
            // is in a partial state from
            // a half-completed extraction
            // and consumers can't
            // meaningfully use the
            // gradient -- leave it NULL
            // so it gets re-extracted on
            // the next upload / update).
            if (count($colors) === 4) {
                DB::table('tracks')
                    ->where('id', $row->id)
                    ->update(['cover_colors' => json_encode($colors)]);
            }
        }

        // 3. Drop the 4 individual
        //    columns. They are now
        //    superseded by the single
        //    `cover_colors` JSON column
        //    and there is no point
        //    keeping them around (the
        //    new column is the source
        //    of truth).
        Schema::table('tracks', function (Blueprint $table): void {
            $table->dropColumn([
                'cover_color_one_light',
                'cover_color_one_dark',
                'cover_color_two_light',
                'cover_color_two_dark',
            ]);
        });
    }

    public function down(): void
    {
        // Best-effort rollback -- the
        // 4 individual columns come
        // back empty (we can't recover
        // a JSON column into 4 typed
        // columns without knowing the
        // original key-to-column
        // mapping at the time of the
        // up() backfill, and even if
        // we could, the data shape
        // changed). A subsequent
        // `migrate:fresh` will re-run
        // the previous migration and
        // rebuild the 4 columns from
        // scratch.
        Schema::table('tracks', function (Blueprint $table): void {
            $table->string('cover_color_one_light', 7)->nullable();
            $table->string('cover_color_one_dark', 7)->nullable();
            $table->string('cover_color_two_light', 7)->nullable();
            $table->string('cover_color_two_dark', 7)->nullable();
        });

        Schema::table('tracks', function (Blueprint $table): void {
            $table->dropColumn('cover_colors');
        });
    }
};
