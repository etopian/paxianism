<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Persona;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/**
 * The persona the signed-in account is currently acting as.
 *
 * Every public interaction -- a like, a repost, a follow, a
 * comment, an upload, a playlist, an article, an event -- goes into
 * the ACTIVE persona, never into the account. This class is the one
 * place that resolves it, so an action can never accidentally write
 * to the wrong identity.
 *
 * A guest has no persona, and an account that manages none (an
 * account created before the persona layer, or one whose only
 * persona was deleted) has none either: both cases return `null` and
 * the calling action treats it as "not allowed".
 */
final class ActingPersona
{
    /**
     * The active persona of the signed-in account, or null.
     */
    public static function current(): ?Persona
    {
        $user = Auth::user();

        if (! $user instanceof User) {
            return null;
        }

        return $user->activePersona();
    }

    /**
     * The id of the active persona, or null.
     */
    public static function id(): ?int
    {
        return self::current()?->id;
    }

    /**
     * The active persona, or a validation error for the given field.
     *
     * Used by the actions that MUST act as somebody (posting a
     * comment, uploading a track): a signed-out visitor, or an
     * account without a persona, gets a readable message instead of
     * a null-pointer further down.
     *
     * @throws ValidationException
     */
    public static function require(string $field = 'body', ?string $message = null): Persona
    {
        $persona = self::current();

        if ($persona === null) {
            throw ValidationException::withMessages([
                $field => [$message ?? __('You need a persona to do that.')],
            ]);
        }

        return $persona;
    }
}
