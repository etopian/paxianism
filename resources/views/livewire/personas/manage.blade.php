<?php

/**
 * The persona's management page: the public profile form, the
 * team (members, invitations, roles), the ownership transfer with
 * its audit trail and the delete action.
 *
 * Only reachable for a manager of the persona (mount() 404s
 * everybody else), so nothing here leaks the people behind the
 * persona.
 *
 * `$this` is the component instance (Livewire v4 does not inject `$component`).
 * @var \App\Models\Persona $persona
 * @var \Illuminate\Support\Collection<int, \App\Models\PersonaMember> $members
 * @var \Illuminate\Support\Collection<int, \App\Models\PersonaInvitation> $invitations
 * @var \Illuminate\Support\Collection<int, \App\Models\PersonaOwnershipHistory> $ownershipTrail
 */
?>

<section class="mx-auto w-full max-w-4xl px-4 py-8" data-test="personas-manage">
    @if ($persona->isBlocked())
        {{-- Moderation notice: the persona is blocked. The owners
             see this (the page is theirs); the public does not see
             the persona at all. --}}
        <div
            class="mb-6 rounded-lg border border-rose-300 bg-rose-50 px-4 py-3 text-sm text-rose-800 dark:border-rose-800 dark:bg-rose-950 dark:text-rose-200"
            data-test="personas-manage-blocked-notice"
        >
            <p class="inline-flex items-center gap-2 font-medium">
                <flux:icon.no-symbol class="h-4 w-4" />
                {{ __('This persona is blocked by moderation.') }}
            </p>
            <p class="mt-1 text-rose-700 dark:text-rose-300">
                {{ __('Its public profile and its tracks are hidden from the site until the block is lifted. Nothing has been deleted -- you keep full access to everything here.') }}
            </p>
        </div>
    @endif

    {{-- ---------------------------------------------------------
         Header: who is being managed
         --------------------------------------------------------- --}}
    <div class="flex items-center justify-between gap-4">
        <div class="flex items-center gap-3">
            @if ($persona->avatar_path)
                <img
                    src="{{ \App\Support\StorageUrl::public($persona->avatar_path, $persona->avatarVersion()) }}"
                    alt="{{ $persona->name }}"
                    class="h-12 w-12 shrink-0 rounded-full object-cover"
                />
            @else
                <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-full bg-rose-500 text-lg font-medium text-white">
                    {{ $persona->initials() }}
                </span>
            @endif
            <div>
                <h1 class="text-2xl font-semibold text-zinc-900 dark:text-zinc-100">
                    {{ __('Manage') }} {{ $persona->name }}
                </h1>
                <p class="text-sm text-zinc-500 dark:text-zinc-400">
                    <a href="{{ route('persona.show', ['persona' => $persona->slug]) }}" class="hover:underline">
                        {{ __('View public page') }}
                    </a>
                </p>
            </div>
        </div>

        <flux:button icon="arrow-left" href="{{ route('personas.index') }}" data-test="personas-manage-back">
            {{ __('All personas') }}
        </flux:button>
    </div>

    {{-- ---------------------------------------------------------
         The public profile
         --------------------------------------------------------- --}}
    <div class="mt-8 rounded-lg border border-zinc-200 bg-white p-6 dark:border-zinc-700 dark:bg-zinc-900" data-test="personas-manage-profile">
        <h2 class="text-lg font-medium text-zinc-900 dark:text-zinc-100">
            {{ __('Public profile') }}
        </h2>

        @if ($this->canEditProfile())
            <form wire:submit="saveProfile" class="mt-4 space-y-6">
                @if ($banner || $persona->banner_path)
                    <div>
                        <flux:label>{{ __('Banner') }}</flux:label>
                        <div class="mt-1 overflow-hidden rounded-lg">
                            @if ($banner)
                                <img
                                    src="{{ $banner->temporaryUrl() }}"
                                    alt="{{ __('Banner preview') }}"
                                    class="h-36 w-full object-cover"
                                />
                            @else
                                <img
                                    src="{{ \App\Support\StorageUrl::public($persona->banner_path, $persona->bannerVersion()) }}"
                                    alt="{{ __('Banner') }}"
                                    class="h-36 w-full object-cover"
                                />
                            @endif
                        </div>
                    </div>
                @endif

                <div class="flex flex-wrap items-start gap-6">
                    <div class="flex items-start gap-4">
                        <div class="shrink-0">
                            @if ($avatar)
                                <img
                                    src="{{ $avatar->temporaryUrl() }}"
                                    alt="{{ __('Avatar preview') }}"
                                    class="h-16 w-16 rounded-full object-cover ring-2 ring-rose-500"
                                />
                            @elseif ($persona->avatar_path)
                                <img
                                    src="{{ \App\Support\StorageUrl::public($persona->avatar_path, $persona->avatarVersion()) }}"
                                    alt="{{ $persona->name }}"
                                    class="h-16 w-16 rounded-full object-cover"
                                />
                            @else
                                <div class="flex h-16 w-16 items-center justify-center rounded-full bg-rose-500 text-xl font-medium text-white">
                                    {{ $persona->initials() }}
                                </div>
                            @endif
                        </div>
                        <div class="space-y-2">
                            <flux:input wire:model="avatar" :label="__('Avatar')" type="file" accept="image/jpeg,image/png" />
                            <flux:input wire:model="banner" :label="__('Banner')" type="file" accept="image/jpeg,image/png" />
                            @if ($persona->banner_path !== null)
                                <flux:checkbox wire:model="removeBanner" :label="__('Remove the banner')" />
                            @endif
                        </div>
                    </div>

                    <div class="min-w-0 flex-1 space-y-4">
                        <flux:field>
                            <flux:input wire:model="name" :label="__('Public name')" required data-test="personas-manage-name" />
                            <flux:error name="name" />
                        </flux:field>

                        <flux:field>
                            <flux:input wire:model="slug" :label="__('Link')" required data-test="personas-manage-slug" />
                            <flux:description>/p/{{ $slug }}</flux:description>
                            <flux:error name="slug" />
                        </flux:field>

                        <flux:field>
                            <flux:select wire:model="type" :label="__('Type')" data-test="personas-manage-type">
                                @foreach (\App\Enums\PersonaType::cases() as $typeCase)
                                    <option value="{{ $typeCase->value }}">{{ $typeCase->label() }}</option>
                                @endforeach
                            </flux:select>
                            <flux:error name="type" />
                        </flux:field>

                        <flux:field>
                            <flux:textarea wire:model="bio" :label="__('Bio')" rows="4" maxlength="2000" data-test="personas-manage-bio" />
                            <flux:error name="bio" />
                        </flux:field>

                        <flux:field>
                            <flux:input wire:model="location" :label="__('Location')" maxlength="120" data-test="personas-manage-location" />
                            <flux:error name="location" />
                        </flux:field>
                    </div>
                </div>

                <div class="flex justify-end">
                    <flux:button icon="check" variant="primary" type="submit" data-test="personas-manage-save">
                        {{ __('Save') }}
                    </flux:button>
                </div>
            </form>
        @else
            <p class="mt-2 text-sm text-zinc-500 dark:text-zinc-400">
                {{ __('Only admins and editors of this persona can edit its public profile.') }}
            </p>
        @endif
    </div>

    {{-- ---------------------------------------------------------
         The profile sections: the tabs of the PUBLIC profile the
         artist switches off.
         --------------------------------------------------------- --}}
    <div class="mt-8 rounded-lg border border-zinc-200 bg-white p-6 dark:border-zinc-700 dark:bg-zinc-900" data-test="personas-manage-sections">
        <h2 class="text-lg font-medium text-zinc-900 dark:text-zinc-100">
            {{ __('Profile sections') }}
        </h2>
        <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">
            {{ __('Tick a section to hide it from your public profile. A section you hide is not listed in the profile tabs, and its address falls back to the profile itself.') }}
        </p>

        @if ($this->canEditProfile())
            <form wire:submit="saveSections" class="mt-4 space-y-4">
                <x-profile-sections-editor
                    property="hiddenSections"
                    :hidden="$hiddenSections"
                    test-prefix="personas-manage-sections"
                />

                <flux:error name="hiddenSections" />

                <div class="flex justify-end">
                    <flux:button icon="check" variant="primary" type="submit" data-test="personas-manage-sections-save">
                        {{ __('Save') }}
                    </flux:button>
                </div>
            </form>
        @else
            <p class="mt-2 text-sm text-zinc-500 dark:text-zinc-400">
                {{ __('Only admins and editors of this persona can edit its public profile.') }}
            </p>
        @endif
    </div>

    {{-- ---------------------------------------------------------
         The team
         --------------------------------------------------------- --}}
    <div class="mt-8 rounded-lg border border-zinc-200 bg-white p-6 dark:border-zinc-700 dark:bg-zinc-900" data-test="personas-manage-team">
        <h2 class="text-lg font-medium text-zinc-900 dark:text-zinc-100">
            {{ __('Team') }}
        </h2>

        @if ($this->canManageTeam())
            <form wire:submit="invite" class="mt-4 flex flex-wrap items-end gap-3" data-test="personas-invite-form">
                <flux:field class="flex-1">
                    <flux:input
                        wire:model="inviteEmail"
                        :label="__('Invite by email')"
                        type="email"
                        placeholder="{{ __('the account that will manage this persona') }}"
                        data-test="personas-invite-email"
                    />
                    <flux:error name="inviteEmail" />
                </flux:field>

                <flux:field>
                    <flux:select wire:model="inviteRole" :label="__('Role')" data-test="personas-invite-role">
                        @foreach (\App\Enums\PersonaRole::invitable() as $invitableRole)
                            <option value="{{ $invitableRole->value }}">{{ $invitableRole->label() }}</option>
                        @endforeach
                    </flux:select>
                    <flux:error name="inviteRole" />
                </flux:field>

                <flux:button icon="user-plus" variant="primary" type="submit" data-test="personas-invite-submit">
                    {{ __('Invite') }}
                </flux:button>
            </form>
        @endif

        <ul class="mt-6 space-y-2" data-test="personas-members">
            @foreach ($members as $member)
                <li
                    class="flex flex-wrap items-center gap-3 rounded-md border border-zinc-200 p-3 dark:border-zinc-700"
                    data-test="personas-member-row"
                >
                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-zinc-200 text-sm font-medium text-zinc-700 dark:bg-zinc-700 dark:text-zinc-200">
                        {{ $member->user?->initials() ?? '?' }}
                    </span>

                    <div class="min-w-0 flex-1">
                        <p class="truncate text-sm font-medium text-zinc-900 dark:text-zinc-100">
                            {{ $member->user?->name ?? __('(left the platform)') }}
                        </p>
                        <p class="truncate text-xs text-zinc-500 dark:text-zinc-400">
                            {{ $member->user?->email }}
                        </p>
                    </div>

                    @if ($member->role === \App\Enums\PersonaRole::Owner)
                        <span class="rounded bg-rose-500/10 px-2 py-0.5 text-xs font-medium text-rose-600 dark:text-rose-400">
                            {{ __('Owner') }}
                        </span>
                    @elseif ($this->canManageTeam() && $member->user_id !== auth()->id())
                        <select
                            wire:change="changeRole({{ $member->id }}, $event.target.value)"
                            class="rounded-md border border-zinc-300 bg-white px-2 py-1 text-sm dark:border-zinc-700 dark:bg-zinc-800"
                            data-test="personas-member-role"
                        >
                            @foreach (\App\Enums\PersonaRole::invitable() as $invitableRole)
                                <option value="{{ $invitableRole->value }}" @selected($member->role === $invitableRole)>
                                    {{ $invitableRole->label() }}
                                </option>
                            @endforeach
                        </select>

                        <flux:button
                            icon="user-minus"
                            variant="danger"
                            wire:click="removeMember({{ $member->id }})"
                            wire:confirm="{{ __('Remove this member from the team?') }}"
                            data-test="personas-member-remove"
                        >
                            {{ __('Remove') }}
                        </flux:button>
                    @else
                        <span class="rounded bg-zinc-100 px-2 py-0.5 text-xs text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300">
                            {{ $member->role->label() }}
                        </span>
                    @endif
                </li>
            @endforeach
        </ul>

        @if ($invitations->isNotEmpty())
            <h3 class="mt-6 text-sm font-medium text-zinc-700 dark:text-zinc-300">
                {{ __('Open invitations') }}
            </h3>
            <ul class="mt-2 space-y-2" data-test="personas-invitations">
                @foreach ($invitations as $invitation)
                    <li
                        class="flex flex-wrap items-center gap-3 rounded-md border border-dashed border-zinc-300 p-3 text-sm dark:border-zinc-700"
                        data-test="personas-invitation-row"
                    >
                        <span class="min-w-0 flex-1 truncate text-zinc-700 dark:text-zinc-300">
                            {{ $invitation->invited_email }}
                            &middot;
                            {{ $invitation->role->label() }}
                            &middot;
                            {{ __('expires :date', ['date' => $invitation->expires_at?->format('Y-m-d')]) }}
                        </span>

                        @if ($this->canManageTeam())
                            <flux:button
                                icon="x-mark"
                                wire:click="revokeInvitation({{ $invitation->id }})"
                                data-test="personas-invitation-revoke"
                            >
                                {{ __('Revoke') }}
                            </flux:button>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
    </div>

    {{-- ---------------------------------------------------------
         Ownership transfer + audit trail (owner only)
         --------------------------------------------------------- --}}
    @if ($this->isOwner())
        <div class="mt-8 rounded-lg border border-zinc-200 bg-white p-6 dark:border-zinc-700 dark:bg-zinc-900" data-test="personas-manage-ownership">
            <h2 class="text-lg font-medium text-zinc-900 dark:text-zinc-100">
                {{ __('Ownership') }}
            </h2>
            <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">
                {{ __('Hand the persona to another account. You stay on the team as an admin; the transfer is recorded below.') }}
            </p>

            <form wire:submit="transferOwnership" class="mt-4 flex flex-wrap items-end gap-3">
                <flux:field class="flex-1">
                    <flux:input
                        wire:model="transferToEmail"
                        :label="__('New owner’s email')"
                        type="email"
                        data-test="personas-transfer-email"
                    />
                    <flux:error name="transferToEmail" />
                </flux:field>

                <flux:button
                    icon="arrow-right-start-on-rectangle"
                    variant="primary"
                    type="submit"
                    wire:confirm="{{ __('Transfer the ownership of this persona? This cannot be undone from here.') }}"
                    data-test="personas-transfer-submit"
                >
                    {{ __('Transfer ownership') }}
                </flux:button>
            </form>

            @if ($ownershipTrail->isNotEmpty())
                <ol class="mt-6 space-y-2 text-sm" data-test="personas-ownership-trail">
                    @foreach ($ownershipTrail as $entry)
                        <li class="rounded-md bg-zinc-50 p-3 text-zinc-600 dark:bg-zinc-800/60 dark:text-zinc-300">
                            {{ $entry->previousOwner?->name ?? __('—') }}
                            &rarr;
                            {{ $entry->newOwner?->name ?? __('—') }}
                            &middot;
                            {{ $entry->transferred_at?->diffForHumans() }}
                        </li>
                    @endforeach
                </ol>
            @endif
        </div>

        <div class="mt-8 rounded-lg border border-red-300 bg-red-50 p-6 dark:border-red-800 dark:bg-red-900/20" data-test="personas-manage-danger">
            <h2 class="text-lg font-medium text-red-700 dark:text-red-300">
                {{ __('Danger zone') }}
            </h2>
            <p class="mt-1 text-sm text-red-600/80 dark:text-red-300/80">
                {{ __('Deleting the persona removes its public page, tracks and playlists. This cannot be undone.') }}
            </p>

            <flux:button
                icon="trash"
                variant="danger"
                class="mt-4"
                wire:click="deletePersona"
                wire:confirm="{{ __('Delete this persona and all of its public content? This cannot be undone.') }}"
                data-test="personas-delete"
            >
                {{ __('Delete persona') }}
            </flux:button>
        </div>
    @endif
</section>
