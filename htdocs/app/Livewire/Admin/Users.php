<?php

declare(strict_types=1);

namespace App\Livewire\Admin;

use App\Concerns\RequiresAdminAccess;
use App\Enums\UserRole;
use App\Livewire\Admin\Actions\CreateUserAccount;
use App\Livewire\Admin\Actions\SetUserDisabled;
use App\Livewire\Admin\Actions\SetUserRoles;
use App\Livewire\Admin\Actions\UpdateUserAccount;
use App\Models\Role;
use App\Models\User;
use App\Support\StorageQuota;
use Flux\Flux;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * The user management page of the admin panel.
 *
 * Lists the accounts (searchable, filterable by role and by status)
 * and lets an administrator:
 *
 *  - edit the details of an account (name, username, email, bio,
 *    location),
 *  - change the roles of an account,
 *  - suspend an account (it can no longer sign in) and restore it.
 *
 * Every change goes through an action in
 * `App\Livewire\Admin\Actions` that re-checks the permissions on the
 * server -- the buttons in the table only control what is VISIBLE.
 *
 * @property-read LengthAwarePaginator<int, User> $users
 * @property-read Collection<int, Role> $assignableRoles
 * @property-read User|null $editingUser
 * @property-read User|null $editingAccount
 * @property-read bool $canAssignRoles
 * @property-read bool $canDisableUsers
 * @property-read bool $canManageUsers
 * @property-read bool $canImpersonate
 * @property-read string $editingAccountStorageUsed
 * @property-read int $editingAccountPersonasUsed
 */
#[Layout('layouts.admin')]
#[Title('Users')]
class Users extends Component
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
     * The free-text search. Matches the name, the username and the
     * email address.
     */
    #[Url(as: 'q')]
    public string $search = '';

    /**
     * Filter by role name (`artist`, `admin`, ...). Empty means
     * "every role".
     */
    #[Url]
    public string $role = '';

    /**
     * Filter by account status: `active`, `disabled` or empty for
     * "both".
     */
    #[Url]
    public string $status = '';

    /**
     * Whether the "edit roles" modal is open. Bound to the modal
     * with `wire:model`, so it cannot be `#[Locked]`.
     */
    public bool $showRolesModal = false;

    /**
     * The account whose roles are being edited. Locked: the client
     * may not point the modal at another account than the one the
     * server opened it for.
     */
    #[Locked]
    public ?int $editingUserId = null;

    /**
     * The names of the roles ticked in the modal.
     *
     * @var array<int, string>
     */
    public array $selectedRoles = [];

    /**
     * Whether the "edit account" modal is open. Bound to the modal
     * with `wire:model`, so it cannot be `#[Locked]`.
     */
    public bool $showAccountModal = false;

    /**
     * The account whose details are being edited. Locked: the
     * client may not point the modal at another account than the
     * one the server opened it for.
     */
    #[Locked]
    public ?int $editingAccountId = null;

    /**
     * The display name of the account being edited.
     */
    public string $editName = '';

    /**
     * The profile slug of the account being edited.
     */
    public string $editUsername = '';

    /**
     * The email address of the account being edited.
     */
    public string $editEmail = '';

    /**
     * The audio storage limit of the account being edited, in
     * HOURS ("3" is three hours, "0" is unlimited).
     *
     * A string, so the field can be emptied while it is being
     * typed -- the validation turns it into a number.
     */
    public string $editStorageLimitHours = '';

    /**
     * How many personas the account being edited may own.
     *
     * A number ("5" is five personas, "0" is unlimited -- the same
     * convention as the audio storage limit).
     *
     * A string, so the field can be emptied while it is being
     * typed -- the validation turns it into a number.
     */
    public string $editPersonasLimit = '';

    /*
    |--------------------------------------------------------------------------
    | Creating an account
    |--------------------------------------------------------------------------
    |
    | The "create user" modal. The fields are public properties, so
    | they are untrusted input -- the action re-validates them (see
    | `App\Livewire\Admin\Actions\CreateUserAccount`).
    |
    */

    /**
     * Whether the "create user" modal is open. Bound to the modal
     * with `wire:model`, so it cannot be `#[Locked]`.
     */
    public bool $showCreateModal = false;

    /**
     * The display name of the account being created.
     */
    public string $createName = '';

    /**
     * The profile slug of the account being created.
     */
    public string $createUsername = '';

    /**
     * The email address of the account being created.
     */
    public string $createEmail = '';

    /**
     * The password of the account being created.
     *
     * It is a plain (not `.live`) binding, so the value travels
     * with the submit request only, and the property is emptied the
     * moment the account is created -- the password never reaches
     * the next snapshot.
     */
    public string $createPassword = '';

    /**
     * The confirmation of the password.
     */
    public string $createPasswordConfirmation = '';

    /**
     * Whether the administrator vouches for the email address.
     *
     * An account that was created by an administrator has not
     * received the verification mail, so it would be stuck at the
     * "verify your email" screen. The administrator ticks the box
     * to mark the address as verified.
     */
    public bool $createEmailVerified = true;

    /**
     * The names of the roles the new account gets (besides the
     * default `listener`).
     *
     * @var array<int, string>
     */
    public array $createRoles = [];

    /**
     * Open the "create user" modal.
     */
    public function openCreateModal(): void
    {
        $actor = Auth::user();

        if ($actor === null || ! Gate::forUser($actor)->allows('update', User::class)) {
            return;
        }

        $this->reset([
            'createName',
            'createUsername',
            'createEmail',
            'createPassword',
            'createPasswordConfirmation',
            'createRoles',
        ]);

        $this->createEmailVerified = true;
        $this->showCreateModal = true;

        $this->resetValidation();
    }

    /**
     * Close the modal without creating anything.
     */
    public function closeCreateModal(): void
    {
        $this->showCreateModal = false;

        $this->reset([
            'createName',
            'createUsername',
            'createEmail',
            'createPassword',
            'createPasswordConfirmation',
            'createRoles',
        ]);

        $this->resetValidation();
    }

    /**
     * Create the account the modal describes.
     */
    public function saveCreate(): void
    {
        $actor = Auth::user();

        // The rule lives in the policy (`UserPolicy::create`).
        if ($actor === null || ! Gate::forUser($actor)->allows('create', User::class)) {
            $this->closeCreateModal();

            return;
        }

        // The rules live in the action (so it can never be called
        // with garbage), but the component validates against its OWN
        // property names -- that way the error bag keys match the
        // form fields the messages are rendered under.
        $rules = CreateUserAccount::rules();

        $validated = $this->validate([
            'createName' => $rules['name'],
            'createUsername' => $rules['username'],
            'createEmail' => $rules['email'],
            'createPassword' => $rules['password'],
            'createPasswordConfirmation' => ['required', 'same:createPassword'],
            'createRoles' => ['array'],
            'createRoles.*' => ['string'],
        ], CreateUserAccount::flattenMessages([
            'name' => 'createName',
            'username' => 'createUsername',
            'email' => 'createEmail',
            'password' => 'createPassword',
        ]));

        $created = null;

        try {
            $created = app(CreateUserAccount::class)->handle($actor, [
                'name' => $validated['createName'],
                'username' => $validated['createUsername'],
                'email' => $validated['createEmail'],
                'password' => $validated['createPassword'],
                'password_confirmation' => $validated['createPasswordConfirmation'],
                'email_verified' => $this->createEmailVerified,
                // Handing out roles needs the `assign-roles`
                // permission -- without it the roles are simply not
                // passed on (the action refuses a request that
                // carries them).
                'roles' => $this->canAssignRoles ? $validated['createRoles'] : [],
            ]);
        } catch (AuthorizationException $exception) {
            Flux::toast(variant: 'danger', text: $exception->getMessage());

            return;
        } catch (ValidationException $exception) {
            foreach ($exception->errors() as $key => $messages) {
                $field = match ($key) {
                    'name' => 'createName',
                    'username' => 'createUsername',
                    'email' => 'createEmail',
                    'password', 'password_confirmation' => 'createPassword',
                    default => 'createName',
                };

                throw ValidationException::withMessages([$field => $messages]);
            }
        }

        $this->closeCreateModal();

        Flux::toast(
            variant: 'success',
            text: __('The account of :name has been created.', ['name' => $created->name]),
        );
    }

    /**
     * The account being edited, loaded for the modal.
     */
    #[Computed]
    public function editingUser(): ?User
    {
        if ($this->editingUserId === null) {
            return null;
        }

        return User::query()
            ->with('roles:id,name')
            ->find($this->editingUserId);
    }

    /**
     * The accounts of the page, after the filters.
     *
     * @return LengthAwarePaginator<int, User>
     */
    #[Computed]
    public function users(): LengthAwarePaginator
    {
        $query = User::query()
            ->with('roles:id,name,display_name')
            ->orderBy('created_at', 'desc');

        if ($this->search !== '') {
            $needle = '%'.str_replace('%', '\%', $this->search).'%';

            $query->where(function ($query) use ($needle): void {
                $query->where('name', 'like', $needle)
                    ->orWhere('username', 'like', $needle)
                    ->orWhere('email', 'like', $needle);
            });
        }

        if ($this->role !== '') {
            $query->whereHasRole($this->role);
        }

        if ($this->status === 'disabled') {
            $query->whereNotNull('disabled_at');
        } elseif ($this->status === 'active') {
            $query->whereNull('disabled_at');
        }

        return $query->paginate(20);
    }

    /**
     * The roles an administrator may hand out.
     *
     * The `super_admin` role is NOT in the list for an ordinary
     * administrator -- only a super admin sees (and may therefore
     * also revoke) it.
     *
     * @return Collection<int, Role>
     */
    #[Computed]
    public function assignableRoles(): Collection
    {
        $names = collect(UserRole::assignable())->pluck('value');

        // The rule lives in the policy (`UserPolicy::grantSuperAdmin`).
        $actor = Auth::user();

        if ($actor !== null && Gate::forUser($actor)->allows('grantSuperAdmin', User::class)) {
            $names = $names->push(UserRole::SuperAdmin->value);
        }

        return Role::query()
            ->whereIn('name', $names->all())
            ->orderBy('id')
            ->get();
    }

    /**
     * Go back to the first page when the filters change -- otherwise
     * the visitor may end up on an empty page 4.
     */
    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedRole(): void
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
        $this->reset('search', 'role', 'status');
        $this->resetPage();
    }

    /**
     * Open the "edit roles" modal for the given account.
     */
    public function editRoles(int $userId): void
    {
        $actor = Auth::user();

        if ($actor === null || ! Gate::forUser($actor)->allows('assignRoles', User::class)) {
            return;
        }

        $user = User::query()->with('roles:id,name')->find($userId);

        if ($user === null) {
            return;
        }

        $this->editingUserId = $user->id;
        $this->selectedRoles = $user->roles->pluck('name')->all();
        $this->showRolesModal = true;
    }

    /**
     * Close the modal without saving.
     */
    public function closeRoles(): void
    {
        $this->showRolesModal = false;
        $this->editingUserId = null;
        $this->selectedRoles = [];
    }

    /**
     * Save the roles of the account the modal was opened for.
     */
    public function saveRoles(): void
    {
        $actor = Auth::user();
        $target = $this->editingUser;

        if ($actor === null || $target === null) {
            $this->closeRoles();

            return;
        }

        try {
            (new SetUserRoles)->handle($actor, $target, $this->selectedRoles);
        } catch (AuthorizationException $exception) {
            Flux::toast(variant: 'danger', text: $exception->getMessage());

            return;
        }

        $this->closeRoles();

        Flux::toast(
            variant: 'success',
            text: __('The roles of :name have been updated.', ['name' => $target->name]),
        );
    }

    /**
     * Suspend the given account, or restore it when it is already
     * suspended.
     */
    public function toggleDisabled(int $userId): void
    {
        $actor = Auth::user();
        $target = User::query()->find($userId);

        if ($actor === null || $target === null) {
            return;
        }

        try {
            (new SetUserDisabled)->handle($actor, $target, ! $target->isDisabled());
        } catch (AuthorizationException $exception) {
            Flux::toast(variant: 'danger', text: $exception->getMessage());

            return;
        }

        Flux::toast(
            variant: 'success',
            text: $target->isDisabled()
                ? __(':name has been suspended.', ['name' => $target->name])
                : __(':name can sign in again.', ['name' => $target->name]),
        );
    }

    /**
     * Whether the signed-in administrator may change the roles.
     */
    #[Computed]
    public function canAssignRoles(): bool
    {
        $actor = Auth::user();

        // The rule lives in the policy (`UserPolicy::assignRoles`).
        return $actor !== null && Gate::forUser($actor)->allows('assignRoles', User::class);
    }

    /**
     * Whether the signed-in administrator may suspend accounts.
     */
    #[Computed]
    public function canDisableUsers(): bool
    {
        $actor = Auth::user();

        // The rule lives in the policy (`UserPolicy::disable`).
        return $actor !== null && Gate::forUser($actor)->allows('disable', User::class);
    }

    /**
     * Whether the signed-in administrator may impersonate accounts.
     *
     * ONLY a super admin may impersonate, and only while they are
     * not impersonating somebody themselves.
     */
    #[Computed]
    public function canImpersonate(): bool
    {
        $actor = Auth::user();

        // The rule lives in the policy (`UserPolicy::impersonate`).
        return $actor !== null && Gate::forUser($actor)->allows('impersonate', User::class);
    }

    /**
     * Whether the signed-in administrator may edit the details of an
     * account.
     */
    #[Computed]
    public function canManageUsers(): bool
    {
        $actor = Auth::user();

        // The rule lives in the policy (`UserPolicy::update`).
        return $actor !== null && Gate::forUser($actor)->allows('update', User::class);
    }

    /**
     * Open the "edit account" modal for the given account.
     */
    public function editAccount(int $userId): void
    {
        $actor = Auth::user();

        if ($actor === null || ! Gate::forUser($actor)->allows('update', User::class)) {
            return;
        }

        $user = User::query()->find($userId);

        if ($user === null) {
            return;
        }

        $this->editingAccountId = $user->id;
        $this->editName = (string) $user->name;
        $this->editUsername = (string) $user->username;
        $this->editEmail = (string) $user->email;
        $this->editStorageLimitHours = $this->hoursFromSeconds((new StorageQuota)->limitSeconds($user));
        // The EFFECTIVE allowance: a NULL column falls back to the
        // default, and the field has to show what the account
        // really gets.
        $this->editPersonasLimit = (string) $user->personaLimit();
        $this->showAccountModal = true;

        $this->resetValidation();
    }

    /**
     * Close the modal without saving.
     */
    public function closeAccount(): void
    {
        $this->showAccountModal = false;
        $this->editingAccountId = null;
        $this->editName = '';
        $this->editUsername = '';
        $this->editEmail = '';
        $this->editStorageLimitHours = '';
        $this->editPersonasLimit = '';

        $this->resetValidation();
    }

    /**
     * Save the details of the account the modal was opened for.
     */
    public function saveAccount(): void
    {
        $actor = Auth::user();
        $target = $this->editingAccount;

        if ($actor === null || $target === null) {
            $this->closeAccount();

            return;
        }

        // The rules live in the action (so it can never be called
        // with garbage), but the component validates against its OWN
        // property names -- that way the error bag keys match the
        // form fields the messages are rendered under.
        $rules = UpdateUserAccount::rules($target->id);

        $validated = $this->validate([
            'editName' => $rules['name'],
            'editUsername' => $rules['username'],
            'editEmail' => $rules['email'],
            'editStorageLimitHours' => ['required', 'numeric', 'min:0', 'max:8760'],
            'editPersonasLimit' => ['required', 'integer', 'min:0', 'max:100'],
        ], UpdateUserAccount::flattenMessages(['username' => 'editUsername']));

        try {
            (new UpdateUserAccount)->handle($actor, $target, [
                'name' => $validated['editName'],
                'username' => $validated['editUsername'],
                'email' => $validated['editEmail'],
                'storage_limit_seconds' => $this->secondsFromHours((float) $validated['editStorageLimitHours']),
                'personas_limit' => (int) $validated['editPersonasLimit'],
            ]);
        } catch (AuthorizationException $exception) {
            Flux::toast(variant: 'danger', text: $exception->getMessage());

            return;
        }

        $this->closeAccount();

        Flux::toast(
            variant: 'success',
            text: __('The account of :name has been updated.', ['name' => $target->name]),
        );
    }

    /**
     * The account whose details are being edited, loaded for the
     * modal.
     */
    #[Computed]
    public function editingAccount(): ?User
    {
        if ($this->editingAccountId === null) {
            return null;
        }

        return User::query()->find($this->editingAccountId);
    }

    /**
     * The audio the account being edited has already uploaded, as a
     * human-readable string ("1 h 05 min").
     *
     * The administrator sees how much of the allowance is in use
     * before they change it.
     */
    #[Computed]
    public function editingAccountStorageUsed(): string
    {
        $account = $this->editingAccount;

        if ($account === null) {
            return StorageQuota::durationLabel(0);
        }

        return (new StorageQuota)->usedLabel($account);
    }

    /**
     * How many personas the account being edited OWNS.
     *
     * The administrator sees how much of the allowance is in use
     * before they change it.
     */
    #[Computed]
    public function editingAccountPersonasUsed(): int
    {
        return $this->editingAccount?->ownedPersonasCount() ?? 0;
    }

    /**
     * The audio storage limit in hours, as it is typed in the form
     * ("3", "1.5", "0").
     *
     * Two decimals -- a quota does not need a second of precision,
     * and the value is stored in seconds.
     */
    private function hoursFromSeconds(int $seconds): string
    {
        $hours = round($seconds / 3600, 2);

        return rtrim(rtrim(number_format($hours, 2, '.', ''), '0'), '.');
    }

    /**
     * The audio storage limit in hours, as the seconds it is stored
     * as. Rounded to the nearest minute -- the field is typed in
     * hours, and a quota does not need a second of precision.
     */
    private function secondsFromHours(float $hours): int
    {
        return (int) round($hours * 60) * 60;
    }

    public function render(): View
    {
        return view('livewire.admin.users', [
            'users' => $this->users,
            'assignableRoles' => $this->assignableRoles,
            'editingUser' => $this->editingUser,
            'editingAccount' => $this->editingAccount,
            'editingAccountStorageUsed' => $this->editingAccountStorageUsed,
            'editingAccountPersonasUsed' => $this->editingAccountPersonasUsed,
            'canAssignRoles' => $this->canAssignRoles,
            'canDisableUsers' => $this->canDisableUsers,
            'canManageUsers' => $this->canManageUsers,
            'canImpersonate' => $this->canImpersonate,
        ]);
    }
}
