<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add the `disabled_at` column to the users table.
     *
     * A disabled account is one an administrator has suspended:
     * it can no longer sign in (the login attempt is refused with
     * a clear message) and an already signed-in session is ended on
     * the next request (see `App\Http\Middleware\EnsureUserIsEnabled`).
     *
     * The column is a timestamp rather than a boolean so the admin
     * panel can show WHEN the account was suspended, and NULL means
     * "not suspended" -- which keeps the default row value free of
     * any migration for existing accounts.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->timestamp('disabled_at')->nullable()->after('email_verified_at');

            // The admin panel lists the suspended accounts ("show me
            // only the disabled users"), and the filter is a range
            // scan on a nullable column.
            $table->index('disabled_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropIndex(['disabled_at']);
            $table->dropColumn('disabled_at');
        });
    }
};
