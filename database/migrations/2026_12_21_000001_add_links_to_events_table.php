<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The extra links of an event.
 *
 * An event already carries one link -- the tickets. A show often has
 * more: the venue's page, the band's page, a video of the last one,
 * a newsletter. The links are a JSON list of
 * `{"label": "Tickets", "url": "https://..."}` pairs, so the artist
 * can name each one.
 *
 * The column is NULLABLE and empty by default: most events have no
 * extra link, and an empty list is stored as NULL rather than as
 * "[]".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table): void {
            $table->json('links')->nullable()->after('ticket_url');
        });
    }

    public function down(): void
    {
        Schema::table('events', function (Blueprint $table): void {
            $table->dropColumn('links');
        });
    }
};
