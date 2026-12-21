<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Create the `research_reviews` table: the AI PEER REVIEW
     * REPORTS.
     *
     * One row is one reviewer's report about one version of one
     * manuscript. A manuscript has up to three of them (one per
     * reviewer persona), and they are all PUBLISHED beneath the
     * accepted article -- together with the model that wrote them
     * and the rubric they were scored against.
     *
     * The scores are a JSON object keyed by the rubric's criteria
     * keys, so the report stays readable whatever rubric the
     * discipline carries:
     *
     *   {"methodology": 4, "evidence": 3, "clarity": 5}
     *
     * The strengths, the weaknesses and the questions are JSON
     * arrays of strings -- the actionable feedback the reviewer
     * leaves for the author.
     */
    public function up(): void
    {
        Schema::create('research_reviews', function (Blueprint $table) {
            $table->id();

            $table->foreignId('research_manuscript_id')->constrained('research_manuscripts')->cascadeOnDelete();

            // The version the review was written against. A
            // revision gets its OWN reviews: the reviewers score
            // what was in front of them.
            $table->foreignId('research_version_id')->constrained('research_versions')->cascadeOnDelete();

            // The reviewer persona (methodology, literature,
            // clarity).
            $table->string('persona')->index();

            // The MODEL that wrote the report, and the rubric it
            // scored against -- both are published with it, so a
            // reader knows what produced the numbers.
            $table->string('model');
            $table->string('rubric_version');
            $table->json('rubric')->nullable();

            // The scores: one number per rubric criterion.
            $table->json('scores');

            // The weighted total, on the rubric's own scale.
            $table->float('overall_score');

            // The recommendation: accept, minor revisions, major
            // revisions, reject.
            $table->string('recommendation');

            // The report itself.
            $table->text('summary');
            $table->json('strengths')->nullable();
            $table->json('weaknesses')->nullable();
            $table->json('questions')->nullable();

            $table->timestamps();

            // A manuscript is read with its reviews, in the order
            // the personas were run.
            $table->index(['research_manuscript_id', 'persona']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('research_reviews');
    }
};
