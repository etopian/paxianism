<?php

/**
 * The account's persona list.
 *
 * The private production surface: every persona the signed-in
 * account manages, one row each, with the account's own role, an
 * "Acting as" marker for the active one, a link into the persona's
 * manage page and the create modal. Nothing here is public.
 *
 * @var \App\Livewire\Personas\Index $component
 * @var \Illuminate\Support\Collection<int, array{persona: \App\Models\Persona, role: \App\Enums\PersonaRole, roleLabel: string}> $personas
 */
use App\Support\ActingPersona;

$acting = ActingPersona::current();
?>

<section class="mx-auto w-full max-w-4xl px-4 py-8" data-test="personas-index">
    <div class="flex items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl font-semibold text-zinc-900 dark:text-zinc-100">
                {{ __('My personas') }}
            </h1>
            <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">
                {{ __('A persona is the public identity behind your music. You can manage several and switch between them.') }}
            </p>
        </div>

        @if ($canManagePersonas && $canCreatePersona)
            <flux:button
                variant="primary"
                icon="plus"
                wire:click="openCreateModal"
                data-test="personas-create-button"
            >
                {{ __('New persona') }}
            </flux:button>
        @endif
    </div>

    {{-- The allowance. The account may own a limited number of
         personas (the column on the account, 5 by default; 0 means
         unlimited). The message says how many it may create in
         total and how many are left. --}}
    <p
        class="mt-3 text-sm text-zinc-500 dark:text-zinc-400"
        data-test="personas-allowance"
    >
        @if ($personaLimit === 0)
            {{ __('You can create as many personas as you like.') }}
        @elseif ($personasRemaining > 0)
            {{ trans_choice(
                'You can create :count more persona.|You can create :count more personas.',
                $personasRemaining,
                ['count' => $personasRemaining],
            ) }}
            <span class="text-zinc-400 dark:text-zinc-500">
                {{ __('(of :limit in total)', ['limit' => $personaLimit]) }}
            </span>
        @else
            <span class="font-medium text-rose-600 dark:text-rose-400">
                {{ __('You have reached the limit of :count personas.', ['count' => $personaLimit]) }}
            </span>
        @endif
    </p>

    <ul class="mt-6 space-y-3">
        @forelse ($personas as $row)
            @php($persona = $row['persona'])
            <li
                class="flex flex-wrap items-center gap-4 rounded-lg border p-4 {{
                    ((int) $persona->id === (int) ($activePersonaId ?? 0))
                        ? 'border-rose-500/60 bg-rose-500/5'
                        : 'border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-900'
                }}"
                data-test="personas-row"
                data-persona-slug="{{ $persona->slug }}"
            >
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

                <div class="min-w-0 flex-1">
                    <div class="flex items-center gap-2">
                        <a
                            href="{{ route('persona.show', ['persona' => $persona->slug]) }}"
                            class="truncate font-medium text-zinc-900 hover:underline dark:text-zinc-100"
                        >
                            {{ $persona->name }}
                        </a>
                        <span class="rounded bg-zinc-100 px-1.5 py-0.5 text-xs text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300">
                            {{ $row['roleLabel'] }}
                        </span>
                        @if (((int) $persona->id === (int) ($activePersonaId ?? 0)))
                            <span class="rounded bg-rose-500 px-1.5 py-0.5 text-xs font-medium text-white" data-test="personas-active-badge">
                                {{ __('Acting') }}
                            </span>
                        @endif
                    </div>
                    <p class="mt-0.5 truncate text-xs text-zinc-500 dark:text-zinc-400">
                        {{ $persona->type->label() }} &middot; /p/{{ $persona->slug }}
                    </p>
                </div>

                <div class="flex items-center gap-2">
                    @unless (((int) $persona->id === (int) ($activePersonaId ?? 0)))
                        <flux:button
                            icon="arrow-right-start-on-rectangle"
                            wire:click="$wire.call('activate', {{ $persona->id }})"
                            data-test="personas-activate"
                        >
                            {{ __('Act as this persona') }}
                        </flux:button>
                    @endunless

                    <flux:button
                        icon="cog-6-tooth"
                        href="{{ route('personas.manage', ['persona' => $persona->slug]) }}"
                        data-test="personas-manage-link"
                    >
                        {{ __('Manage') }}
                    </flux:button>
                </div>
            </li>
        @empty
            <li
                class="rounded-lg border border-dashed border-zinc-300 p-10 text-center text-sm text-zinc-500 dark:border-zinc-700 dark:text-zinc-400"
                data-test="personas-empty"
            >
                {{ __('You have no personas yet.') }}
            </li>
        @endforelse
    </ul>

    @if ($canManagePersonas && $canCreatePersona)
    <flux:modal wire:model="showCreateModal" class="space-y-6" data-test="personas-create-modal">
        <form wire:submit="save" class="space-y-6">
            <div class="flex items-start gap-4">
                <div class="shrink-0">
                    @if ($avatar)
                        <img
                            src="{{ $avatar->temporaryUrl() }}"
                            alt="{{ __('Avatar preview') }}"
                            class="h-16 w-16 rounded-full object-cover ring-2 ring-rose-500"
                        />
                    @else
                        <div class="flex h-16 w-16 items-center justify-center rounded-full bg-rose-500 text-xl font-medium text-white">
                            {{ \Illuminate\Support\Str::initials($name ?: '?') }}
                        </div>
                    @endif
                </div>

                <div class="flex-1 space-y-2">
                    <flux:input
                        wire:model="avatar"
                        :label="__('Avatar')"
                        type="file"
                        accept="image/jpeg,image/png"
                    />
                    <p class="text-xs text-zinc-500 dark:text-zinc-400">
                        {{ __('JPEG or PNG.') }}
                    </p>
                </div>
            </div>

            <flux:field>
                <flux:input
                    wire:model="name"
                    :label="__('Public name')"
                    placeholder="{{ __('e.g. Midnight Drive') }}"
                    required
                    data-test="personas-create-name"
                />
                <flux:error name="name" />
            </flux:field>

            <flux:field>
                <flux:input
                    wire:model="slug"
                    :label="__('Link')"
                    placeholder="{{ __('auto-generated') }}"
                    data-test="personas-create-slug"
                />
                <flux:description>
                    <span class="break-all">{{ $this->slugPreview() }}</span>
                </flux:description>
                <flux:error name="slug" />
            </flux:field>

            <flux:field>
                <flux:select wire:model="type" :label="__('Type')" data-test="personas-create-type">
                    @foreach (\App\Enums\PersonaType::cases() as $typeCase)
                        <option value="{{ $typeCase->value }}">{{ $typeCase->label() }}</option>
                    @endforeach
                </flux:select>
                <flux:error name="type" />
            </flux:field>

            <flux:field>
                <flux:textarea
                    wire:model="bio"
                    :label="__('Bio')"
                    rows="3"
                    maxlength="2000"
                    data-test="personas-create-bio"
                />
                <flux:error name="bio" />
            </flux:field>

            <flux:checkbox
                wire:model="makeActive"
                :label="__('Act as this persona right away')"
                data-test="personas-create-active"
            />

            <div class="flex justify-end gap-2">
                <flux:button icon="x-mark" wire:click="closeCreateModal" data-test="personas-create-cancel">
                    {{ __('Cancel') }}
                </flux:button>
                <flux:button icon="check" variant="primary" type="submit" data-test="personas-create-save">
                    {{ __('Create persona') }}
                </flux:button>
            </div>
        </form>
    </flux:modal>
    @endif
</section>
