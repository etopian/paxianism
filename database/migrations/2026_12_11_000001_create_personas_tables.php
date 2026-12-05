<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The persona layer.
 *
 * A USER is the account that logs in. A PERSONA is the public
 * musical identity that publishes music and is followed by other
 * personas. The two are separated so one account can run several
 * identities (a solo project, a band, a label) and several accounts
 * can manage one identity.
 *
 * Tables:
 *
 *  - `personas`                 the public identity itself.
 *  - `persona_members`          who may manage it, and as what.
 *  - `persona_invitations`      an invitation to join a team.
 *  - `persona_ownership_history` the auditable ownership trail.
 *
 * `users.default_persona_id` points at the persona the account
 * acts as when nothing else is active (the one created at
 * registration).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('personas', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('type')->default('artist');
            $table->text('bio')->nullable();
            $table->string('location')->nullable();
            $table->string('avatar_path')->nullable();
            $table->string('banner_path')->nullable();
            $table->boolean('is_verified')->default(false);

            // Counter caches, kept in sync by the model events of the
            // content that belongs to the persona (see `Track::boot()`
            // and `Follow::boot()`).
            $table->unsignedInteger('tracks_count')->default(0);
            $table->unsignedInteger('followers_count')->default(0);
            $table->unsignedInteger('following_count')->default(0);

            // The account that created the persona. It is NOT the
            // owner -- ownership lives in `persona_members` (role
            // `owner`) and can be transferred.
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();

            $table->timestamps();

            $table->index('created_by');
            $table->index('type');
        });

        Schema::create('persona_members', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('persona_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role')->default('editor');
            $table->string('status')->default('active');
            $table->timestamp('joined_at')->nullable();
            $table->timestamps();

            $table->unique(['persona_id', 'user_id']);
            $table->index(['user_id', 'status']);
        });

        Schema::create('persona_invitations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('persona_id')->constrained()->cascadeOnDelete();
            $table->foreignId('invited_by')->constrained('users')->cascadeOnDelete();
            $table->foreignId('invited_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('invited_email')->nullable();
            $table->string('role')->default('editor');
            $table->string('token')->unique();
            $table->string('status')->default('pending');
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();

            $table->index(['persona_id', 'status']);
            $table->index(['invited_user_id', 'status']);
            $table->index('invited_email');
        });

        Schema::create('persona_ownership_history', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('persona_id')->constrained()->cascadeOnDelete();
            $table->foreignId('previous_owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('new_owner_id')->constrained('users')->cascadeOnDelete();
            $table->timestamp('transferred_at');

            $table->index(['persona_id', 'transferred_at']);
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->foreignId('default_persona_id')
                ->nullable()
                ->after('current_team_id')
                ->constrained('personas')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('default_persona_id');
        });

        Schema::dropIfExists('persona_ownership_history');
        Schema::dropIfExists('persona_invitations');
        Schema::dropIfExists('persona_members');
        Schema::dropIfExists('personas');
    }
};
