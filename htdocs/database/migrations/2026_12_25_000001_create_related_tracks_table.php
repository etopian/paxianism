<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Create the `related_tracks` table: the tracks an artist
     * links to each other ("more from this artist", "a track that
     * goes well with this one").
     *
     * The relation is a SELF-REFERENCING pivot: a track (the HOST)
     * carries a list of related tracks. The artist picks the pair
     * from the track card's drop-down -- "Add as related track" --
     * and the pair shows up in the "Related tracks" block of the
     * host track's sidebar.
     *
     * The row is ORIENTED: `track_id` is the track that carries
     * the block, `related_track_id` the track that is listed in it.
     * The relation is NOT symmetric -- A can be related to B while
     * B says nothing about A -- so the two columns are not
     * interchangeable.
     *
     * Both columns cascade on delete: a track that is gone takes
     * its rows with it (a related track of a deleted track must
     * not outlive it).
     */
    public function up(): void
    {
        Schema::create('related_tracks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('track_id')->constrained('tracks')->cascadeOnDelete();
            $table->foreignId('related_track_id')->constrained('tracks')->cascadeOnDelete();
            // The order of the block in the sidebar.
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();

            // The same pair twice is meaningless.
            $table->unique(['track_id', 'related_track_id']);
            // The block reads "this track's related tracks, in
            // order".
            $table->index(['track_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('related_tracks');
    }
};
