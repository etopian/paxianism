<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Two settings of the persona layer:
 *
 *  - `users.personas_limit` -- how many personas an account may
 *    own. The default is 5; 0 means UNLIMITED (the same
 *    convention as `storage_limit_seconds`: an administrator who
 *    types 0 means "no limit", not "no personas"). Every
 *    registration creates ONE default persona, so the limit is
 *    about the personas on top of that one.
 *
 *  - `personas.hidden_sections` -- the profile sections (the tabs
 *    of the public profile) the persona switched off. It stores
 *    the sections that are HIDDEN, not the ones that are visible:
 *    a section added to the app later is visible by default and
 *    does not need a migration.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->unsignedInteger('personas_limit')
                ->default(5)
                ->after('default_persona_id')
                ->comment('How many personas the account may own. 0 means unlimited.');
        });

        Schema::table('personas', function (Blueprint $table): void {
            $table->json('hidden_sections')
                ->nullable()
                ->after('is_verified')
                ->comment('The profile sections (tab slugs) the persona switched off.');
        });
    }

    public function down(): void
    {
        Schema::table('personas', function (Blueprint $table): void {
            $table->dropColumn('hidden_sections');
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('personas_limit');
        });
    }
};
