<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Remember WHICH ACCOUNT uploaded a track.
 *
 * The track belongs to a persona (that is who published it, and
 * who the public sees), but a persona can be managed by several
 * accounts, and a `contributor` only manages their OWN
 * contributions. The column is internal provenance -- it is never
 * rendered on the public site, so the people behind a persona stay
 * invisible.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tracks', function (Blueprint $table): void {
            $table->foreignId('uploaded_by')
                ->nullable()
                ->after('persona_id')
                ->constrained('users')
                ->nullOnDelete();

            // The storage quota measures the account's occupancy
            // through this column on EVERY page render (the header
            // shows the usage), so it is indexed.
            $table->index('uploaded_by');
        });

        // Existing rows: the account that created the persona is the
        // best guess for who uploaded them.
        DB::table('tracks')->update([
            'uploaded_by' => DB::raw('(select created_by from personas where personas.id = tracks.persona_id)'),
        ]);
    }

    public function down(): void
    {
        Schema::table('tracks', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('uploaded_by');
        });
    }
};
