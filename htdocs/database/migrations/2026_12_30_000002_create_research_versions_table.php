<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Create the `research_versions` table: the REVISION
     * HISTORY of a manuscript.
     *
     * Every version is a snapshot of what the author submitted:
     * the title, the abstract and the body as they were at that
     * moment, plus the author's own note about what changed.
     *
     * The history is not bookkeeping -- it is PUBLISHED. An
     * accepted article shows its whole revision trail beneath it
     * (v1, v2, v3, ...), so a reader can see how the work
     * changed in response to the reviews. That is the "radical
     * review transparency" the engine promises.
     */
    public function up(): void
    {
        Schema::create('research_versions', function (Blueprint $table) {
            $table->id();

            $table->foreignId('research_manuscript_id')->constrained('research_manuscripts')->cascadeOnDelete();

            // The version NUMBER: 1, 2, 3, ... The author's
            // first submission is v1.
            $table->unsignedInteger('version');

            // The snapshot of the manuscript at this version.
            $table->string('title');
            $table->text('abstract');
            $table->mediumText('body_markdown');
            $table->mediumText('body_html');

            // The author's note: what changed in this revision.
            $table->text('change_note')->nullable();

            // The account that wrote this version.
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();

            $table->timestamps();

            // A manuscript's versions are read in order.
            $table->unique(['research_manuscript_id', 'version']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('research_versions');
    }
};
