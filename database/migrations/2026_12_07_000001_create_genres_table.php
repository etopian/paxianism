<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The genre catalogue.
 *
 * A track has ONE primary genre (a column on `tracks`) and may
 * carry extra genres through the `genre_track` pivot -- the same
 * shape the upload form uses: a "Genre" autocomplete (the primary
 * one) plus free-form tags.
 *
 * The list is seeded by `Database\Seeders\GenreSeeder`, so the
 * form always offers the same vocabulary instead of a free-text
 * field that drifts into "hip hop", "Hip-Hop" and "hiphop".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('genres', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 100)->unique();
            $table->string('slug', 100)->unique();
            $table->timestamps();
        });

        Schema::create('genre_track', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('genre_id')->constrained()->cascadeOnDelete();
            $table->foreignId('track_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['genre_id', 'track_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('genre_track');
        Schema::dropIfExists('genres');
    }
};
