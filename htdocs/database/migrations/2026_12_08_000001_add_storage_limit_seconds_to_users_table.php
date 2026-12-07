<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The per-account audio storage limit.
 *
 * The limit is measured in SECONDS OF AUDIO (the sum of the
 * durations of the account's tracks), because that is what the
 * product promise is made in ("3 hours of audio"). The default is
 * three hours -- 10800 seconds.
 *
 * The column is editable per account from the admin panel
 * (`/admin/users` -> "Edit the account").
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->unsignedInteger('storage_limit_seconds')
                ->default(10800)
                ->after('disabled_at')
                ->comment('The audio storage limit of the account, in seconds of audio.');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('storage_limit_seconds');
        });
    }
};
