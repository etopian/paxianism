<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add the `image_path` column to `community_posts` for
     * image-kind posts. Single image per post in the MVP
     * (multi-image galleries are out of scope -- the same
     * data layer can be extended later by adding a separate
     * `community_post_images` table if we ever need it).
     *
     * Storage:
     *   - Path is RELATIVE to the public disk root
     *     (e.g. `community-post-images/{post_id}.jpg`).
     *   - One image per post. Overwriting an existing image
     *     deletes the old file first (see
     *     `App\Livewire\Communities\Submit`).
     *   - The path is deterministic per post id, so
     *     `Storage::disk('public')->exists($post->image_path)`
     *     is the only "is the file on disk?" check we need.
     *
     * Why nullable:
     *   - Text and Link posts have no image.
     *   - Image posts created before this migration have
     *     `image_path = null` (treated as malformed; the
     *     show page degrades to a caption-only render).
     *
     * The column is intentionally NOT a JSON array or a
     * separate table -- the MVP supports exactly one image
     * per post, and the column is cheaper to query than
     * joining a side table on every show-page render.
     */
    public function up(): void
    {
        Schema::table('community_posts', function (Blueprint $table): void {
            $table->string('image_path')->nullable()->after('link_url');
        });
    }

    /**
     * Reverse the migration.
     */
    public function down(): void
    {
        Schema::table('community_posts', function (Blueprint $table): void {
            $table->dropColumn('image_path');
        });
    }
};
