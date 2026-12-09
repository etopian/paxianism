<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Services gain a LOCATION ("Remote", "Berlin", "Studio in Lisbon").
 * A free-form, nullable string: a service may not be tied to a
 * place at all (mixing is usually remote), so the column has to
 * stay optional and the empty value is stored as NULL (the model's
 * `saving` hook trims it).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('services', function (Blueprint $table): void {
            $table->string('location')->nullable()->after('summary');
        });
    }

    public function down(): void
    {
        Schema::table('services', function (Blueprint $table): void {
            $table->dropColumn('location');
        });
    }
};
