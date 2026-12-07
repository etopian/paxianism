<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add `avatar_path` and `banner_path` columns to
     * the communities table for the SoundCloud-style
     * community header. Both are nullable: the page
     * renders fine without them (no background image,
     * no avatar), and a "complete your community"
     * prompt can surface later via the settings page.
     *
     * Mirrors the user-profile columns added in
     * `2026_10_13_000001_add_banner_and_location_to_users_table.php`
     * so the same `UpdateCommunityProfile` action
     * and image-cropper flow can be reused.
     */
    public function up(): void
    {
        Schema::table('communities', function (Blueprint $table): void {
            // Square profile image for the community
            // header. Stored on the public disk like
            // `users.avatar_path`. Path is relative to
            // the disk root (e.g. `community-avatars/{id}.jpg`).
            $table->string('avatar_path')->nullable()->after('description');
            // Wide background image for the community
            // header. Path is relative to the disk root
            // (e.g. `community-banners/{id}.jpg`).
            $table->string('banner_path')->nullable()->after('avatar_path');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('communities', function (Blueprint $table): void {
            $table->dropColumn(['avatar_path', 'banner_path']);
        });
    }
};
