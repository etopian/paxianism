{{-- The "front page tracks" page of the admin panel: the
     CURATED list of promoted tracks the visitors see before they
     sign in.

     The list is REORDERED with drag & drop (and with the up / down
     chevrons -- the native HTML5 drag and drop does not work on a
     touch screen). The rows are rendered by the server, so a drop
     does not move a row on its own: the whole new order travels to
     the server, which persists it and re-renders the list.

     The drag & drop lives in `resources/js/promoted-tracks.js`:
     the CSP-safe build of Alpine cannot parse a function body in
     an inline expression, and it cannot resolve a browser global
     (`window`) either. --}}

<div class="mx-auto w-full max-w-[1240px] space-y-6">
    <header class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1 class="text-2xl font-semibold text-zinc-900 dark:text-zinc-50" data-test="admin-promoted-title">
                {{ __('Front page tracks') }}
            </h1>
            <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">
                {{ __('These are the tracks the visitors see before they sign in. Drag them to reorder the list.') }}
            </p>
        </div>
        <span class="text-sm text-zinc-500 dark:text-zinc-400" data-test="admin-promoted-count">
            {{ $promotedTracks->count() }} {{ __('promoted') }}
        </span>
    </header>

    {{-- THE CURATED LIST --}}
    <section
        class="rounded-lg border border-zinc-200 bg-white p-4 dark:border-zinc-800 dark:bg-zinc-900"
        x-data="promotedTracks"
        data-test="admin-promoted-list"
    >
        @if ($promotedTracks->isEmpty())
            <p class="py-8 text-center text-sm text-zinc-500 dark:text-zinc-400" data-test="admin-promoted-empty">
                {{ __('No track is on the front page yet.') }}
            </p>
        @else
            <ul class="space-y-2">
                @foreach ($promotedTracks as $track)
                    <li
                        class="flex items-center gap-3 rounded-md border border-zinc-200 bg-zinc-50 p-2 dark:border-zinc-700 dark:bg-zinc-800"
                        draggable="true"
                        x-on:dragstart="onDragStart($event, {{ (int) $track->id }})"
                        x-on:dragover.prevent="onDragOver($event, {{ (int) $track->id }})"
                        x-on:drop="onDrop($event, {{ (int) $track->id }})"
                        x-on:dragend="onDragEnd()"
                        :class="dropTargetId === {{ (int) $track->id }} ? (dropPosition === 'after' ? 'border-b-2 border-rose-500' : 'border-t-2 border-rose-500') : ''"
                        data-test="admin-promoted-row"
                        data-track-id="{{ $track->id }}"
                    >
                        {{-- The grip: the row is the drag source. --}}
                        <span
                            class="cursor-grab text-zinc-400"
                            title="{{ __('Drag to reorder') }}"
                            aria-hidden="true"
                        >
                            <flux:icon.bars-3 class="h-4 w-4" />
                        </span>

                        @if ($track->cover_image_path)
                            <img
                                src="{{ $track->coverThumbUrl() }}"
                                alt=""
                                class="h-10 w-10 shrink-0 rounded object-cover"
                            />
                        @else
                            <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded bg-zinc-100 text-zinc-500 dark:bg-zinc-700 dark:text-zinc-400">
                                <flux:icon.musical-note class="h-4 w-4" />
                            </span>
                        @endif

                        <div class="min-w-0 flex-1">
                            <p class="truncate text-sm font-medium text-zinc-900 dark:text-zinc-100" data-test="admin-promoted-track-title">
                                {{ $track->title }}
                            </p>
                            <p class="truncate text-xs text-zinc-500 dark:text-zinc-400">
                                {{ $track->persona->name }}
                            </p>
                        </div>

                        {{-- The touch fallback: the native HTML5 drag
                             and drop does not work on a touch
                             screen, so the chevrons move the row. --}}
                        <div class="flex shrink-0 items-center gap-1">
                            <button
                                type="button"
                                wire:click="moveUp({{ (int) $track->id }})"
                                class="inline-flex h-7 w-7 items-center justify-center rounded text-zinc-500 transition hover:bg-zinc-200 hover:text-zinc-900 dark:text-zinc-400 dark:hover:bg-zinc-700 dark:hover:text-zinc-100"
                                aria-label="{{ __('Move :title up', ['title' => $track->title]) }}"
                                title="{{ __('Move up') }}"
                                data-test="admin-promoted-move-up"
                            >
                                <flux:icon.chevron-up class="h-3.5 w-3.5" />
                            </button>
                            <button
                                type="button"
                                wire:click="moveDown({{ (int) $track->id }})"
                                class="inline-flex h-7 w-7 items-center justify-center rounded text-zinc-500 transition hover:bg-zinc-200 hover:text-zinc-900 dark:text-zinc-400 dark:hover:bg-zinc-700 dark:hover:text-zinc-100"
                                aria-label="{{ __('Move :title down', ['title' => $track->title]) }}"
                                title="{{ __('Move down') }}"
                                data-test="admin-promoted-move-down"
                            >
                                <flux:icon.chevron-down class="h-3.5 w-3.5" />
                            </button>
                            <button
                                type="button"
                                wire:click="unpromote({{ (int) $track->id }})"
                                wire:confirm="{{ __('Take this track off the front page?') }}"
                                class="inline-flex h-7 w-7 items-center justify-center rounded text-zinc-500 transition hover:bg-rose-50 hover:text-rose-600 dark:text-zinc-400 dark:hover:bg-rose-950/40 dark:hover:text-rose-400"
                                aria-label="{{ __('Take :title off the front page', ['title' => $track->title]) }}"
                                title="{{ __('Take off the front page') }}"
                                data-test="admin-promoted-remove"
                            >
                                <flux:icon.x-mark class="h-3.5 w-3.5" />
                            </button>
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    {{-- THE CANDIDATES -- the public tracks that are not on the
         front page yet. --}}
    <section class="rounded-lg border border-zinc-200 bg-white p-4 dark:border-zinc-800 dark:bg-zinc-900">
        <h2 class="text-sm font-semibold uppercase tracking-wide text-zinc-500 dark:text-zinc-400">
            {{ __('Add a track') }}
        </h2>

        <div class="mt-3">
            <label for="admin-promoted-search" class="sr-only">{{ __('Search tracks') }}</label>
            <input
                id="admin-promoted-search"
                type="search"
                wire:model.live.debounce.300ms="search"
                placeholder="{{ __('Search the tracks') }}"
                class="w-full rounded-md border border-zinc-200 bg-white px-3 py-2 text-sm text-zinc-700 placeholder-zinc-400 focus:border-rose-500 focus:ring-rose-500 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-200"
                data-test="admin-promoted-search"
            />
        </div>

        @if ($candidates->isEmpty())
            <p class="mt-4 py-6 text-center text-sm text-zinc-500 dark:text-zinc-400" data-test="admin-promoted-candidates-empty">
                @if (trim($search) !== '')
                    {{ __('No track matches your search.') }}
                @else
                    {{ __('Every public track is already on the front page.') }}
                @endif
            </p>
        @else
            <ul class="mt-3 divide-y divide-zinc-100 dark:divide-zinc-800" data-test="admin-promoted-candidates">
                @foreach ($candidates as $track)
                    <li class="flex items-center gap-3 py-2" data-test="admin-promoted-candidate">
                        @if ($track->cover_image_path)
                            <img
                                src="{{ $track->coverThumbUrl() }}"
                                alt=""
                                class="h-9 w-9 shrink-0 rounded object-cover"
                            />
                        @else
                            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded bg-zinc-100 text-zinc-500 dark:bg-zinc-700 dark:text-zinc-400">
                                <flux:icon.musical-note class="h-3.5 w-3.5" />
                            </span>
                        @endif
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-sm font-medium text-zinc-900 dark:text-zinc-100">
                                {{ $track->title }}
                            </p>
                            <p class="truncate text-xs text-zinc-500 dark:text-zinc-400">
                                {{ $track->persona->name }}
                            </p>
                        </div>
                        <flux:button
                            type="button"
                            icon="plus"
                            size="sm"
                            variant="filled"
                            class="shrink-0 whitespace-nowrap"
                            wire:click="promote({{ (int) $track->id }})"
                            wire:loading.attr="disabled"
                            wire:target="promote"
                            data-test="admin-promoted-add"
                        >
                            {{ __('Add') }}
                        </flux:button>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
</div>
