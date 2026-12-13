{{-- The EXPLORE ALBUMS page (`/albums`).

     Two tabs: the curated "Trending" list (the whole row the front
     page shows the first twenty of) and "All albums" (every public
     album, newest first).

     The tiles are the SAME component the front page's row renders
     (`<x-trending-album-tile>`), in its `fluid` flavour so they
     fill the cells of the grid. --}}

<div class="mx-auto w-full max-w-[1240px] space-y-6">
    <header class="flex flex-wrap items-center justify-between gap-3">
        <x-section-heading icon="rectangle-stack">
            {{ __('Albums') }}
        </x-section-heading>

        <span class="text-sm text-zinc-500 dark:text-zinc-400" data-test="albums-count">
            {{ $albums->total() }} {{ __('albums') }}
        </span>
    </header>

    {{-- The tabs. The open one carries `aria-current`; both are
         buttons (the tab is client state that travels in the URL,
         so a link would do a full page load for nothing). Every
         button carries an icon. --}}
    <div class="flex flex-wrap items-center gap-2" role="group" aria-label="{{ __('Album lists') }}">
        <button
            type="button"
            wire:click="setTab('trending')"
            @if ($tab === 'trending') aria-current="true" @endif
            class="inline-flex items-center gap-1.5 rounded-md border px-3 py-1.5 text-sm font-medium transition @if ($tab === 'trending') border-rose-500 bg-rose-50 text-rose-700 dark:border-rose-500 dark:bg-rose-950/40 dark:text-rose-200 @else border-zinc-200 text-zinc-700 hover:bg-zinc-50 dark:border-zinc-700 dark:text-zinc-200 dark:hover:bg-zinc-800 @endif"
            data-test="albums-tab-trending"
        >
            <flux:icon.fire class="h-4 w-4" />
            {{ __('Trending') }}
        </button>

        <button
            type="button"
            wire:click="setTab('all')"
            @if ($tab === 'all') aria-current="true" @endif
            class="inline-flex items-center gap-1.5 rounded-md border px-3 py-1.5 text-sm font-medium transition @if ($tab === 'all') border-rose-500 bg-rose-50 text-rose-700 dark:border-rose-500 dark:bg-rose-950/40 dark:text-rose-200 @else border-zinc-200 text-zinc-700 hover:bg-zinc-50 dark:border-zinc-700 dark:text-zinc-200 dark:hover:bg-zinc-800 @endif"
            data-test="albums-tab-all"
        >
            <flux:icon.rectangle-stack class="h-4 w-4" />
            {{ __('All albums') }}
        </button>
    </div>

    @if ($albums->isEmpty())
        <p
            class="rounded-lg border border-dashed border-zinc-300 p-8 text-center text-sm text-zinc-500 dark:border-zinc-700 dark:text-zinc-400"
            data-test="albums-empty"
        >
            @if ($tab === 'all')
                {{ __('No public album yet.') }}
            @else
                {{ __('No album is trending yet. Check back soon.') }}
            @endif
        </p>
    @else
        {{-- The tiles are DIVs (the tile's root must stay valid
             inside both this grid and the front page's carousel
             item), so the grid is a plain div and not a `<ul>`. --}}
        <div
            class="grid grid-cols-2 gap-4 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-6"
            data-test="albums-grid"
            wire:loading.class="opacity-60"
            wire:target="gotoPage, nextPage, previousPage, setTab"
        >
            @foreach ($albums as $album)
                <x-trending-album-tile :album="$album" fluid testPrefix="albums-album" />
            @endforeach
        </div>

        <div class="mt-6">
            {{ $albums->links() }}
        </div>
    @endif
</div>
