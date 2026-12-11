<?php

declare(strict_types=1);

namespace App\Rules;

use App\Support\Turnstile;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * The form field is the challenge: the token the Turnstile widget
 * put in the POST (`cf-turnstile-response`).
 *
 * When the check is OFF the field may be absent -- the rule passes
 * and no HTTP request leaves the server. When it is ON a missing,
 * empty or already-spent token fails with one message for every
 * case: telling a bot WHICH of the three failed would be telling it
 * how close it got.
 */
final class TurnstileToken implements ValidationRule
{
    /**
     * Run the validation rule.
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! Turnstile::enabled()) {
            return;
        }

        if (! Turnstile::verifyToken($value, request()->ip())) {
            $fail(__('The human check failed. Please try again.'));
        }
    }
}
