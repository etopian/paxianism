<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\Persona;
use App\Models\User;

/**
 * Test helpers for the persona split.
 *
 * An ACCOUNT (App\Models\User) is the sign-in identity; a PERSONA
 * (App\Models\Persona) is the public one that authors tracks, likes
 * and comments. Tests used to deal with the user only -- these
 * helpers keep the two apart with one line each:
 *
 *     $persona = PersonaTest::personaOf($user);        // the default persona
 *     PersonaTest::actAs($user, $otherPersona);        // switch the active persona
 */
final class PersonaTest
{
    /**
     * The account's default persona (the one created at
     * registration). Every `UserFactory` account has one.
     */
    public static function personaOf(User $user): Persona
    {
        $persona = $user->defaultPersona();

        assert($persona instanceof Persona);

        return $persona;
    }

    /**
     * Sign the account in AND make the given persona (the default
     * one when none is passed) the active one.
     */
    public static function actAs(User $user, ?Persona $persona = null): User
    {
        $persona ??= self::personaOf($user);

        // `actingAs` runs the app's own middleware, which resolves
        // the active persona from the session; setting the session
        // key before the request is the same thing the switcher does.
        session()->put(User::ACTIVE_PERSONA_SESSION_KEY, $persona->id);

        return $user;
    }
}
