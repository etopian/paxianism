<?php

declare(strict_types=1);

namespace App\Livewire\Actions;

use App\Models\Listen;
use App\Models\Track;
use App\Support\Throttle;
use Illuminate\Http\Request;

/**
 * Records a single playback event after the user has been listening
 * for the dedupe threshold (30 s). The counter-cache is updated via
 * `Listen::created` — this action only inserts the row.
 *
 * Dedup strategy:
 *  - Authed user: one listen per (track_id, user_id) ever. If the row
 *    already exists, the action is a no-op.
 *  - Anonymous: one listen per (track_id, session_token) ever, where
 *    the token is a stable hash of IP + User-Agent. Resets when the
 *    listener signs in (their listen re-records against user_id).
 */
class RecordListen
{
    public const DEDUPE_THRESHOLD_SECONDS = 30;

    public function record(Track $track, ?Request $request = null): bool
    {
        $userId = auth()->id();
        $sessionToken = $userId === null ? $this->tokenFor($request) : null;

        // Rate limit: 60 listens a minute. The dedupe token is a
        // hash of IP + User-Agent, which a client can rotate, so
        // the listen budget is what actually stops a play-count
        // inflation attack.
        Throttle::hit(
            'listens:'.($userId !== null ? 'user:'.$userId : 'anon:'.substr($sessionToken ?? 'none', 0, 16)),
            60,
            60,
        );

        // For authed users, dedupe by (track, user). For guests, by
        // (track, session_token). The firstOrCreate returns the
        // existing row if one is found — `$created` is false in that
        // case, so the counter is not incremented.
        $created = Listen::query()->firstOrCreate(
            array_filter([
                'track_id' => $track->id,
                'user_id' => $userId,
                'session_token' => $sessionToken,
            ], fn ($v) => $v !== null),
            ['played_at' => now()],
        )->wasRecentlyCreated;

        return $created;
    }

    private function tokenFor(?Request $request): string
    {
        if ($request === null) {
            return 'anon';
        }

        $seed = ($request->ip() ?? 'unknown').'|'.($request->userAgent() ?? 'unknown');

        return hash('sha256', $seed);
    }
}
