<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Create the `research_manuscripts` table: the articles the
     * journal publishes.
     *
     * A manuscript is USER-scoped, not persona-scoped: a
     * scholarly article is the work of an ACCOUNT (the
     * corresponding author), and the co-authors are named in the
     * `authors` JSON column -- they do not have to be accounts on
     * the platform at all. That is what makes the engine usable
     * as a plain archive: a group of researchers outside the
     * platform can still submit together.
     *
     * The `state` column is the `ManuscriptStatus` enum's value.
     * The timestamps that record the pipeline's progress
     * (`citations_verified_at`, `reviews_completed_at`) live here
     * too, so the state machine's progress is a fact about the
     * row and not only about its state.
     */
    public function up(): void
    {
        Schema::create('research_manuscripts', function (Blueprint $table) {
            $table->id();

            // The corresponding author -- the account that owns
            // the submission. The co-authors live in the JSON
            // column below.
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();

            // The permanent URL of the article. The slug is
            // unique across the whole journal.
            $table->string('slug')->unique();

            $table->string('title');
            $table->text('abstract');

            // The body is markdown; the HTML is the RENDERED
            // body, cached on save (the same pattern the articles
            // use -- see `App\Support\MarkdownRenderer`).
            $table->mediumText('body_markdown');
            $table->mediumText('body_html');

            // The discipline (the track) the article is filed
            // under -- one of the keys of `research.disciplines`.
            $table->string('discipline')->index();

            // The keywords -- a JSON array of strings.
            $table->json('keywords')->nullable();

            // The authors -- a JSON array of objects:
            // `{name, email, affiliation, orcid, corresponding}`.
            $table->json('authors')->nullable();

            // The references -- a JSON array of objects:
            // `{raw, doi, title, authors, year, status, ...}`
            // (the verified part of each one is filled in by the
            // citation verification job).
            $table->json('references')->nullable();

            // The disclosure of the AI tools that took part in
            // the writing -- a JSON object:
            // `{used: bool, tools: [...], statement: string}`.
            $table->json('ai_disclosure')->nullable();

            // The state of the pipeline.
            $table->string('state')->default('draft')->index();

            // The DOI. A published article has one; an
            // unpublished manuscript does not.
            $table->string('doi')->nullable()->unique();

            // When the article was published (and when it was
            // submitted).
            $table->timestamp('published_at')->nullable()->index();
            $table->timestamp('submitted_at')->nullable();

            // The progress of the pipeline.
            $table->timestamp('citations_verified_at')->nullable();
            $table->timestamp('reviews_completed_at')->nullable();

            // The editors' decision and its note -- part of the
            // published transparency record.
            $table->string('decision')->nullable();
            $table->text('decision_note')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();

            // The similarity check: how close this manuscript is
            // to the closest published article.
            $table->float('similarity_score')->nullable();
            $table->foreignId('similar_to')->nullable()->constrained('research_manuscripts')->nullOnDelete();

            $table->timestamps();

            // The library of the account reads its own
            // submissions, newest first.
            $table->index(['user_id', 'created_at']);

            // The published articles are listed by date.
            $table->index(['state', 'published_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('research_manuscripts');
    }
};
