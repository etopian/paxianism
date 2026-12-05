<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Moderation: a blocked persona.
 *
 * `blocked_at` is the persona-level counterpart of `users.disabled_at`:
 * an ACCOUNT suspension stops the sign-in, a PERSONA block removes the
 * public identity. A blocked persona
 *
 *  - 404s on its public profile for everybody except its managing
 *    accounts and the accounts holding the `moderate-content`
 *    permission (the reviewers need to see what they blocked),
 *  - disappears from every public feed: its tracks are hidden by the
 *    `persona_not_blocked` global scope on `Track` (see
 *    `App\Models\Track::boot()`), and the persona listings (search,
 *    mentions, sitemap) filter the column directly,
 *  - keeps ALL of its data -- tracks, playlists, comments, likes --
 *    and its owners keep full access to it, exactly like a suspended
 *    account keeps its data. Unblocking restores everything.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('personas', function (Blueprint $table): void {
            $table->timestamp('blocked_at')->nullable()->after('is_verified');
            $table->index('blocked_at');
        });
    }

    public function down(): void
    {
        Schema::table('personas', function (Blueprint $table): void {
            $table->dropIndex(['blocked_at']);
            $table->dropColumn('blocked_at');
        });
    }
};
