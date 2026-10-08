<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('username')->nullable()->unique()->after('name');
            $table->text('bio')->nullable()->after('username');
            $table->string('avatar_path')->nullable()->after('bio');
            $table->unsignedInteger('tracks_count')->default(0)->after('avatar_path');
            $table->unsignedInteger('followers_count')->default(0)->after('tracks_count');
            $table->unsignedInteger('following_count')->default(0)->after('followers_count');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['username']);
            $table->dropColumn([
                'username',
                'bio',
                'avatar_path',
                'tracks_count',
                'followers_count',
                'following_count',
            ]);
        });
    }
};
