@props([
    /**
     * The curated albums (`Illuminate\Support\Collection` of
     * `App\Models\Playlist`, in the administrator's order).
     */
    'albums',

    /**
     * The prefix of the data-test markers.
     */
    'testPrefix' => 'trending-albums',
])

{{-- The "Hear what's trending" row -- the first thing on the
     front page.

     A horizontally scrolling row of square album tiles (two rows
     from `md` up, one on a phone), each with a play button that
     replaces the queue with the album's tracks, and the "Explore
     trending albums" button that opens the page carrying them ALL
     (the front page shows at most twenty).

     The row renders NOTHING when no album is trending: the front
     page then opens on the mission hero / the featured tracks, as
     it did before. --}}
@if ($albums->isNotEmpty())
    <section class="mb-8 space-y-4" data-test="{{ $testPrefix }}">
        <header class="flex flex-wrap items-center justify-between gap-3">
            <x-section-heading icon="fire">
                {{ __("Hear what's trending") }}
            </x-section-heading>

            <a
                href="{{ route('albums.index') }}"
                wire:navigate
                class="inline-flex items-center gap-1.5 rounded-md border border-zinc-200 px-3 py-1.5 text-sm font-medium text-zinc-700 transition hover:bg-zinc-50 dark:border-zinc-700 dark:text-zinc-200 dark:hover:bg-zinc-800"
                data-test="{{ $testPrefix }}-explore"
            >
                <flux:icon.rectangle-stack class="h-4 w-4" />
                {{ __('Explore trending albums') }}
            </a>
        </header>

        <ul
            class="grid grid-flow-col grid-rows-1 auto-cols-[9.5rem] gap-4 overflow-x-auto pb-2 md:grid-rows-2 md:auto-cols-[11rem]"
            data-test="{{ $testPrefix }}-list"
        >
            @foreach ($albums as $album)
                <x-trending-album-tile :album="$album" />
            @endforeach
        </ul>
    </section>
@endif
