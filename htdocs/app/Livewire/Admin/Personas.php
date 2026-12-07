<?php

declare(strict_types=1);

namespace App\Livewire\Admin;

use App\Concerns\RequiresAdminAccess;
use App\Enums\PersonaRole;
use App\Enums\PersonaType;
use App\Livewire\Admin\Actions\AssignPersonaMember;
use App\Livewire\Admin\Actions\SetPersonaBlocked;
use App\Models\Persona;
use App\Models\User;
use Flux\Flux;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * The persona management page of the admin panel.
 *
 * Lists the PUBLIC IDENTITIES (searchable by persona name / slug and
 * by the OWNING ACCOUNT's name or email, filterable by persona type
 * and by blocked state) and lets a moderator block or unblock a
 * persona.
 *
 * The owner column is the reason this page exists: moderation acts
 * on a public identity, but the moderator has to be able to see (and
 * find) the account behind it. This page is an ACCOUNT surface, so
 * the account names are rendered as PLAIN TEXT -- they are never
 * linked (see AGENTS.md: account names on moderation surfaces are
 * unlinked).
 *
 * Blocking goes through `App\Livewire\Admin\Actions\SetPersonaBlocked`,
 * which re-checks the `moderate-content` permission on the server --
 * the buttons in the table only control what is VISIBLE.
 *
 * @property-read LengthAwarePaginator<int, Persona> $personas
 * @property-read bool $canModerate
 * @property-read bool $canAssignPersonas
 * @property-read Collection<int, User> $assignUserResults
 * @property-read Persona|null $assignPersona
 * @property-read User|null $assignUser
 * @property-read Persona|null $membersPersona
 */
#[Layout('layouts.admin')]
#[Title('Personas')]
class Personas extends Component
{
    use RequiresAdminAccess;

    /**
     * The panel is gated by the route (`EnsureUserCanAccessAdmin`),
     * but a Livewire component does not re-run the route's
     * middleware on every update -- so the component asks for the
     * `view-admin` gate itself.
     */
    public function mount(): void
    {
        $this->guardAdminAccess();
    }

    use WithPagination;

    /**
     * The free-text search. Matches the persona's name and slug and
     * the owning account's name and email address.
     */
    #[Url(as: 'q')]
    public string $search = '';

    /**
     * Filter by persona type (`artist`, `band`, ...). Empty means
     * "every type".
     */
    #[Url]
    public string $type = '';

    /**
     * Filter by persona state: `blocked`, `active` or empty for
     * "both".
     */
    #[Url]
    public string $status = '';

    /**
     * The personas of the page, after the filters.
     *
     * The query runs WITHOUT any visibility scoping on purpose: the
     * admin page is where blocked personas are listed and reviewed.
     *
     * @return LengthAwarePaginator<int, Persona>
     */
    #[Computed]
    public function personas(): LengthAwarePaginator
    {
        $query = Persona::query()
            ->with(['memberships.user:id,name,email,username'])
            ->orderBy('created_at', 'desc');

        if ($this->search !== '') {
            $needle = '%'.str_replace('%', '\%', $this->search).'%';

            $query->where(function ($query) use ($needle): void {
                $query->where('name', 'like', $needle)
                    ->orWhere('slug', 'like', $needle)
                    // Find a persona through the account behind it:
                    // the moderation flow usually starts from a
                    // report that names the account.
                    ->orWhereHas('memberships', function ($query) use ($needle): void {
                        $query->whereHas('user', function ($query) use ($needle): void {
                            $query->where('name', 'like', $needle)
                                ->orWhere('email', 'like', $needle);
                        });
                    });
            });
        }

        if ($this->type !== '') {
            $query->where('type', $this->type);
        }

        if ($this->status === 'blocked') {
            $query->whereNotNull('blocked_at');
        } elseif ($this->status === 'active') {
            $query->whereNull('blocked_at');
        }

        return $query->paginate(20);
    }

    /**
     * Go back to the first page when the filters change -- otherwise
     * the visitor may end up on an empty page 4.
     */
    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedType(): void
    {
        $this->resetPage();
    }

    public function updatedStatus(): void
    {
        $this->resetPage();
    }

    /**
     * Clear every filter.
     */
    public function resetFilters(): void
    {
        $this->reset('search', 'type', 'status');
        $this->resetPage();
    }

    /**
     * Block the given persona, or unblock it when it is already
     * blocked.
     */
    public function toggleBlocked(int $personaId): void
    {
        $actor = Auth::user();
        $target = Persona::query()->find($personaId);

        if ($actor === null || $target === null) {
            return;
        }

        try {
            (new SetPersonaBlocked)->handle($target, ! $target->isBlocked());
        } catch (AuthorizationException $exception) {
            Flux::toast(variant: 'danger', text: $exception->getMessage());

            return;
        }

        Flux::toast(
            variant: 'success',
            text: $target->isBlocked()
                ? __(':name has been blocked. Its public pages are hidden.', ['name' => $target->name])
                : __(':name is visible again.', ['name' => $target->name]),
        );
    }

    /*
    |--------------------------------------------------------------------------
    | The team of a persona
    |--------------------------------------------------------------------------
    |
    | The "Owner" column opens a modal with EVERY account that is
    | associated with the persona and the role it holds there. It
    | is the place where a moderator sees who is behind a public
    | identity -- and every account links to the user admin page,
    | filtered to that account.
    |
    */

    /**
     * Whether the "team" modal is open. Bound to the modal with
     * `wire:model`, so it cannot be `#[Locked]`.
     */
    public bool $showMembersModal = false;

    /**
     * The persona whose team is shown. Locked: the client may not
     * point the modal at another persona than the one the server
     * opened it for.
     */
    #[Locked]
    public ?int $membersPersonaId = null;

    /**
     * Open the "team" modal for the given persona.
     */
    public function openMembers(int $personaId): void
    {
        $persona = Persona::query()->find($personaId);

        if ($persona === null) {
            return;
        }

        $this->membersPersonaId = $persona->id;
        $this->showMembersModal = true;
    }

    /**
     * Close the modal.
     */
    public function closeMembers(): void
    {
        $this->showMembersModal = false;
        $this->membersPersonaId = null;
    }

    /**
     * The persona whose team is shown, with its team.
     */
    #[Computed]
    public function membersPersona(): ?Persona
    {
        if ($this->membersPersonaId === null) {
            return null;
        }

        return Persona::query()
            ->with(['memberships.user:id,name,email,username'])
            ->find($this->membersPersonaId);
    }

    /*
    |--------------------------------------------------------------------------
    | Assigning a persona to an account
    |--------------------------------------------------------------------------
    |
    | The moderation counterpart of the persona's own team page: the
    | administrator puts an account on a persona's team with a role.
    | The action behind it re-checks the permission on the server.
    |
    */

    /**
     * Whether the "assign" modal is open. Bound to the modal with
     * `wire:model`, so it cannot be `#[Locked]`.
     */
    public bool $showAssignModal = false;

    /**
     * The persona the account is being put on the team of. Locked:
     * the client may not point the modal at another persona than
     * the one the server opened it for.
     */
    #[Locked]
    public ?int $assignPersonaId = null;

    /**
     * The free-text search for the account.
     */
    public string $assignSearch = '';

    /**
     * The id of the account that was picked.
     *
     * NOT locked: the client picks it in the select. It is
     * untrusted input -- the action looks the account up by id and
     * does nothing when it does not exist.
     */
    public ?int $assignUserId = null;

    /**
     * The role the account is put on the team with.
     */
    public string $assignRole = 'editor';

    /**
     * Open the "assign" modal for the given persona.
     */
    public function openAssign(int $personaId): void
    {
        $actor = Auth::user();

        // The rule lives in the policy (`PersonaPolicy::assignMember`).
        if ($actor === null || ! Gate::forUser($actor)->allows('assignMember', Persona::class)) {
            return;
        }

        $persona = Persona::query()->find($personaId);

        if ($persona === null) {
            return;
        }

        $this->assignPersonaId = $persona->id;
        $this->assignSearch = '';
        $this->assignUserId = null;
        $this->assignRole = PersonaRole::Editor->value;
        $this->showAssignModal = true;

        $this->resetValidation();
    }

    /**
     * Close the modal without assigning anything.
     */
    public function closeAssign(): void
    {
        $this->showAssignModal = false;
        $this->assignPersonaId = null;
        $this->assignUserId = null;
        $this->assignSearch = '';
    }

    /**
     * The accounts the modal offers, filtered by the search.
     *
     * @return Collection<int, User>
     */
    #[Computed]
    public function assignUserResults(): Collection
    {
        // The list is only filled once the administrator typed
        // something: the modal then offers the accounts that match
        // the search instead of every account of the platform.
        if (trim($this->assignSearch) === '') {
            return collect();
        }

        $needle = '%'.str_replace('%', '\\%', trim($this->assignSearch)).'%';

        return User::query()
            ->where(function ($query) use ($needle): void {
                $query->where('name', 'like', $needle)
                    ->orWhere('username', 'like', $needle)
                    ->orWhere('email', 'like', $needle);
            })
            ->orderBy('name')
            ->limit(20)
            ->get();
    }

    /**
     * Put the picked account on the persona's team.
     */
    public function saveAssign(): void
    {
        $actor = Auth::user();
        $persona = $this->assignPersona;
        $member = $this->assignUser;
        $role = PersonaRole::tryFrom($this->assignRole);

        if ($actor === null || $persona === null || $member === null || $role === null) {
            $this->closeAssign();

            return;
        }

        try {
            (new AssignPersonaMember)->handle($actor, $persona, $member, $role);
        } catch (AuthorizationException $exception) {
            Flux::toast(variant: 'danger', text: $exception->getMessage());

            return;
        }

        $this->closeAssign();

        Flux::toast(
            variant: 'success',
            text: __(':name is now :role of :persona.', [
                'name' => $member->name,
                'role' => strtolower($role->label()),
                'persona' => $persona->name,
            ]),
        );
    }

    /**
     * The persona the account is being put on the team of.
     */
    #[Computed]
    public function assignPersona(): ?Persona
    {
        if ($this->assignPersonaId === null) {
            return null;
        }

        return Persona::query()->find($this->assignPersonaId);
    }

    /**
     * The account that was picked.
     */
    #[Computed]
    public function assignUser(): ?User
    {
        if ($this->assignUserId === null) {
            return null;
        }

        return User::query()->find($this->assignUserId);
    }

    /**
     * Whether the signed-in administrator may put accounts on a
     * persona's team.
     */
    #[Computed]
    public function canAssignPersonas(): bool
    {
        $actor = Auth::user();

        // The rule lives in the policy (`PersonaPolicy::assignMember`).
        return $actor !== null && Gate::forUser($actor)->allows('assignMember', Persona::class);
    }

    /**
     * Whether the signed-in administrator may block personas.
     */
    #[Computed]
    public function canModerate(): bool
    {
        $actor = Auth::user();

        // The rule lives in the policy (`PersonaPolicy::block`).
        return $actor !== null && Gate::forUser($actor)->allows('block', Persona::class);
    }

    /**
     * The account whose name is shown in the "Owner" column.
     *
     * Ownership is a ROLE on the membership (not a column), so this
     * walks the eager-loaded memberships and picks the owner row.
     * Several owners are possible; the newest owner wins (an
     * ownership transfer adds a new owner row and demotes the old
     * one).
     */
    public function ownerLabel(Persona $persona): string
    {
        $user = $this->ownerUser($persona);

        if ($user === null) {
            return __('No owner');
        }

        return $user->name.' ('.$user->email.')';
    }

    /**
     * The account that owns the persona (the newest owner row).
     *
     * Ownership is a ROLE on the membership, so this walks the
     * eager-loaded memberships.
     */
    public function ownerUser(Persona $persona): ?User
    {
        $owner = $persona->memberships
            ->filter(fn ($membership) => $membership->role === PersonaRole::Owner)
            ->sortByDesc('id')
            ->first();

        return $owner?->user;
    }

    public function render(): View
    {
        // Livewire v4 does NOT expose computed properties as bare
        // view variables, so everything is passed explicitly.
        return view('livewire.admin.personas', [
            'personas' => $this->personas,
            'canModerate' => $this->canModerate,
            'canAssignPersonas' => $this->canAssignPersonas,
            'personaTypes' => PersonaType::cases(),
            'personaRoles' => PersonaRole::cases(),
            'assignUserResults' => $this->assignUserResults,
            'membersPersona' => $this->membersPersona,
        ]);
    }
}
