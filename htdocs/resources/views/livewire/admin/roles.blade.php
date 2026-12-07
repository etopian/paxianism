{{-- The role management page of the admin panel.

     Lists every role with the permissions it carries and how many
     accounts hold it. The built-in roles (artist, listener, admin,
     super admin) cannot be deleted, and the permissions of the super
     admin role are fixed -- it is the root of the hierarchy.

     "Edit permissions" opens the modal with a checkbox per
     permission. The checkboxes are only rendered for an
     administrator with the `manage-roles` permission, but the
     action re-checks it on the server anyway. --}}
<div class="mx-auto w-full max-w-[1240px] space-y-4">
    <header class="flex flex-wrap items-end justify-between gap-2">
        <div>
            <h1 class="text-2xl font-semibold">{{ __('Roles') }}</h1>
            <p class="text-sm text-zinc-500 dark:text-zinc-400">
                {{ __('The roles of the platform and the permissions they carry.') }}
            </p>
        </div>

        @if ($canManageRoles)
            <button
                type="button"
                wire:click="openCreateForm"
                class="inline-flex items-center gap-1.5 rounded-md bg-zinc-900 px-3 py-1.5 text-sm font-medium text-white hover:bg-zinc-700 dark:bg-white dark:text-zinc-900 dark:hover:bg-zinc-200"
                data-test="admin-roles-new"
            >
                <flux:icon.plus class="h-4 w-4" />
                {{ __('New role') }}
            </button>
        @endif
    </header>

    {{-- The "new role" form. --}}
    @if ($showCreateForm)
        <div class="space-y-3 rounded-lg border border-zinc-200 bg-white p-4 dark:border-zinc-800 dark:bg-zinc-900" data-test="admin-role-create-form">
            <div class="grid gap-3 sm:grid-cols-2">
                <div>
                    <label for="admin-role-name" class="mb-1 block text-xs font-medium text-zinc-600 dark:text-zinc-400">
                        {{ __('Name') }}
                    </label>
                    <input
                        id="admin-role-name"
                        type="text"
                        wire:model="newRoleName"
                        placeholder="curator"
                        class="w-full rounded-md border border-zinc-200 bg-white px-3 py-1.5 text-sm focus:border-zinc-400 focus:outline-none dark:border-zinc-700 dark:bg-zinc-800"
                        data-test="admin-role-name-input"
                    />
                    <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">
                        {{ __('Lowercase letters, numbers, dashes and underscores.') }}
                    </p>
                </div>

                <div>
                    <label for="admin-role-display-name" class="mb-1 block text-xs font-medium text-zinc-600 dark:text-zinc-400">
                        {{ __('Label') }}
                    </label>
                    <input
                        id="admin-role-display-name"
                        type="text"
                        wire:model="newRoleDisplayName"
                        placeholder="{{ __('Curator') }}"
                        class="w-full rounded-md border border-zinc-200 bg-white px-3 py-1.5 text-sm focus:border-zinc-400 focus:outline-none dark:border-zinc-700 dark:bg-zinc-800"
                        data-test="admin-role-display-name-input"
                    />
                </div>
            </div>

            <div>
                <label for="admin-role-description" class="mb-1 block text-xs font-medium text-zinc-600 dark:text-zinc-400">
                    {{ __('Description') }}
                </label>
                <input
                    id="admin-role-description"
                    type="text"
                    wire:model="newRoleDescription"
                    class="w-full rounded-md border border-zinc-200 bg-white px-3 py-1.5 text-sm focus:border-zinc-400 focus:outline-none dark:border-zinc-700 dark:bg-zinc-800"
                    data-test="admin-role-description-input"
                />
            </div>

            <div class="flex justify-end gap-2">
                <flux:button icon="x-mark" variant="ghost" type="button" wire:click="closeCreateForm" data-test="admin-role-create-cancel">
                    {{ __('Cancel') }}
                </flux:button>

                <flux:button icon="check" variant="primary" type="button" wire:click="createRole" data-test="admin-role-create-save">
                    {{ __('Create') }}
                </flux:button>
            </div>
        </div>
    @endif

    <div class="overflow-x-auto rounded-lg border border-zinc-200 bg-white dark:border-zinc-800 dark:bg-zinc-900">
        <table class="w-full min-w-[720px] text-left text-sm" data-test="admin-roles-table">
            <thead class="border-b border-zinc-200 text-xs uppercase tracking-wide text-zinc-500 dark:border-zinc-800 dark:text-zinc-400">
                <tr>
                    <th scope="col" class="px-4 py-3 font-medium">{{ __('Role') }}</th>
                    <th scope="col" class="px-4 py-3 font-medium">{{ __('Permissions') }}</th>
                    <th scope="col" class="px-4 py-3 font-medium">{{ __('Accounts') }}</th>
                    <th scope="col" class="px-4 py-3 text-right font-medium">{{ __('Actions') }}</th>
                </tr>
            </thead>

            <tbody class="divide-y divide-zinc-200 dark:divide-zinc-800">
                @forelse ($roles as $role)
                    <tr wire:key="admin-role-{{ $role->id }}" data-test="admin-role-row">
                        <td class="px-4 py-3">
                            <p class="font-medium" data-test="admin-role-name">{{ $role->display_name ?? $role->name }}</p>
                            <p class="text-xs text-zinc-500 dark:text-zinc-400">
                                {{ $role->name }}
                                @if ($this->isBuiltin($role))
                                    &middot; {{ __('built-in') }}
                                @endif
                            </p>
                            @if ($role->description)
                                <p class="mt-1 max-w-sm text-xs text-zinc-500 dark:text-zinc-400">{{ $role->description }}</p>
                            @endif
                        </td>

                        <td class="px-4 py-3">
                            <div class="flex flex-wrap gap-1">
                                @forelse ($role->permissions as $permission)
                                    <span
                                        class="rounded-full bg-zinc-100 px-2 py-0.5 text-xs font-medium text-zinc-700 dark:bg-zinc-800 dark:text-zinc-200"
                                        data-test="admin-role-permission"
                                    >
                                        {{ $permission->display_name ?? $permission->name }}
                                    </span>
                                @empty
                                    <span class="text-xs text-zinc-400">{{ __('No permission') }}</span>
                                @endforelse
                            </div>
                        </td>

                        <td class="px-4 py-3 tabular-nums text-zinc-600 dark:text-zinc-400">
                            {{ $role->users_count }}
                        </td>

                        <td class="px-4 py-3">
                            <div class="flex items-center justify-end gap-2">
                                @if ($canManageRoles && $role->name !== \App\Enums\UserRole::SuperAdmin->value)
                                    <button
                                        type="button"
                                        wire:click="editPermissions({{ $role->id }})"
                                        class="inline-flex items-center gap-1 rounded-md border border-zinc-200 px-2.5 py-1 text-xs font-medium text-zinc-700 hover:bg-zinc-100 dark:border-zinc-700 dark:text-zinc-200 dark:hover:bg-zinc-800"
                                        data-test="admin-role-edit-permissions"
                                    >
                                        <flux:icon.key class="h-3.5 w-3.5" />
                                        {{ __('Permissions') }}
                                    </button>
                                @endif

                                @if ($canManageRoles && ! $this->isBuiltin($role))
                                    <button
                                        type="button"
                                        wire:click="deleteRole({{ $role->id }})"
                                        wire:confirm="{{ __('Delete this role?') }}"
                                        class="inline-flex items-center gap-1 rounded-md bg-rose-600 px-2.5 py-1 text-xs font-medium text-white hover:bg-rose-500"
                                        data-test="admin-role-delete"
                                    >
                                        <flux:icon.trash class="h-3.5 w-3.5" />
                                        {{ __('Delete') }}
                                    </button>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="4" class="px-4 py-10 text-center text-sm text-zinc-500 dark:text-zinc-400" data-test="admin-roles-empty">
                            {{ __('There is no role yet. Run the database seeder to create the built-in ones.') }}
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{-- The "edit permissions" modal. --}}
    <flux:modal wire:model="showPermissionsModal" class="max-w-lg" data-test="admin-permissions-modal">
        <div class="space-y-4">
            <div>
                <h2 class="text-lg font-semibold">{{ __('Permissions') }}</h2>
                @if ($editingRole)
                    <p class="text-sm text-zinc-500 dark:text-zinc-400">
                        {{ __('The permissions of :name.', ['name' => $editingRole->display_name ?? $editingRole->name]) }}
                    </p>
                @endif
            </div>

            <fieldset class="space-y-2">
                <legend class="sr-only">{{ __('The permissions of the role') }}</legend>

                @foreach ($permissions as $permission)
                    <label class="flex items-start gap-2 rounded-md border border-zinc-200 px-3 py-2 text-sm dark:border-zinc-700">
                        <input
                            type="checkbox"
                            wire:model="selectedPermissions"
                            value="{{ $permission->name }}"
                            class="mt-0.5 rounded border-zinc-300 text-zinc-900 focus:ring-zinc-400 dark:border-zinc-600 dark:bg-zinc-800"
                            data-test="admin-permission-checkbox"
                        />
                        <span>
                            <span class="font-medium">{{ $permission->display_name ?? $permission->name }}</span>
                            @if ($permission->description)
                                <span class="block text-xs text-zinc-500 dark:text-zinc-400">{{ $permission->description }}</span>
                            @endif
                        </span>
                    </label>
                @endforeach
            </fieldset>

            <div class="flex justify-end gap-2">
                <flux:button icon="x-mark" variant="ghost" type="button" wire:click="closePermissions" data-test="admin-permissions-cancel">
                    {{ __('Cancel') }}
                </flux:button>

                <flux:button icon="check" variant="primary" type="button" wire:click="savePermissions" data-test="admin-permissions-save">
                    {{ __('Save') }}
                </flux:button>
            </div>
        </div>
    </flux:modal>
</div>
