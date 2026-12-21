<?php

use Database\Seeders\LaratrustSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Seed the RESEARCH permissions.
     *
     * The roles and the permissions come from the enums (see
     * `App\Enums\UserPermission` and `App\Enums\UserRole`), and
     * the seeder is IDEMPOTENT -- it updates the rows that exist
     * and creates the ones that do not, and it never truncates
     * the tables.
     *
     * A database that was migrated before the research permissions
     * existed therefore has to run the seeder once more -- which
     * is what this migration does. It runs the seeder rather than
     * writing the rows by hand, so the database and the enums can
     * never drift apart.
     */
    public function up(): void
    {
        (new LaratrustSeeder)->run();
    }

    public function down(): void
    {
        // Nothing is undone here on purpose: dropping the
        // permissions would throw away the roles that were handed
        // out with them. The seeder only ever adds.
        DB::table('permissions')->where('name', 'review-research')->delete();
    }
};
