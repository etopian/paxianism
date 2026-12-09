<?php

declare(strict_types=1);

namespace App\Livewire\Services;

use App\Models\Persona;
use App\Models\Service;
use Illuminate\Contracts\View\View;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * The services ONE persona offers --
 * rendered as the profile's "Services"
 * tab (`/p/{persona:slug}/services`).
 *
 * A visitor sees the public services
 * only; the accounts that MANAGE the
 * persona also see their drafts (with a
 * "Draft" badge) and get the "Add
 * service" button.
 *
 * The list is mounted INSIDE the profile,
 * so the services read as a tab of the
 * profile rather than a separate page --
 * the same pattern the articles tab
 * uses. The component can render its own
 * header (`$showHeader`) for a
 * standalone mount, but the profile tab
 * turns it off.
 *
 * @property-read bool $canPublish
 */
class PersonaIndex extends Component
{
    use WithPagination;

    public Persona $persona;

    /**
     * Whether the component renders its own
     * page header. The profile tab passes
     * `false` -- the profile header already
     * says whose page this is.
     */
    public bool $showHeader = true;

    private const PER_PAGE = 12;

    /**
     * Whether the viewer is signed in and
     * may publish content on this persona
     * (the "Add service" button and the
     * drafts).
     */
    #[Computed]
    public function canPublish(): bool
    {
        $viewer = Auth::user();

        return $viewer !== null
            && Gate::forUser($viewer)->allows('publish', $this->persona);
    }

    /**
     * The persona's services, newest first.
     * A manager sees the drafts too; a
     * visitor sees the public ones only.
     *
     * @return LengthAwarePaginator<int, Service>
     */
    #[Computed]
    public function services(): LengthAwarePaginator
    {
        $query = Service::query()
            ->where('persona_id', $this->persona->id)
            ->with('persona:id,name,slug,avatar_path,type');

        if (! $this->canPublish) {
            $query->public();
        }

        return $query
            ->orderByDesc('created_at')
            ->paginate(self::PER_PAGE);
    }

    public function render(): View
    {
        return view('livewire.services.persona-index');
    }
}
