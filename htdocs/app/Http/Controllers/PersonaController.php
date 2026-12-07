<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Persona;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;

/**
 * Switch the ACTIVE persona.
 *
 * The active persona is a SESSION value (`active_persona_id`,
 * see `User::setActivePersona()`): it decides which identity the
 * account's likes, reposts, comments and posts belong to while it
 * browses. The banner at the top of the page names it and links
 * here.
 *
 * Both routes are POST: switching changes the session, so it must
 * not be a GET a crawler or a link prefetcher could trip.
 */
class PersonaController extends Controller
{
    public function activate(Persona $persona): RedirectResponse
    {
        $user = Auth::user();

        abort_if($user === null, 401);

        // Only a manager may act as a persona -- and the session
        // setter validates the membership again.
        abort_unless($persona->isManagedBy($user), 403);

        $user->setActivePersona($persona);

        // Back to where the switch came from; the banner updates
        // with the next render.
        return redirect()->back();
    }

    public function deactivate(): RedirectResponse
    {
        $user = Auth::user();

        if ($user !== null) {
            $user->clearActivePersona();
        }

        return redirect()->back();
    }
}
