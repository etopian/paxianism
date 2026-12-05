<?php

use Database\Seeders\LaratrustSeeder;
use Illuminate\Database\Migrations\Migration;

/**
 * The Laratrust roles and permissions.
 *
 * These rows are DATA, but they are also part of the schema in
 * every sense that matters: the application checks them on every
 * request (`hasUserPermission()`), and a database that does not
 * have the `manage-personas` permission row behaves as if the
 * account held NO permission at all -- the persona pages then hide
 * their "create" button from everybody, including the
 * administrators.
 *
 * That is why they are seeded by a MIGRATION and not only by the
 * seeder: `php artisan migrate` on a fresh installation now leaves
 * the database with the roles and the permissions it needs. The
 * seeder (`Database\Seeders\LaratrustSeeder`) stays for the times
 * when the enums grow a new case -- it is idempotent, so running
 * it again adds the new row and refreshes the old ones without
 * touching the roles that were handed out.
 *
 * The rows themselves come from the `UserRole` and `UserPermission`
 * enums, so the database and the code cannot drift apart.
 */
return new class extends Migration
{
    /**
     * Create (or refresh) the roles and the permissions.
     */
    public function up(): void
    {
        (new LaratrustSeeder)->run();
    }

    /**
     * There is nothing to undo.
     *
     * The roles and the permissions are data, not schema: dropping
     * them would throw away the roles that were handed out to the
     * accounts (and the accounts would keep the orphaned pivot
     * rows). The migration only ever ADDS rows.
     */
    public function down(): void
    {
        //
    }
};
