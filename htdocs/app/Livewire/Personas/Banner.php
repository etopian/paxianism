<?php

declare(strict_types=1);

namespace App\Livewire\Personas;

use App\Models\Persona;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * The "acting as" banner in the app header.
 *
 * The banner used to be a plain Blade component rendered by the
 * shared header, so switching the active persona from the personas
 * page (a Livewire action) left the header showing the OLD
 * identity until the next full page load -- the user had to
 * refresh to see who they were acting as.
 *
 * It is a Livewire component now, and it listens for the
 * `persona-changed` event that every persona switch dispatches.
 * The handler does nothing on purpose: the re-render it triggers
 * re-reads the session, which is where the active persona lives.
 */
class Banner extends Component
{
    /**
     * A persona switch happened somewhere else on the page.
     *
     * The body is empty by design -- the re-render is the whole
     * point (see the class docblock).
     */
    #[On('persona-changed')]
    public function refreshBanner(): void
    {
        //
    }

    public function render(): View
    {
        $user = Auth::user();
        $persona = $user instanceof User ? $user->activePersona() : null;
        $default = $user instanceof User ? $user->defaultPersona() : null;

        $isDefault = $user instanceof User
            && $persona instanceof Persona
            && (int) $user->default_persona_id === (int) $persona->id;

        /** @var view-string $view */
        $view = 'livewire.personas.banner';

        return view($view, [
            'persona' => $persona,
            'isDefault' => $isDefault,
            'defaultName' => $default !== null ? $default->name : __('yourself'),
        ]);
    }
}
