<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * A tiny helper for rate limiting a Livewire action.
 *
 * Livewire actions are not HTTP routes, so the `throttle`
 * middleware does not apply to them: every public method of every
 * component is reachable through `/livewire/update` without a
 * per-route limiter. The only thing standing between a bot and an
 * endless comment / like / upload spam is the check inside the
 * action itself -- which is what this class provides.
 *
 * Usage:
 *
 *     Throttle::hit('comments:'.$user->id, 10, 60);
 *
 * The 11th comment from the same user inside a minute throws a
 * `ValidationException`, so the action is refused and the user
 * sees a normal inline error message instead of a 500.
 */
final class Throttle
{
    /**
     * Register the attempt and refuse the action when the caller
     * is over the limit.
     *
     * @param  string  $key  The bucket key (usually `<action>:<user id>`).
     * @param  int  $maxAttempts  How many attempts are allowed per window.
     * @param  int  $decaySeconds  The length of the window.
     *
     * @throws ValidationException when the limit is exceeded.
     */
    public static function hit(string $key, int $maxAttempts, int $decaySeconds = 60): void
    {
        if (RateLimiter::tooManyAttempts($key, $maxAttempts)) {
            $seconds = RateLimiter::availableIn($key);

            throw ValidationException::withMessages([
                'throttle' => __('You are doing that too often. Please try again in :seconds seconds.', [
                    'seconds' => $seconds,
                ]),
            ]);
        }

        RateLimiter::hit($key, $decaySeconds);
    }
}
