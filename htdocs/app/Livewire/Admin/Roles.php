<?php

declare(strict_types=1);

namespace App\Livewire\Admin;

use App\Concerns\RequiresAdminAccess;
use App\Enums\UserRole;
use App\Livewire\Admin\Actions\CreateRole;
use App\Livewire\Admin\Actions\DeleteRole;
use App\Livewire\Admin\Actions\SetRolePermissions;
use App\Models\Permission;
use App\Models\Role;
use Flux\Flux;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * The role management page of the admin panel.
 *
 * Shows every role (the four built-in ones and the custom ones)
 * with the permissions it carries and how many accounts hold it.
 * An administrator with the `manage-roles` permission can:
 *
 *  - change the permissions of a role,
 *  - create a custom role,
 *  - delete a custom role that nobody holds any more.
 *
 * The built-in roles cannot be deleted, and the permissions of the
 * `super_admin` role are fixed -- it is the root of the hierarchy.
 *
 * @property-read Collection<int, Role> $roles
 * @property-read Collection<int, Permission> $permissions
 * @property-read Role|null $editingRole
 * @property-read bool $canManageRoles
 */
#[Layout('layouts.admin')]
#[Title('Roles')]
class Roles extends Component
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

    /**
     * Whether the "edit permissions" modal is open.
     */
    public bool $showPermissionsModal = false;

    /**
     * The role being edited. Locked: the client may not point the
     * modal at another role than the one the server opened it for.
     */
    #[Locked]
    public ?int $editingRoleId = null;

    /**
     * The names of the permissions ticked in the modal.
     *
     * @var array<int, string>
     */
    public array $selectedPermissions = [];

    /**
     * Whether the "new role" form is open.
     */
    public bool $showCreateForm = false;

    /**
     * The name of the role being created.
     */
    public string $newRoleName = '';

    /**
     * The display name of the role being created.
     */
    public string $newRoleDisplayName = '';

    /**
     * The description of the role being created.
     */
    public string $newRoleDescription = '';

    /**
     * Every role, with its permissions.
     *
     * @return Collection<int, Role>
     */
    #[Computed]
    public function roles(): Collection
    {
        return Role::query()
            ->with('permissions:id,name')
            ->withCount('users')
            ->orderBy('id')
            ->get();
    }

    /**
     * Every permission that exists.
     *
     * @return Collection<int, Permission>
     */
    #[Computed]
    public function permissions(): Collection
    {
        return Permission::query()->orderBy('id')->get();
    }

    /**
     * The role being edited, loaded for the modal.
     */
    #[Computed]
    public function editingRole(): ?Role
    {
        if ($this->editingRoleId === null) {
            return null;
        }

        return Role::query()
            ->with('permissions:id,name')
            ->find($this->editingRoleId);
    }

    /**
     * Whether the signed-in administrator may manage the roles.
     */
    #[Computed]
    public function canManageRoles(): bool
    {
        $actor = Auth::user();

        // The rule lives in the policy (`RolePolicy::create`).
        return $actor !== null && Gate::forUser($actor)->allows('create', Role::class);
    }

    /**
     * Open the "edit permissions" modal for the given role.
     */
    public function editPermissions(int $roleId): void
    {
        $role = Role::query()->with('permissions:id,name')->find($roleId);

        if ($role === null) {
            return;
        }

        $this->editingRoleId = $role->id;
        $this->selectedPermissions = $role->permissions->pluck('name')->all();
        $this->showPermissionsModal = true;
    }

    /**
     * Close the modal without saving.
     */
    public function closePermissions(): void
    {
        $this->showPermissionsModal = false;
        $this->editingRoleId = null;
        $this->selectedPermissions = [];
    }

    /**
     * Save the permissions of the role the modal was opened for.
     */
    public function savePermissions(): void
    {
        $actor = Auth::user();
        $role = $this->editingRole;

        if ($actor === null || $role === null) {
            $this->closePermissions();

            return;
        }

        try {
            (new SetRolePermissions)->handle($actor, $role, $this->selectedPermissions);
        } catch (AuthorizationException $exception) {
            Flux::toast(variant: 'danger', text: $exception->getMessage());

            return;
        }

        $this->closePermissions();

        Flux::toast(
            variant: 'success',
            text: __('The permissions of :name have been updated.', ['name' => $role->display_name ?? $role->name]),
        );
    }

    /**
     * Show the "new role" form.
     */
    public function openCreateForm(): void
    {
        $this->showCreateForm = true;
    }

    /**
     * Hide the "new role" form.
     */
    public function closeCreateForm(): void
    {
        $this->showCreateForm = false;
        $this->newRoleName = '';
        $this->newRoleDisplayName = '';
        $this->newRoleDescription = '';
    }

    /**
     * Create the custom role.
     */
    public function createRole(): void
    {
        $actor = Auth::user();

        if ($actor === null) {
            return;
        }

        try {
            (new CreateRole)->handle(
                $actor,
                $this->newRoleName,
                $this->newRoleDisplayName,
                $this->newRoleDescription !== '' ? $this->newRoleDescription : null,
            );
        } catch (AuthorizationException $exception) {
            Flux::toast(variant: 'danger', text: $exception->getMessage());

            return;
        } catch (ValidationException $exception) {
            foreach ($exception->errors() as $messages) {
                foreach ($messages as $message) {
                    Flux::toast(variant: 'danger', text: $message);
                }
            }

            return;
        }

        $this->closeCreateForm();

        Flux::toast(variant: 'success', text: __('The role has been created.'));
    }

    /**
     * Delete a custom role.
     */
    public function deleteRole(int $roleId): void
    {
        $actor = Auth::user();
        $role = Role::query()->find($roleId);

        if ($actor === null || $role === null) {
            return;
        }

        try {
            (new DeleteRole)->handle($actor, $role);
        } catch (AuthorizationException $exception) {
            Flux::toast(variant: 'danger', text: $exception->getMessage());

            return;
        }

        Flux::toast(variant: 'success', text: __('The role has been deleted.'));
    }

    /**
     * Whether the role is one of the four built-in ones (which cannot
     * be deleted).
     */
    public function isBuiltin(Role $role): bool
    {
        return collect(UserRole::cases())->contains(fn (UserRole $case): bool => $case->value === $role->name);
    }

    public function render(): View
    {
        return view('livewire.admin.roles', [
            'roles' => $this->roles,
            'permissions' => $this->permissions,
            'editingRole' => $this->editingRole,
            'canManageRoles' => $this->canManageRoles,
        ]);
    }
}
