{{-- The track picker.

     ONE component, used by every place that lets the owner put a
     track into a playlist or an album:

       - the profile's "New playlist" / "New album" modal (the
         CREATE flavour of the editor modal),
       - the album page's EDIT modal (an album is a release by one
         persona, so its tracklist is managed in one place -- the
         "Add track" button and its standalone modal were removed
         from the toolbar).

     Everything it needs is passed IN -- the search term, the
     matching tracks, the name of the Livewire property and the
     name of the method that adds one -- so the component never
     reaches into the host component itself.

     The results are filtered by the CALLER: a playlist may hold
     any public track, an album only the owner's own persona's
     tracks. --}}
@props([
    // The current search term (so the component knows whether to
    // show the results at all).
    'search' => '',
    // The Livewire PROPERTY that holds the search term -- the
    // input is bound to it with `wire:model`.
    'searchProperty' => 'trackSearch',
    // The matching tracks (a collection of Track models).
    'results' => null,
    // The Livewire METHOD that adds one track.
    'addMethod' => 'addTrack',
    // The prefix of the `data-test` markers.
    'testPrefix' => 'playlist-track-picker',
    // How a result is rendered:
    //   'compact'    -- a slim row (title · artist + the Add button),
    //   'soundcloud' -- the rich SoundCloud card (the playlist and
    //                   album page's picker; those pages list their
    //                   tracks with the SoundCloud card everywhere
    //                   else, so the search results match).
    'variant' => 'compact',
])

<div class="space-y-1.5">
    <label for="{{ $testPrefix }}-search" class="text-sm font-medium">
        {{ __('Add tracks') }}
    </label>

    <input
        id="{{ $testPrefix }}-search"
        type="search"
        wire:model.live.debounce.400ms="{{ $searchProperty }}"
        placeholder="{{ __('Search for a track to add') }}"
        class="w-full rounded-md border border-zinc-200 bg-white px-3 py-2 text-sm text-zinc-700 placeholder-zinc-400 focus:border-rose-500 focus:ring-rose-500 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-200"
        data-test="{{ $testPrefix }}-search"
    />

    @if (trim((string) $search) !== '')
        <ul
            class="divide-y divide-zinc-100 rounded-md border border-zinc-200 dark:divide-zinc-800 dark:border-zinc-700"
            data-test="{{ $testPrefix }}-results"
        >
            @forelse ($results as $result)
                <li
                    @class([
                        'flex items-center gap-3 bg-white px-3 py-2 dark:bg-zinc-900',
                        'gap-2' => $variant === 'soundcloud',
                    ])
                    data-test="{{ $testPrefix }}-result"
                >
                    @if ($variant === 'soundcloud')
                        <div class="min-w-0 flex-1">
                            <x-track-card-soundcloud
                                :track="$result"
                                :show-uploader="true"
                            />
                        </div>
                    @else
                        @if ($result->cover_url)
                            <img
                                src="{{ $result->cover_url }}"
                                alt=""
                                class="h-8 w-8 shrink-0 rounded object-cover"
                            >
                        @endif

                        <div class="min-w-0 flex-1 truncate text-sm">
                            <span class="font-medium">{{ $result->title }}</span>
                            <span class="px-1 text-zinc-300 dark:text-zinc-600" aria-hidden="true">·</span>
                            <span class="text-zinc-500 dark:text-zinc-400">{{ $result->displayArtist() }}</span>
                        </div>
                    @endif

                    <button
                        type="button"
                        wire:click="{{ $addMethod }}({{ $result->id }})"
                        class="inline-flex shrink-0 items-center gap-1 rounded-md border border-zinc-200 px-2 py-1 text-xs font-medium text-zinc-600 transition hover:bg-zinc-50 dark:border-zinc-700 dark:text-zinc-300 dark:hover:bg-zinc-800"
                        data-test="{{ $testPrefix }}-add"
                    >
                        <flux:icon.plus class="h-3.5 w-3.5" />
                        {{ __('Add') }}
                    </button>
                </li>
            @empty
                <li class="px-3 py-2 text-sm text-zinc-500 dark:text-zinc-400">
                    {{ __('No public tracks match that search.') }}
                </li>
            @endforelse
        </ul>
    @endif
</div>
