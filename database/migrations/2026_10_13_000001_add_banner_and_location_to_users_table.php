<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add `banner_path` and `location` columns to the users
     * table for the SoundCloud-style profile header. Both
     * are nullable: the page renders fine without them
     * (no background image, no location line), and a
     * "complete your profile" prompt can surface later via
     * the settings page.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            // Background image for the profile header. Stored
            // on the public disk like `avatar_path`. Path is
            // relative to the disk root (e.g.
            // `banners/{user_id}.jpg`).
            $table->string('banner_path')->nullable()->after('avatar_path');
            // Free-form location string, e.g. "Everywhere and
            // Nowhere, Canada". SoundCloud shows it as a
            // second h3 under the display name; we do the same
            // on the new profile header.
            $table->string('location')->nullable()->after('bio');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn(['banner_path', 'location']);
        });
    }
};
