<?php

declare(strict_types=1);

namespace App\Livewire\Actions;

use App\Models\Listen;
use App\Models\Track;
use App\Models\User;
use App\Support\PlayOrigin;
use App\Support\Throttle;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Records a single playback event. The counter-cache is updated via
 * `Listen::created` — this action only inserts the row.
 *
 * Dedup strategy — a listen counts once per WINDOW, not once ever:
 *  - Authed user: one listen per (track_id, user_id) per window.
 *  - Anonymous: one listen per (track_id, session_token) per window,
 *    where the token is a stable hash of IP + User-Agent.
 *
 * The window (`DEDUPE_WINDOW_SECONDS`, 30 minutes) is what stops a
 * page reload, a seek back and forth or a stuck tab from inflating
 * the count, while letting a genuine replay -- the user coming back
 * to a track tomorrow -- count again. The previous "once ever" rule
 * made the counter look broken: a listener who played a track once
 * could never move its number again.
 */
class RecordListen
{
    /**
     * How long a user has to have been listening before a play
     * counts (the player measures LISTENING time, not the position,
     * and counts a track that ends sooner as well).
     */
    public const DEDUPE_THRESHOLD_SECONDS = 30;

    /** A replay inside this window is the same listen. */
    public const DEDUPE_WINDOW_SECONDS = 1800;

    public function __construct(private readonly PlayOrigin $origin) {}

    /**
     * Record the play. Returns true when a NEW listen was counted.
     */
    public function record(Track $track, ?Request $request = null): bool
    {
        // The visitor is either a signed-in account or an anonymous
        // listener. The account is read through `auth()->user()` --
        // the id only means something together with the account it
        // belongs to.
        $user = auth()->user();
        $userId = $user instanceof User ? $user->id : null;
        $sessionToken = $userId === null ? $this->tokenFor($request) : null;

        // The rule lives in the policy (`TrackPolicy::listen`): only a
        // track the visitor may hear can be counted.
        if (! Gate::forUser($user)->allows('listen', $track)) {
            return false;
        }

        // Rate limit: 60 listens a minute. The dedupe token is a
        // hash of IP + User-Agent, which a client can rotate, so
        // the listen budget is what actually stops a play-count
        // inflation attack.
        Throttle::hit(
            'listens:'.($userId !== null ? 'user:'.$userId : 'anon:'.substr($sessionToken, 0, 16)),
            60,
            60,
        );

        $key = array_filter([
            'track_id' => $track->id,
            'user_id' => $userId,
            'session_token' => $sessionToken,
        ], fn ($v) => $v !== null);

        // The same listener inside the window: the play has already
        // been counted, nothing to add.
        $recent = Listen::query()
            ->where($key)
            ->where('played_at', '>=', now()->subSeconds(self::DEDUPE_WINDOW_SECONDS))
            ->exists();

        if ($recent) {
            return false;
        }

        Listen::query()->create($key + ['played_at' => now()] + $this->audience($request));

        return true;
    }

    /**
     * Where the play came from: the country of the listener, the
     * page it was played on and the site it was referred from.
     *
     * The address itself is never stored -- it is looked up in the
     * geocoding database and thrown away.
     *
     * @return array{country_code: ?string, source: ?string, referrer_host: ?string}
     */
    private function audience(?Request $request): array
    {
        return $this->origin->resolve($request);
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
