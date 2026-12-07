<?php

declare(strict_types=1);

namespace App\Livewire\Header;

use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * The account menu -- the "More" popup next to the avatar in the
 * shared app header.
 *
 * It used to be a plain Blade component, so it only ever changed
 * on a full page load: switching the active persona on the
 * personas page left the "View :persona" entry naming the PREVIOUS
 * identity until the user refreshed.
 *
 * It is a Livewire component now and listens for the
 * `persona-changed` event every persona switch dispatches (see
 * `App\Livewire\Personas\Index::announcePersonaChange()`), so the
 * whole popup -- not just the persona entry -- re-renders from the
 * server the moment the identity changes.
 */
class OverflowMenu extends Component
{
    public function mount(): void
    {
        // The header only renders it for a signed-in account; a
        // hand-crafted Livewire request must not get it either.
        // The rule lives in the policy (`UserPolicy::viewAny`).
        abort_unless(Gate::forUser(Auth::user())->allows('viewAny', User::class), 403);
    }

    /**
     * A persona switch happened somewhere else on the page.
     *
     * The body is empty on purpose -- the re-render it triggers is
     * the whole point (see the class docblock).
     */
    #[On('persona-changed')]
    public function refreshMenu(): void
    {
        //
    }

    public function render(): View
    {
        /** @var view-string $view */
        $view = 'livewire.header.overflow-menu';

        return view($view);
    }
}
