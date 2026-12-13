{{-- The "trending albums" page of the admin panel: the CURATED
     row of albums at the top of the front page ("Hear what's
     trending").

     The list is REORDERED with drag & drop (and with the up / down
     chevrons -- the native HTML5 drag and drop does not work on a
     touch screen). The rows are rendered by the server, so a drop
     does not move a row on its own: the whole new order travels to
     the server, which persists it and re-renders the list.

     The drag & drop lives in `resources/js/trending-albums.js`:
     the CSP-safe build of Alpine cannot parse a function body in
     an inline expression, and it cannot resolve a browser global
     (`window`) either.

     The front page shows the FIRST TWENTY albums of this list; the
     rest are reachable on the explore page (`/albums`). --}}

<div class="mx-auto w-full max-w-[1240px] space-y-6">
    <header class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1 class="text-2xl font-semibold text-zinc-900 dark:text-zinc-50" data-test="admin-trending-title">
                {{ __('Trending albums') }}
            </h1>
            <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">
                {{ __('These are the albums the "Hear what\'s trending" row of the front page shows. Drag them to reorder the list. The first twenty are on the front page; the rest stay on the explore page.') }}
            </p>
        </div>
        <span class="text-sm text-zinc-500 dark:text-zinc-400" data-test="admin-trending-count">
            {{ $trendingAlbums->count() }} {{ __('trending') }}
        </span>
    </header>

    {{-- THE CURATED LIST --}}
    <section
        class="rounded-lg border border-zinc-200 bg-white p-4 dark:border-zinc-800 dark:bg-zinc-900"
        x-data="trendingAlbums"
        data-test="admin-trending-list"
    >
        @if ($trendingAlbums->isEmpty())
            <p class="py-8 text-center text-sm text-zinc-500 dark:text-zinc-400" data-test="admin-trending-empty">
                {{ __('No album is trending yet.') }}
            </p>
        @else
            <ul class="space-y-2">
                @foreach ($trendingAlbums as $album)
                    <li
                        class="flex items-center gap-3 rounded-md border border-zinc-200 bg-zinc-50 p-2 dark:border-zinc-700 dark:bg-zinc-800"
                        draggable="true"
                        x-on:dragstart="onDragStart($event, {{ (int) $album->id }})"
                        x-on:dragover.prevent="onDragOver($event, {{ (int) $album->id }})"
                        x-on:drop="onDrop($event, {{ (int) $album->id }})"
                        x-on:dragend="onDragEnd()"
                        :class="dropTargetId === {{ (int) $album->id }} ? (dropPosition === 'after' ? 'border-b-2 border-rose-500' : 'border-t-2 border-rose-500') : ''"
                        data-test="admin-trending-row"
                        data-album-id="{{ $album->id }}"
                    >
                        {{-- The grip: the row is the drag source. --}}
                        <span
                            class="cursor-grab text-zinc-400"
                            title="{{ __('Drag to reorder') }}"
                            aria-hidden="true"
                        >
                            <flux:icon.bars-3 class="h-4 w-4" />
                        </span>

                        @if ($album->banner_path)
                            <img
                                src="{{ \App\Support\StorageUrl::public($album->banner_path, $album->updated_at?->getTimestamp()) }}"
                                alt=""
                                class="h-10 w-10 shrink-0 rounded object-cover"
                            />
                        @else
                            <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded bg-zinc-100 text-zinc-500 dark:bg-zinc-700 dark:text-zinc-400">
                                <flux:icon.rectangle-stack class="h-4 w-4" />
                            </span>
                        @endif

                        <div class="min-w-0 flex-1">
                            <p class="truncate text-sm font-medium text-zinc-900 dark:text-zinc-100" data-test="admin-trending-album-title">
                                {{ $album->title }}
                            </p>
                            <p class="truncate text-xs text-zinc-500 dark:text-zinc-400">
                                {{ $album->persona->name }}
                                @if (! $album->is_public)
                                    · <span class="text-amber-600 dark:text-amber-400">{{ __('Private') }}</span>
                                @endif
                            </p>
                        </div>

                        {{-- The touch fallback: the native HTML5 drag
                             and drop does not work on a touch
                             screen, so the chevrons move the row. --}}
                        <div class="flex shrink-0 items-center gap-1">
                            <button
                                type="button"
                                wire:click="moveUp({{ (int) $album->id }})"
                                class="inline-flex h-7 w-7 items-center justify-center rounded text-zinc-500 transition hover:bg-zinc-200 hover:text-zinc-900 dark:text-zinc-400 dark:hover:bg-zinc-700 dark:hover:text-zinc-100"
                                aria-label="{{ __('Move :title up', ['title' => $album->title]) }}"
                                title="{{ __('Move up') }}"
                                data-test="admin-trending-move-up"
                            >
                                <flux:icon.chevron-up class="h-3.5 w-3.5" />
                            </button>
                            <button
                                type="button"
                                wire:click="moveDown({{ (int) $album->id }})"
                                class="inline-flex h-7 w-7 items-center justify-center rounded text-zinc-500 transition hover:bg-zinc-200 hover:text-zinc-900 dark:text-zinc-400 dark:hover:bg-zinc-700 dark:hover:text-zinc-100"
                                aria-label="{{ __('Move :title down', ['title' => $album->title]) }}"
                                title="{{ __('Move down') }}"
                                data-test="admin-trending-move-down"
                            >
                                <flux:icon.chevron-down class="h-3.5 w-3.5" />
                            </button>
                            <button
                                type="button"
                                wire:click="unpromote({{ (int) $album->id }})"
                                wire:confirm="{{ __('Take this album off the trending row?') }}"
                                class="inline-flex h-7 w-7 items-center justify-center rounded text-zinc-500 transition hover:bg-rose-50 hover:text-rose-600 dark:text-zinc-400 dark:hover:bg-rose-950/40 dark:hover:text-rose-400"
                                aria-label="{{ __('Take :title off the trending row', ['title' => $album->title]) }}"
                                title="{{ __('Take off the trending row') }}"
                                data-test="admin-trending-remove"
                            >
                                <flux:icon.x-mark class="h-3.5 w-3.5" />
                            </button>
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    {{-- THE CANDIDATES -- the public albums that are not in the
         row yet. --}}
    <section class="rounded-lg border border-zinc-200 bg-white p-4 dark:border-zinc-800 dark:bg-zinc-900">
        <h2 class="text-sm font-semibold uppercase tracking-wide text-zinc-500 dark:text-zinc-400">
            {{ __('Add an album') }}
        </h2>

        <div class="mt-3">
            <label for="admin-trending-search" class="sr-only">{{ __('Search albums') }}</label>
            <input
                id="admin-trending-search"
                type="search"
                wire:model.live.debounce.300ms="search"
                placeholder="{{ __('Search the albums') }}"
                class="w-full rounded-md border border-zinc-200 bg-white px-3 py-2 text-sm text-zinc-700 placeholder-zinc-400 focus:border-rose-500 focus:ring-rose-500 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-200"
                data-test="admin-trending-search"
            />
        </div>

        @if ($candidates->isEmpty())
            <p class="mt-4 py-6 text-center text-sm text-zinc-500 dark:text-zinc-400" data-test="admin-trending-candidates-empty">
                @if (trim($search) !== '')
                    {{ __('No album matches your search.') }}
                @else
                    {{ __('Every public album is already trending.') }}
                @endif
            </p>
        @else
            <ul class="mt-3 divide-y divide-zinc-100 dark:divide-zinc-800" data-test="admin-trending-candidates">
                @foreach ($candidates as $album)
                    <li class="flex items-center gap-3 py-2" data-test="admin-trending-candidate">
                        @if ($album->banner_path)
                            <img
                                src="{{ \App\Support\StorageUrl::public($album->banner_path, $album->updated_at?->getTimestamp()) }}"
                                alt=""
                                class="h-9 w-9 shrink-0 rounded object-cover"
                            />
                        @else
                            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded bg-zinc-100 text-zinc-500 dark:bg-zinc-700 dark:text-zinc-400">
                                <flux:icon.rectangle-stack class="h-3.5 w-3.5" />
                            </span>
                        @endif
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-sm font-medium text-zinc-900 dark:text-zinc-100">
                                {{ $album->title }}
                            </p>
                            <p class="truncate text-xs text-zinc-500 dark:text-zinc-400">
                                {{ $album->persona->name }}
                            </p>
                        </div>
                        <flux:button
                            type="button"
                            icon="plus"
                            size="sm"
                            variant="filled"
                            class="shrink-0 whitespace-nowrap"
                            wire:click="promote({{ (int) $album->id }})"
                            wire:loading.attr="disabled"
                            wire:target="promote"
                            data-test="admin-trending-add"
                        >
                            {{ __('Add') }}
                        </flux:button>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
</div>
