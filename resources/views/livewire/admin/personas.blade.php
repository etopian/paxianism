{{-- The persona management page of the admin panel.

     The table lists the PUBLIC IDENTITIES with the account that owns
     each one (PLAIN TEXT -- this is an account surface, so the
     account names are never linked) and their moderation state. The
     action per row is "Block" / "Unblock":

       * "Block" hides the persona from the public site -- its
         profile page 404s and its tracks vanish from every feed.
         Nothing is deleted; "Unblock" restores everything.

     The buttons are only VISIBLE when the signed-in administrator
     holds the `moderate-content` permission -- the action itself
     re-checks the permission on the server (see
     `App\Livewire\Admin\Actions\SetPersonaBlocked`), because a
     hidden button is not an authorization check. --}}
<div class="mx-auto w-full max-w-[1240px] space-y-4">
    <header class="flex flex-wrap items-end justify-between gap-2">
        <div>
            <h1 class="text-2xl font-semibold">{{ __('Personas') }}</h1>
            <p class="text-sm text-zinc-500 dark:text-zinc-400">
                {{ __('The public identities of the platform, with the accounts that own them. Blocking a persona hides it from the public site.') }}
            </p>
        </div>
    </header>

    {{-- The filters. They are part of the URL (`#[Url]`), so a
         filtered list can be shared or bookmarked. --}}
    <div class="flex flex-wrap items-end gap-3" data-test="admin-personas-filters">
        <div class="min-w-[220px] flex-1">
            <label for="admin-persona-search" class="mb-1 block text-xs font-medium text-zinc-600 dark:text-zinc-400">
                {{ __('Search') }}
            </label>
            <input
                id="admin-persona-search"
                type="search"
                wire:model.live.debounce.300ms="search"
                placeholder="{{ __('Persona name, slug, or owner name / email') }}"
                class="w-full rounded-md border border-zinc-200 bg-white px-3 py-1.5 text-sm focus:border-zinc-400 focus:outline-none dark:border-zinc-700 dark:bg-zinc-800"
                data-test="admin-personas-search"
            />
        </div>

        <div>
            <label for="admin-personas-type" class="mb-1 block text-xs font-medium text-zinc-600 dark:text-zinc-400">
                {{ __('Type') }}
            </label>
            <select
                id="admin-personas-type"
                wire:model.live="type"
                class="rounded-md border border-zinc-200 bg-white px-3 py-1.5 text-sm focus:border-zinc-400 focus:outline-none dark:border-zinc-700 dark:bg-zinc-800"
                data-test="admin-personas-type-filter"
            >
                <option value="">{{ __('Every type') }}</option>
                @foreach ($personaTypes as $type)
                    <option value="{{ $type->value }}">{{ $type->label() }}</option>
                @endforeach
            </select>
        </div>

        <div>
            <label for="admin-personas-status" class="mb-1 block text-xs font-medium text-zinc-600 dark:text-zinc-400">
                {{ __('Status') }}
            </label>
            <select
                id="admin-personas-status"
                wire:model.live="status"
                class="rounded-md border border-zinc-200 bg-white px-3 py-1.5 text-sm focus:border-zinc-400 focus:outline-none dark:border-zinc-700 dark:bg-zinc-800"
                data-test="admin-personas-status-filter"
            >
                <option value="">{{ __('Every persona') }}</option>
                <option value="active">{{ __('Active') }}</option>
                <option value="blocked">{{ __('Blocked') }}</option>
            </select>
        </div>

        <button
            type="button"
            wire:click="resetFilters"
            class="inline-flex items-center gap-1.5 rounded-md border border-zinc-200 px-3 py-1.5 text-sm text-zinc-600 hover:bg-zinc-100 dark:border-zinc-700 dark:text-zinc-300 dark:hover:bg-zinc-800"
            data-test="admin-personas-reset"
        >
            <flux:icon.x-circle class="h-4 w-4" />
            {{ __('Reset') }}
        </button>
    </div>

    {{-- The table. --}}
    <div class="overflow-x-auto rounded-lg border border-zinc-200 bg-white dark:border-zinc-800 dark:bg-zinc-900">
        <table class="w-full min-w-[760px] text-left text-sm" data-test="admin-personas-table">
            <thead class="border-b border-zinc-200 text-xs uppercase tracking-wide text-zinc-500 dark:border-zinc-800 dark:text-zinc-400">
                <tr>
                    <th scope="col" class="px-4 py-3 font-medium">{{ __('Persona') }}</th>
                    <th scope="col" class="px-4 py-3 font-medium">{{ __('Owner') }}</th>
                    <th scope="col" class="px-4 py-3 font-medium">{{ __('Type') }}</th>
                    <th scope="col" class="px-4 py-3 font-medium">{{ __('Tracks') }}</th>
                    <th scope="col" class="px-4 py-3 font-medium">{{ __('Followers') }}</th>
                    <th scope="col" class="px-4 py-3 font-medium">{{ __('Status') }}</th>
                    <th scope="col" class="px-4 py-3 text-right font-medium">{{ __('Actions') }}</th>
                </tr>
            </thead>

            <tbody class="divide-y divide-zinc-200 dark:divide-zinc-800">
                @forelse ($personas as $persona)
                    <tr wire:key="admin-persona-{{ $persona->id }}" data-test="admin-persona-row">
                        <td class="px-4 py-3">
                            <div class="flex items-center gap-3">
                                @if ($persona->avatar_path)
                                    <img
                                        src="{{ \App\Support\StorageUrl::public($persona->avatar_path, $persona->avatarVersion()) }}"
                                        alt=""
                                        class="h-8 w-8 shrink-0 rounded-full object-cover"
                                    />
                                @else
                                    <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-rose-500 text-xs font-medium text-white">
                                        {{ $persona->initials() }}
                                    </span>
                                @endif
                                <div class="min-w-0">
                                    <p class="truncate font-medium">{{ $persona->name }}</p>
                                    <p class="truncate text-xs text-zinc-500 dark:text-zinc-400">{{ '/p/'.$persona->slug }}</p>
                                </div>
                            </div>
                        </td>

                        {{-- The OWNING ACCOUNT. The name is plain
                             text -- it never leaks onto the public
                             site -- and the cell is a BUTTON: it
                             opens the modal with the whole team of
                             the persona (every account and the role
                             it holds there), and every account in
                             that modal links to the user admin page
                             filtered to it. --}}
                        <td class="px-4 py-3 text-zinc-600 dark:text-zinc-400" data-test="admin-persona-owner">
                            <button
                                type="button"
                                wire:click="openMembers({{ $persona->id }})"
                                class="inline-flex items-center gap-1.5 text-left underline decoration-zinc-300 underline-offset-2 hover:text-zinc-900 dark:decoration-zinc-600 dark:hover:text-zinc-100"
                                data-test="admin-persona-members"
                            >
                                {{ $this->ownerLabel($persona) }}
                                <flux:icon.user-group class="h-3.5 w-3.5" />
                            </button>
                        </td>

                        <td class="px-4 py-3 text-zinc-600 dark:text-zinc-400">{{ $persona->type?->label() }}</td>

                        <td class="px-4 py-3 tabular-nums text-zinc-600 dark:text-zinc-400">{{ $persona->tracks_count }}</td>

                        <td class="px-4 py-3 tabular-nums text-zinc-600 dark:text-zinc-400">{{ $persona->followers_count }}</td>

                        <td class="px-4 py-3">
                            @if ($persona->isBlocked())
                                <span
                                    class="rounded-full bg-rose-100 px-2 py-0.5 text-xs font-medium text-rose-700 dark:bg-rose-950 dark:text-rose-300"
                                    data-test="admin-persona-status"
                                >
                                    {{ __('Blocked') }}
                                </span>
                            @else
                                <span
                                    class="rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-medium text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300"
                                    data-test="admin-persona-status"
                                >
                                    {{ __('Active') }}
                                </span>
                            @endif
                        </td>

                        <td class="px-4 py-3">
                            <div class="flex items-center justify-end gap-2">
                                <a
                                    href="{{ route('persona.show', ['persona' => $persona]) }}"
                                    class="inline-flex items-center gap-1 rounded-md border border-zinc-200 px-2.5 py-1 text-xs font-medium text-zinc-700 hover:bg-zinc-100 dark:border-zinc-700 dark:text-zinc-200 dark:hover:bg-zinc-800"
                                    data-test="admin-persona-view"
                                >
                                    <flux:icon.eye class="h-3.5 w-3.5" />
                                    {{ __('View') }}
                                </a>

                                @if ($canAssignPersonas)
                                    <button
                                        type="button"
                                        wire:click="openAssign({{ $persona->id }})"
                                        class="inline-flex items-center gap-1 rounded-md border border-zinc-200 px-2.5 py-1 text-xs font-medium text-zinc-700 hover:bg-zinc-100 dark:border-zinc-700 dark:text-zinc-200 dark:hover:bg-zinc-800"
                                        data-test="admin-persona-assign"
                                    >
                                        <flux:icon.user-plus class="h-3.5 w-3.5" />
                                        {{ __('Assign') }}
                                    </button>
                                @endif

                                @if ($canModerate)
                                    <button
                                        type="button"
                                        wire:click="toggleBlocked({{ $persona->id }})"
                                        @class([
                                            'inline-flex items-center gap-1 rounded-md px-2.5 py-1 text-xs font-medium',
                                            'bg-rose-600 text-white hover:bg-rose-500' => $persona->isBlocked() === false,
                                            'border border-zinc-200 text-zinc-700 hover:bg-zinc-100 dark:border-zinc-700 dark:text-zinc-200 dark:hover:bg-zinc-800' => $persona->isBlocked(),
                                        ])
                                        data-test="admin-persona-toggle-blocked"
                                    >
                                        @if ($persona->isBlocked())
                                            <flux:icon.arrow-path class="h-3.5 w-3.5" />
                                        @else
                                            <flux:icon.no-symbol class="h-3.5 w-3.5" />
                                        @endif
                                        {{ $persona->isBlocked() ? __('Unblock') : __('Block') }}
                                    </button>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="px-4 py-10 text-center text-sm text-zinc-500 dark:text-zinc-400" data-test="admin-personas-empty">
                            {{ __('No persona matches these filters.') }}
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div>
        {{ $personas->links() }}
    </div>

    {{-- The team modal: every account that is associated with the
         persona and the role it holds there. --}}
    <flux:modal wire:model="showMembersModal" class="max-w-lg" data-test="admin-persona-members-modal">
        <div class="space-y-4">
            <div>
                <h2 class="text-lg font-semibold">{{ __('The team of the persona') }}</h2>
                @if ($this->membersPersona)
                    <p class="text-sm text-zinc-500 dark:text-zinc-400">
                        {{ __('The accounts that manage :persona.', ['persona' => $this->membersPersona->name]) }}
                    </p>
                @endif
            </div>

            <ul class="divide-y divide-zinc-200 rounded-md border border-zinc-200 dark:divide-zinc-800 dark:border-zinc-700">
                @forelse ($this->membersPersona?->memberships ?? [] as $membership)
                    <li
                        class="flex items-center justify-between gap-3 px-3 py-2"
                        data-test="admin-persona-member-row"
                    >
                        <div class="min-w-0">
                            <p class="truncate text-sm font-medium">
                                {{ $membership->user?->name ?? __('Unknown account') }}
                            </p>
                            <p class="truncate text-xs text-zinc-500 dark:text-zinc-400">
                                {{ $membership->user?->email }}
                            </p>
                        </div>

                        <div class="flex shrink-0 items-center gap-2">
                            <span
                                class="rounded-full bg-zinc-100 px-2 py-0.5 text-xs font-medium text-zinc-700 dark:bg-zinc-800 dark:text-zinc-200"
                                data-test="admin-persona-member-role"
                            >
                                {{ $membership->role->label() }}
                            </span>

                            @if ($membership->user)
                                <a
                                    href="{{ route('admin.users', ['q' => $membership->user->username]) }}"
                                    wire:navigate
                                    class="inline-flex items-center gap-1 text-xs font-medium text-zinc-600 underline decoration-zinc-300 underline-offset-2 hover:text-zinc-900 dark:text-zinc-400 dark:decoration-zinc-600 dark:hover:text-zinc-100"
                                    data-test="admin-persona-member-link"
                                >
                                    {{ __('Account') }}
                                    <flux:icon.arrow-top-right-on-square class="h-3 w-3" />
                                </a>
                            @endif
                        </div>
                    </li>
                @empty
                    <li class="px-3 py-6 text-center text-sm text-zinc-500 dark:text-zinc-400">
                        {{ __('No account manages this persona.') }}
                    </li>
                @endforelse
            </ul>

            <div class="flex justify-end">
                <flux:button icon="x-mark" variant="ghost" type="button" wire:click="closeMembers" data-test="admin-persona-members-close">
                    {{ __('Close') }}
                </flux:button>
            </div>
        </div>
    </flux:modal>

    {{-- The "assign" modal: put an account on the persona's team
         with a role. --}}
    <flux:modal wire:model="showAssignModal" class="max-w-lg" data-test="admin-persona-assign-modal">
        <form wire:submit="saveAssign" class="space-y-4">
            <div>
                <h2 class="text-lg font-semibold">{{ __('Assign the persona') }}</h2>
                @if ($this->assignPersona)
                    <p class="text-sm text-zinc-500 dark:text-zinc-400">
                        {{ __('Put an account on the team of :persona.', ['persona' => $this->assignPersona->name]) }}
                    </p>
                @endif
            </div>

            <div>
                <label for="admin-persona-assign-search" class="mb-1 block text-xs font-medium text-zinc-600 dark:text-zinc-400">
                    {{ __('Account') }}
                </label>
                <input
                    id="admin-persona-assign-search"
                    type="search"
                    wire:model.live.debounce.300ms="assignSearch"
                    placeholder="{{ __('Name, username or email') }}"
                    class="w-full rounded-md border border-zinc-200 bg-white px-3 py-1.5 text-sm focus:border-zinc-400 focus:outline-none dark:border-zinc-700 dark:bg-zinc-800"
                    data-test="admin-persona-assign-search"
                />
            </div>

            <div>
                <label for="admin-persona-assign-user" class="mb-1 block text-xs font-medium text-zinc-600 dark:text-zinc-400">
                    {{ __('The account') }}
                </label>
                <select
                    id="admin-persona-assign-user"
                    wire:model="assignUserId"
                    class="w-full rounded-md border border-zinc-200 bg-white px-3 py-1.5 text-sm focus:border-zinc-400 focus:outline-none dark:border-zinc-700 dark:bg-zinc-800"
                    data-test="admin-persona-assign-user"
                >
                    <option value="">{{ __('Pick an account') }}</option>
                    @foreach ($assignUserResults as $account)
                        <option value="{{ $account->id }}">{{ $account->name }} ({{ $account->email }})</option>
                    @endforeach
                </select>
                @error('assignUserId')
                    <p class="mt-1 text-xs text-rose-600 dark:text-rose-400">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="admin-persona-assign-role" class="mb-1 block text-xs font-medium text-zinc-600 dark:text-zinc-400">
                    {{ __('Role') }}
                </label>
                <select
                    id="admin-persona-assign-role"
                    wire:model="assignRole"
                    class="w-full rounded-md border border-zinc-200 bg-white px-3 py-1.5 text-sm focus:border-zinc-400 focus:outline-none dark:border-zinc-700 dark:bg-zinc-800"
                    data-test="admin-persona-assign-role"
                >
                    @foreach ($personaRoles as $role)
                        <option value="{{ $role->value }}">{{ $role->label() }}</option>
                    @endforeach
                </select>
                <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">
                    {{ __('The owner role hands the persona over: the previous owner steps down to admin.') }}
                </p>
            </div>

            <div class="flex justify-end gap-2">
                <flux:button icon="x-mark" variant="ghost" type="button" wire:click="closeAssign" data-test="admin-persona-assign-cancel">
                    {{ __('Cancel') }}
                </flux:button>

                <flux:button icon="check" variant="primary" type="submit" data-test="admin-persona-assign-save">
                    {{ __('Assign') }}
                </flux:button>
            </div>
        </form>
    </flux:modal>
</div>
