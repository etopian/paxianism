<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Give every playlist its own banner image (the wide 6:1
     * hero image on the playlist page). The path points at a file
     * on the public disk, exactly like `users.banner_path`.
     */
    public function up(): void
    {
        Schema::table('playlists', function (Blueprint $table): void {
            $table->string('banner_path')->nullable()->after('description');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('playlists', function (Blueprint $table): void {
            $table->dropColumn('banner_path');
        });
    }
};
