{{-- The user management page of the admin panel.

     The table lists the accounts with their roles and their status.
     Two actions are available per row:

       * "Roles" opens the modal with the role checkboxes,
       * "Suspend" / "Restore" disables (or re-enables) the account.

     The buttons are only VISIBLE when the signed-in administrator
     holds the matching permission -- the actions themselves
     re-check the permission on the server (see
     `App\Livewire\Admin\Actions`), because a hidden button is not
     an authorization check. --}}
<div class="mx-auto w-full max-w-[1240px] space-y-4">
    <header class="flex flex-wrap items-end justify-between gap-2">
        <div>
            <h1 class="text-2xl font-semibold">{{ __('Users') }}</h1>
            <p class="text-sm text-zinc-500 dark:text-zinc-400">
                {{ __('Give the accounts their roles and suspend the ones that have to go.') }}
            </p>
        </div>

        {{-- The "create user" button. It is only VISIBLE when the
             signed-in administrator holds the `manage-users`
             permission -- the action behind it re-checks the
             permission on the server. --}}
        @if ($canManageUsers)
            <flux:button
                variant="primary"
                icon="plus"
                wire:click="openCreateModal"
                data-test="admin-create-user-button"
            >
                {{ __('Create user') }}
            </flux:button>
        @endif
    </header>

    {{-- The filters. They are part of the URL (`#[Url]`), so a
         filtered list can be shared or bookmarked. --}}
    <div class="flex flex-wrap items-end gap-3" data-test="admin-users-filters">
        <div class="min-w-[220px] flex-1">
            <label for="admin-user-search" class="mb-1 block text-xs font-medium text-zinc-600 dark:text-zinc-400">
                {{ __('Search') }}
            </label>
            <input
                id="admin-user-search"
                type="search"
                wire:model.live.debounce.300ms="search"
                placeholder="{{ __('Name, username or email') }}"
                class="w-full rounded-md border border-zinc-200 bg-white px-3 py-1.5 text-sm focus:border-zinc-400 focus:outline-none dark:border-zinc-700 dark:bg-zinc-800"
                data-test="admin-users-search"
            />
        </div>

        <div>
            <label for="admin-users-role" class="mb-1 block text-xs font-medium text-zinc-600 dark:text-zinc-400">
                {{ __('Role') }}
            </label>
            <select
                id="admin-users-role"
                wire:model.live="role"
                class="rounded-md border border-zinc-200 bg-white px-3 py-1.5 text-sm focus:border-zinc-400 focus:outline-none dark:border-zinc-700 dark:bg-zinc-800"
                data-test="admin-users-role-filter"
            >
                <option value="">{{ __('Every role') }}</option>
                @foreach ($assignableRoles as $role)
                    <option value="{{ $role->name }}">{{ $role->display_name ?? $role->name }}</option>
                @endforeach
            </select>
        </div>

        <div>
            <label for="admin-users-status" class="mb-1 block text-xs font-medium text-zinc-600 dark:text-zinc-400">
                {{ __('Status') }}
            </label>
            <select
                id="admin-users-status"
                wire:model.live="status"
                class="rounded-md border border-zinc-200 bg-white px-3 py-1.5 text-sm focus:border-zinc-400 focus:outline-none dark:border-zinc-700 dark:bg-zinc-800"
                data-test="admin-users-status-filter"
            >
                <option value="">{{ __('Every account') }}</option>
                <option value="active">{{ __('Active') }}</option>
                <option value="disabled">{{ __('Suspended') }}</option>
            </select>
        </div>

        <button
            type="button"
            wire:click="resetFilters"
            class="inline-flex items-center gap-1.5 rounded-md border border-zinc-200 px-3 py-1.5 text-sm text-zinc-600 hover:bg-zinc-100 dark:border-zinc-700 dark:text-zinc-300 dark:hover:bg-zinc-800"
            data-test="admin-users-reset"
        >
            <flux:icon.x-circle class="h-4 w-4" />
            {{ __('Reset') }}
        </button>
    </div>

    {{-- The table. --}}
    <div class="overflow-x-auto rounded-lg border border-zinc-200 bg-white dark:border-zinc-800 dark:bg-zinc-900">
        <table class="w-full min-w-[720px] text-left text-sm" data-test="admin-users-table">
            <thead class="border-b border-zinc-200 text-xs uppercase tracking-wide text-zinc-500 dark:border-zinc-800 dark:text-zinc-400">
                <tr>
                    <th scope="col" class="px-4 py-3 font-medium">{{ __('Account') }}</th>
                    <th scope="col" class="px-4 py-3 font-medium">{{ __('Email') }}</th>
                    <th scope="col" class="px-4 py-3 font-medium">{{ __('Roles') }}</th>
                    <th scope="col" class="px-4 py-3 font-medium">{{ __('Status') }}</th>
                    <th scope="col" class="px-4 py-3 text-right font-medium">{{ __('Actions') }}</th>
                </tr>
            </thead>

            <tbody class="divide-y divide-zinc-200 dark:divide-zinc-800">
                @forelse ($users as $user)
                    <tr wire:key="admin-user-{{ $user->id }}" data-test="admin-user-row">
                        <td class="px-4 py-3">
                            <div class="flex items-center gap-3">
                                <flux:avatar :initials="$user->initials()" size="sm" />
                                <div class="min-w-0">
                                    <p class="truncate font-medium">{{ $user->name }}</p>
                                    <p class="truncate text-xs text-zinc-500 dark:text-zinc-400">{{ '@'.$user->username }}</p>
                                </div>
                            </div>
                        </td>

                        <td class="px-4 py-3 text-zinc-600 dark:text-zinc-400">{{ $user->email }}</td>

                        <td class="px-4 py-3">
                            <div class="flex flex-wrap gap-1">
                                @forelse ($user->roles as $role)
                                    <span
                                        class="rounded-full bg-zinc-100 px-2 py-0.5 text-xs font-medium text-zinc-700 dark:bg-zinc-800 dark:text-zinc-200"
                                        data-test="admin-user-role"
                                    >
                                        {{ $role->display_name ?? $role->name }}
                                    </span>
                                @empty
                                    <span class="text-xs text-zinc-400">{{ __('No role') }}</span>
                                @endforelse
                            </div>
                        </td>

                        <td class="px-4 py-3">
                            @if ($user->isDisabled())
                                <span
                                    class="rounded-full bg-rose-100 px-2 py-0.5 text-xs font-medium text-rose-700 dark:bg-rose-950 dark:text-rose-300"
                                    data-test="admin-user-status"
                                >
                                    {{ __('Suspended') }}
                                </span>
                            @else
                                <span
                                    class="rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-medium text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300"
                                    data-test="admin-user-status"
                                >
                                    {{ __('Active') }}
                                </span>
                            @endif
                        </td>

                        <td class="px-4 py-3">
                            <div class="flex items-center justify-end gap-2">
                                @if ($canManageUsers)
                                    <button
                                        type="button"
                                        wire:click="editAccount({{ $user->id }})"
                                        class="inline-flex items-center gap-1 rounded-md border border-zinc-200 px-2.5 py-1 text-xs font-medium text-zinc-700 hover:bg-zinc-100 dark:border-zinc-700 dark:text-zinc-200 dark:hover:bg-zinc-800"
                                        data-test="admin-user-edit-account"
                                    >
                                        <flux:icon.pencil-square class="h-3.5 w-3.5" />
                                        {{ __('Edit') }}
                                    </button>
                                @endif

                                @if ($canAssignRoles)
                                    <button
                                        type="button"
                                        wire:click="editRoles({{ $user->id }})"
                                        class="inline-flex items-center gap-1 rounded-md border border-zinc-200 px-2.5 py-1 text-xs font-medium text-zinc-700 hover:bg-zinc-100 dark:border-zinc-700 dark:text-zinc-200 dark:hover:bg-zinc-800"
                                        data-test="admin-user-edit-roles"
                                    >
                                        <flux:icon.user-group class="h-3.5 w-3.5" />
                                        {{ __('Roles') }}
                                    </button>
                                @endif

                                @if ($canDisableUsers)
                                    <button
                                        type="button"
                                        wire:click="toggleDisabled({{ $user->id }})"
                                        @class([
                                            'inline-flex items-center gap-1 rounded-md px-2.5 py-1 text-xs font-medium',
                                            'bg-rose-600 text-white hover:bg-rose-500' => $user->isDisabled() === false,
                                            'border border-zinc-200 text-zinc-700 hover:bg-zinc-100 dark:border-zinc-700 dark:text-zinc-200 dark:hover:bg-zinc-800' => $user->isDisabled(),
                                        ])
                                        data-test="admin-user-toggle-disabled"
                                    >
                                        @if ($user->isDisabled())
                                            <flux:icon.arrow-path class="h-3.5 w-3.5" />
                                        @else
                                            <flux:icon.no-symbol class="h-3.5 w-3.5" />
                                        @endif
                                        {{ $user->isDisabled() ? __('Restore') : __('Suspend') }}
                                    </button>
                                @endif

                                {{-- Impersonate ("sign in as"). Only a super
                                     admin may do it, and never their own
                                     account. It is a POST form (not a
                                     Livewire action): the impersonation
                                     swaps the session, and the redirect
                                     back to the admin panel is a plain
                                     page load. --}}
                                @if ($canImpersonate && ! $user->isDisabled() && ! $user->is(auth()->user()))
                                    <form
                                        method="POST"
                                        action="{{ route('admin.users.impersonate', ['user' => $user]) }}"
                                        class="inline-flex"
                                    >
                                        @csrf
                                        <button
                                            type="submit"
                                            class="inline-flex items-center gap-1 rounded-md border border-zinc-200 px-2.5 py-1 text-xs font-medium text-zinc-700 hover:bg-zinc-100 dark:border-zinc-700 dark:text-zinc-200 dark:hover:bg-zinc-800"
                                            data-test="admin-user-impersonate"
                                        >
                                            <flux:icon.user-circle class="h-3.5 w-3.5" />
                                            {{ __('Impersonate') }}
                                        </button>
                                    </form>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="px-4 py-10 text-center text-sm text-zinc-500 dark:text-zinc-400" data-test="admin-users-empty">
                            {{ __('No account matches these filters.') }}
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div>
        {{ $users->links() }}
    </div>

    {{-- The "edit roles" modal. --}}    <flux:modal wire:model="showRolesModal" class="max-w-md" data-test="admin-roles-modal">
        <div class="space-y-4">
            <div>
                <h2 class="text-lg font-semibold">{{ __('Roles') }}</h2>
                @if ($editingUser)
                    <p class="text-sm text-zinc-500 dark:text-zinc-400">
                        {{ __('The roles of :name.', ['name' => $editingUser->name]) }}
                    </p>
                @endif
            </div>

            @if ($canAssignRoles)
                <fieldset class="space-y-2">
                    <legend class="sr-only">{{ __('The roles of the account') }}</legend>

                    @foreach ($assignableRoles as $role)
                        <label class="flex items-start gap-2 rounded-md border border-zinc-200 px-3 py-2 text-sm dark:border-zinc-700">
                            <input
                                type="checkbox"
                                wire:model="selectedRoles"
                                value="{{ $role->name }}"
                                class="mt-0.5 rounded border-zinc-300 text-zinc-900 focus:ring-zinc-400 dark:border-zinc-600 dark:bg-zinc-800"
                                data-test="admin-role-checkbox"
                            />
                            <span>
                                <span class="font-medium">{{ $role->display_name ?? $role->name }}</span>
                                @if ($role->description)
                                    <span class="block text-xs text-zinc-500 dark:text-zinc-400">{{ $role->description }}</span>
                                @endif
                            </span>
                        </label>
                    @endforeach
                </fieldset>
            @else
                <p class="text-sm text-zinc-500 dark:text-zinc-400">
                    {{ __('You are not allowed to assign roles.') }}
                </p>
            @endif

            <div class="flex justify-end gap-2">
                <flux:button icon="x-mark" variant="ghost" type="button" wire:click="closeRoles" data-test="admin-roles-cancel">
                    {{ __('Cancel') }}
                </flux:button>

                <flux:button icon="check" variant="primary" type="button" wire:click="saveRoles" data-test="admin-roles-save">
                    {{ __('Save') }}
                </flux:button>
            </div>
        </div>
    </flux:modal>

    {{-- The "create user" modal. --}}
    <flux:modal wire:model="showCreateModal" class="max-w-lg" data-test="admin-create-user-modal">
        <form wire:submit="saveCreate" class="space-y-4">
            <div>
                <h2 class="text-lg font-semibold">{{ __('Create a user') }}</h2>
                <p class="text-sm text-zinc-500 dark:text-zinc-400">
                    {{ __('The account gets its own persona and can sign in with the password below.') }}
                </p>
            </div>

            <div>
                <label for="admin-create-user-name" class="mb-1 block text-xs font-medium text-zinc-600 dark:text-zinc-400">
                    {{ __('Name') }}
                </label>
                <input
                    id="admin-create-user-name"
                    type="text"
                    wire:model="createName"
                    class="w-full rounded-md border border-zinc-200 bg-white px-3 py-1.5 text-sm focus:border-zinc-400 focus:outline-none dark:border-zinc-700 dark:bg-zinc-800"
                    data-test="admin-create-user-name-input"
                />
                @error('createName')
                    <p class="mt-1 text-xs text-rose-600 dark:text-rose-400">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="admin-create-user-username" class="mb-1 block text-xs font-medium text-zinc-600 dark:text-zinc-400">
                    {{ __('Username') }}
                </label>
                <input
                    id="admin-create-user-username"
                    type="text"
                    wire:model="createUsername"
                    class="w-full rounded-md border border-zinc-200 bg-white px-3 py-1.5 text-sm focus:border-zinc-400 focus:outline-none dark:border-zinc-700 dark:bg-zinc-800"
                    data-test="admin-create-user-username-input"
                />
                @error('createUsername')
                    <p class="mt-1 text-xs text-rose-600 dark:text-rose-400">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="admin-create-user-email" class="mb-1 block text-xs font-medium text-zinc-600 dark:text-zinc-400">
                    {{ __('Email') }}
                </label>
                <input
                    id="admin-create-user-email"
                    type="email"
                    wire:model="createEmail"
                    class="w-full rounded-md border border-zinc-200 bg-white px-3 py-1.5 text-sm focus:border-zinc-400 focus:outline-none dark:border-zinc-700 dark:bg-zinc-800"
                    data-test="admin-create-user-email-input"
                />
                @error('createEmail')
                    <p class="mt-1 text-xs text-rose-600 dark:text-rose-400">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="admin-create-user-password" class="mb-1 block text-xs font-medium text-zinc-600 dark:text-zinc-400">
                    {{ __('Password') }}
                </label>
                <input
                    id="admin-create-user-password"
                    type="password"
                    autocomplete="new-password"
                    wire:model="createPassword"
                    class="w-full rounded-md border border-zinc-200 bg-white px-3 py-1.5 text-sm focus:border-zinc-400 focus:outline-none dark:border-zinc-700 dark:bg-zinc-800"
                    data-test="admin-create-user-password-input"
                />
                @error('createPassword')
                    <p class="mt-1 text-xs text-rose-600 dark:text-rose-400">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="admin-create-user-password-confirmation" class="mb-1 block text-xs font-medium text-zinc-600 dark:text-zinc-400">
                    {{ __('Confirm the password') }}
                </label>
                <input
                    id="admin-create-user-password-confirmation"
                    type="password"
                    autocomplete="new-password"
                    wire:model="createPasswordConfirmation"
                    class="w-full rounded-md border border-zinc-200 bg-white px-3 py-1.5 text-sm focus:border-zinc-400 focus:outline-none dark:border-zinc-700 dark:bg-zinc-800"
                    data-test="admin-create-user-password-confirmation-input"
                />
                @error('createPasswordConfirmation')
                    <p class="mt-1 text-xs text-rose-600 dark:text-rose-400">{{ $message }}</p>
                @enderror
            </div>

            @if ($canAssignRoles)
                <fieldset class="space-y-2">
                    <legend class="text-xs font-medium text-zinc-600 dark:text-zinc-400">
                        {{ __('Roles') }}
                    </legend>

                    @foreach ($assignableRoles as $role)
                        <label class="flex items-start gap-2 rounded-md border border-zinc-200 px-3 py-2 text-sm dark:border-zinc-700">
                            <input
                                type="checkbox"
                                wire:model="createRoles"
                                value="{{ $role->name }}"
                                class="mt-0.5 rounded border-zinc-300 text-zinc-900 focus:ring-zinc-400 dark:border-zinc-600 dark:bg-zinc-800"
                                data-test="admin-create-user-role-checkbox"
                            />
                            <span>
                                <span class="font-medium">{{ $role->display_name ?? $role->name }}</span>
                                @if ($role->description)
                                    <span class="block text-xs text-zinc-500 dark:text-zinc-400">{{ $role->description }}</span>
                                @endif
                            </span>
                        </label>
                    @endforeach
                </fieldset>
            @endif

            <label class="flex items-center gap-2 text-sm text-zinc-600 dark:text-zinc-400">
                <input
                    type="checkbox"
                    wire:model="createEmailVerified"
                    class="rounded border-zinc-300 text-zinc-900 focus:ring-zinc-400 dark:border-zinc-600 dark:bg-zinc-800"
                    data-test="admin-create-user-verified-input"
                />
                {{ __('The email address is verified') }}
            </label>

            <div class="flex justify-end gap-2">
                <flux:button icon="x-mark" variant="ghost" type="button" wire:click="closeCreateModal" data-test="admin-create-user-cancel">
                    {{ __('Cancel') }}
                </flux:button>

                <flux:button icon="check" variant="primary" type="submit" data-test="admin-create-user-save">
                    {{ __('Create user') }}
                </flux:button>
            </div>
        </form>
    </flux:modal>

    {{-- The "edit account" modal. --}}
    <flux:modal wire:model="showAccountModal" class="max-w-lg" data-test="admin-account-modal">
        <form wire:submit="saveAccount" class="space-y-4">
            <div>
                <h2 class="text-lg font-semibold">{{ __('Edit the account') }}</h2>
                @if ($editingAccount)
                    <p class="text-sm text-zinc-500 dark:text-zinc-400">
                        {{ __('The details of :name.', ['name' => $editingAccount->name]) }}
                    </p>
                @endif
            </div>

            <div>
                <label for="admin-account-name" class="mb-1 block text-xs font-medium text-zinc-600 dark:text-zinc-400">
                    {{ __('Name') }}
                </label>
                <input
                    id="admin-account-name"
                    type="text"
                    wire:model="editName"
                    class="w-full rounded-md border border-zinc-200 bg-white px-3 py-1.5 text-sm focus:border-zinc-400 focus:outline-none dark:border-zinc-700 dark:bg-zinc-800"
                    data-test="admin-account-name-input"
                />
                @error('editName')
                    <p class="mt-1 text-xs text-rose-600 dark:text-rose-400">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="admin-account-username" class="mb-1 block text-xs font-medium text-zinc-600 dark:text-zinc-400">
                    {{ __('Username') }}
                </label>
                <input
                    id="admin-account-username"
                    type="text"
                    wire:model="editUsername"
                    class="w-full rounded-md border border-zinc-200 bg-white px-3 py-1.5 text-sm focus:border-zinc-400 focus:outline-none dark:border-zinc-700 dark:bg-zinc-800"
                    data-test="admin-account-username-input"
                />
                <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">
                    {{ __('The public profile address of the account.') }}
                </p>
                @error('editUsername')
                    <p class="mt-1 text-xs text-rose-600 dark:text-rose-400">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="admin-account-email" class="mb-1 block text-xs font-medium text-zinc-600 dark:text-zinc-400">
                    {{ __('Email') }}
                </label>
                <input
                    id="admin-account-email"
                    type="email"
                    wire:model="editEmail"
                    class="w-full rounded-md border border-zinc-200 bg-white px-3 py-1.5 text-sm focus:border-zinc-400 focus:outline-none dark:border-zinc-700 dark:bg-zinc-800"
                    data-test="admin-account-email-input"
                />
                <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">
                    {{ __('A new address has to be verified again before the account can be used.') }}
                </p>
                @error('editEmail')
                    <p class="mt-1 text-xs text-rose-600 dark:text-rose-400">{{ $message }}</p>
                @enderror
            </div>

            {{-- The public fields (bio, location, avatar) belong
                 to the account's PERSONAS -- the admin edits only
                 the account itself here. --}}
            <div>
                <label for="admin-account-storage" class="mb-1 block text-xs font-medium text-zinc-600 dark:text-zinc-400">
                    {{ __('Audio storage limit (hours)') }}
                </label>
                <input
                    id="admin-account-storage"
                    type="number"
                    min="0"
                    max="8760"
                    step="0.25"
                    wire:model="editStorageLimitHours"
                    class="w-full rounded-md border border-zinc-200 bg-white px-3 py-1.5 text-sm focus:border-zinc-400 focus:outline-none dark:border-zinc-700 dark:bg-zinc-800"
                    data-test="admin-account-storage-input"
                />
                <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">
                    {{ __('How much audio the account may hold. It is using :used. Zero means no limit.', ['used' => $editingAccountStorageUsed]) }}
                </p>
                @error('editStorageLimitHours')
                    <p class="mt-1 text-xs text-rose-600 dark:text-rose-400">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="admin-account-personas-limit" class="mb-1 block text-xs font-medium text-zinc-600 dark:text-zinc-400">
                    {{ __('Persona limit') }}
                </label>
                <input
                    id="admin-account-personas-limit"
                    type="number"
                    min="0"
                    max="100"
                    step="1"
                    wire:model="editPersonasLimit"
                    class="w-full rounded-md border border-zinc-200 bg-white px-3 py-1.5 text-sm focus:border-zinc-400 focus:outline-none dark:border-zinc-700 dark:bg-zinc-800"
                    data-test="admin-account-personas-limit-input"
                />
                <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">
                    {{ __('How many personas the account may own. It owns :used. Zero means no limit.', ['used' => $editingAccountPersonasUsed]) }}
                </p>
                @error('editPersonasLimit')
                    <p class="mt-1 text-xs text-rose-600 dark:text-rose-400">{{ $message }}</p>
                @enderror
            </div>

            <div class="flex justify-end gap-2">
                <flux:button icon="x-mark" variant="ghost" type="button" wire:click="closeAccount" data-test="admin-account-cancel">
                    {{ __('Cancel') }}
                </flux:button>

                <flux:button icon="check" variant="primary" type="submit" data-test="admin-account-save">
                    {{ __('Save') }}
                </flux:button>
            </div>
        </form>
    </flux:modal>
</div>
