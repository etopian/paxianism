<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Create the `services` table: the
     * services a persona OFFERS (mixing,
     * mastering, session playing, design,
     * ...).
     *
     * A service belongs to a PERSONA (the
     * public identity), exactly like the
     * articles: it is authored by the
     * persona the account is acting as
     * when it saves the editor form.
     *
     * The body is rich text written in
     * the Tiptap editor. It arrives as
     * HTML and is stored twice:
     *
     *   - `body_html` -- the SANITIZED
     *     document (`App\Support\HtmlSanitizer`
     *     runs on every save, in the
     *     model's `saving` hook, so the
     *     read view can echo it with
     *     `{!! !!}`).
     *   - `body_text` -- the same content
     *     stripped to plain text, for the
     *     search index and the card
     *     excerpts. Derived, never edited.
     *
     * Only PUBLIC services are listed on
     * the persona's services tab and in
     * the services directory / its search
     * index; a private one stays a draft
     * the managers can still open on its
     * page.
     */
    public function up(): void
    {
        Schema::create('services', function (Blueprint $table) {
            $table->id();
            $table->foreignId('persona_id')->constrained()->cascadeOnDelete();
            $table->string('slug')->unique();
            $table->string('title', 255);
            $table->text('summary')->nullable();
            $table->mediumText('body_html')->nullable();
            $table->text('body_text')->nullable();
            $table->boolean('is_public')->default(true);
            $table->timestamps();

            // The persona's services tab reads
            // "this persona's services, latest
            // first"; the sitemap + the search
            // import walk the public ones.
            $table->index(['persona_id', 'created_at']);
            $table->index('is_public');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('services');
    }
};
