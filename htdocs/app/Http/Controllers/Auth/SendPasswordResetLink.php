<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Rules\TurnstileToken;
use App\Support\Turnstile;
use Illuminate\Contracts\Support\Responsable;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\Http\Controllers\PasswordResetLinkController;
use Laravel\Fortify\Http\Requests\SendPasswordResetLinkRequest;

/**
 * Fortify's "email me a reset link" endpoint, with the human check in
 * front of the mailer (docs/TURNSTILE.md).
 *
 * The endpoint is exactly what a bot farms: one POST per address, no
 * account needed, and every POST that gets past the gate burns a mail
 * send. The check therefore runs BEFORE the parent hands the address
 * to the password broker.
 *
 * The class is swapped in through the container
 * (`FortifyServiceProvider::register()`) -- Fortify's own routes
 * resolve the controller through it, so no route has to change.
 */
final class SendPasswordResetLink extends PasswordResetLinkController
{
    /**
     * Send a reset link to the given user.
     */
    public function store(SendPasswordResetLinkRequest $request): Responsable
    {
        if (Turnstile::enabled()) {
            $check = Validator::make(
                ['cf-turnstile-response' => (string) $request->input('cf-turnstile-response')],
                ['cf-turnstile-response' => ['required', 'string', new TurnstileToken]],
            );

            // The failure is REMAPPED to the email field on purpose:
            // Flux's email input renders its own error for that key,
            // so the message lands under the field the visitor is
            // looking at (there is no `cf-turnstile-response` input
            // on the form to hang it on).
            if ($check->fails()) {
                throw ValidationException::withMessages([
                    Fortify::email() => $check->errors()->all(),
                ]);
            }
        }

        return parent::store($request);
    }
}
