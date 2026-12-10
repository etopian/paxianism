<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add the `promoted_position` column to the tracks table: the
     * ORDER of the promoted tracks on the front page the visitors
     * see before they sign in.
     *
     * The column is NULLABLE: a track that is not promoted has no
     * place in the curated list (and `NULL` sorts last in the
     * front page's query, so an un-promoted track never jumps to
     * the top by accident).
     *
     * The administrator reorders the list with drag & drop on the
     * admin page (`/admin/promoted`); the order is written here.
     */
    public function up(): void
    {
        Schema::table('tracks', function (Blueprint $table): void {
            $table->unsignedInteger('promoted_position')->nullable()->after('is_promoted');

            // The front page reads the promoted tracks in that
            // order -- the index keeps the query off a sort.
            $table->index(['is_promoted', 'promoted_position']);
        });
    }

    public function down(): void
    {
        Schema::table('tracks', function (Blueprint $table): void {
            $table->dropIndex(['is_promoted', 'promoted_position']);
            $table->dropColumn('promoted_position');
        });
    }
};
