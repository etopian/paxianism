<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('listens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('track_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            // For anonymous listeners, the controller hashes the
            // request IP + User-Agent to a session token. For authed
            // listeners, the user_id alone is the dedupe key.
            $table->string('session_token', 64)->nullable();
            $table->timestamp('played_at')->useCurrent();

            $table->index(['track_id', 'user_id', 'played_at']);
            $table->index(['track_id', 'session_token', 'played_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('listens');
    }
};
