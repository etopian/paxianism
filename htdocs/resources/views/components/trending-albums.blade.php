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

{{-- The "Hear what's trending" row -- beneath the mission hero
     on the front page (a signed-in account, which sees no hero,
     opens straight on it).

     A CAROUSEL of square album tiles -- ONE row, as many tiles
     as the screen fits, arrows on the sides that scroll one tile
     at a time (`resources/views/flux/carousel.blade.php`, the
     app's own carousel). Touch screens scroll the row natively;
     on a phone the arrows hide and the swipe is the only
     affordance it needs.

     Each tile has a play button that replaces the queue with the
     album's tracks; the "Explore trending albums" button opens
     the page carrying them ALL (the front page shows at most
     twenty).

     The section renders NOTHING when no album is trending: the
     front page then opens on the mission hero / the featured
     tracks, as it did before. --}}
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

        {{-- The tiles carry `fluid` and the ITEM owns the width,
             so the carousel's slides are a consistent size. --}}
        @php($trendingLabel = __("Hear what's trending"))
        <flux:carousel
            :label="$trendingLabel"
            class="pb-1"
            data-test="{{ $testPrefix }}-list"
        >
            @foreach ($albums as $album)
                <flux:carousel.item class="w-40 sm:w-44">
                    <x-trending-album-tile :album="$album" fluid />
                </flux:carousel.item>
            @endforeach
        </flux:carousel>
    </section>
@endif
