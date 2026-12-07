<?php

declare(strict_types=1);

namespace App\Concerns;

use Illuminate\Support\Facades\Gate;

/**
 * The guard of the admin panel.
 *
 * The panel is opened by a route that carries
 * `App\Http\Middleware\EnsureUserCanAccessAdmin`, but a Livewire
 * component does not re-run the route's middleware on every update
 * (Livewire only persists its own default middleware), so the
 * component has to ask for the gate itself.
 *
 * Every admin component uses this trait and calls
 * `guardAdminAccess()` in its `mount()`. The mutation goes further:
 * every admin ACTION re-checks its own permission on the server, so
 * a hand-crafted call cannot reach past the gate.
 */
trait RequiresAdminAccess
{
    /**
     * Abort unless the signed-in account may open the admin panel.
     */
    protected function guardAdminAccess(): void
    {
        Gate::authorize('view-admin');
    }
}
