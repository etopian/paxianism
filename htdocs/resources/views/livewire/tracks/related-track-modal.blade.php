{{-- Modal: make a track a RELATED TRACK of one of the user's
     own tracks.

     Mounted at the bottom of `layouts/app/header.blade.php` and
     `layouts/landing.blade.php` as a top-level
     `<livewire:tracks.related-track-modal />`, so the "Add as
     related track" item in the kebab menu of ANY track card can
     open it from anywhere.

     The opener dispatches a `show-track-related` window event
     with the track id; the Alpine listener below calls
     `openForTrack()` on this component.

     It is an Alpine listener and NOT a Livewire `#[On]`
     listener on purpose: Livewire v4 only catches events that
     carry Livewire's own marker, so a plain
     `window.dispatchEvent(new CustomEvent(...))` would never
     reach a `#[On]` handler.

     The `x-on` sits on the `<flux:modal>` element itself (the
     wrapper), because the modal's CONTENT is only rendered once a
     track is loaded -- a listener inside the content would not be
     attached yet when the first event arrives.

     The modal shows the track and the ACTIVE persona's own tracks
     with a search over them: the picked one becomes the HOST --
     the card's track is attached to it as a related track. --}}

<flux:modal
    wire:model="open"
    focusable
    class="max-w-lg"
    x-on:show-track-related.window="$wire.openForTrack($event.detail.id)"
    data-test="related-track-modal"
>
    @if ($trackId !== null)
        <div class="space-y-5">
            <div>
                <flux:heading size="lg">{{ __('Add as a related track') }}</flux:heading>
                <flux:subheading>{{ __('Attach this track to one of your own tracks, so it shows up in its related tracks.') }}</flux:subheading>
            </div>

            {{-- The track preview --}}
            <div class="flex items-center gap-3 rounded-md border border-zinc-200 bg-zinc-50 p-3 dark:border-zinc-700 dark:bg-zinc-800">
                @if ($coverUrl !== null)
                    <img
                        src="{{ $coverUrl }}"
                        alt="{{ $trackTitle ?? '' }}"
                        class="h-12 w-12 shrink-0 rounded object-cover"
                    />
                @else
                    <div class="flex h-12 w-12 shrink-0 items-center justify-center rounded bg-zinc-200 dark:bg-zinc-700">
                        <flux:icon.musical-note class="h-5 w-5 text-zinc-500 dark:text-zinc-400" />
                    </div>
                @endif
                <div class="min-w-0 flex-1">
                    <p class="truncate text-sm font-medium" data-test="related-track-title-preview">
                        {{ $trackTitle ?? __('Untitled track') }}
                    </p>
                    @if ($trackArtist !== null)
                        <p class="truncate text-xs text-zinc-500 dark:text-zinc-400">
                            {{ $trackArtist }}
                        </p>
                    @endif
                </div>
            </div>

            {{-- The tracks of the active persona. The search
                 narrows the list down: an artist with a hundred
                 tracks cannot scroll through them all. --}}
            <div class="space-y-2">
                @if ($hasTracks)
                    <label for="related-track-search" class="text-sm font-medium">
                        {{ __('Your tracks') }}
                    </label>
                    <input
                        id="related-track-search"
                        type="search"
                        wire:model.live.debounce.300ms="search"
                        placeholder="{{ __('Search your tracks') }}"
                        class="w-full rounded-md border border-zinc-200 bg-white px-3 py-2 text-sm text-zinc-700 placeholder-zinc-400 focus:border-rose-500 focus:ring-rose-500 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-200"
                        data-test="related-track-search"
                    />
                @endif

                @if (count($tracks) > 0)
                    <ul
                        class="max-h-64 divide-y divide-zinc-100 overflow-y-auto rounded-md border border-zinc-200 dark:divide-zinc-800 dark:border-zinc-700"
                        data-test="related-track-list"
                    >
                        @foreach ($tracks as $host)
                            @php
                                $added = in_array((int) $host->id, $addedTrackIds, true);
                            @endphp
                            <li
                                class="flex items-center gap-3 px-3 py-2"
                                data-test="related-track-row"
                            >
                                @if ($host->cover_image_path)
                                    <img
                                        src="{{ $host->coverThumbUrl() }}"
                                        alt=""
                                        class="h-10 w-10 shrink-0 rounded-md object-cover"
                                        data-test="related-track-cover"
                                    />
                                @else
                                    <span
                                        class="flex h-10 w-10 shrink-0 items-center justify-center rounded-md bg-zinc-100 text-zinc-500 dark:bg-zinc-800 dark:text-zinc-400"
                                        data-test="related-track-cover-placeholder"
                                    >
                                        <flux:icon.musical-note class="h-4 w-4" />
                                    </span>
                                @endif
                                <div class="min-w-0 flex-1">
                                    <p class="truncate text-sm font-medium" data-test="related-track-host-title">
                                        {{ $host->title }}
                                    </p>
                                    <p class="truncate text-xs text-zinc-500 dark:text-zinc-400">
                                        {{ __('Related tracks') }}
                                    </p>
                                </div>
                                @if ($added)
                                    <span
                                        class="inline-flex shrink-0 items-center gap-1 rounded-md bg-rose-50 px-2 py-1 text-xs font-medium text-rose-600 dark:bg-rose-950/40 dark:text-rose-400"
                                        data-test="related-track-added"
                                    >
                                        <flux:icon.check class="h-3.5 w-3.5" />
                                        {{ __('Added') }}
                                    </span>
                                @else
                                    {{-- The `icon` PROP and not an
                                         `<flux:icon>` in the slot: a
                                         button with a `wire:click`
                                         gets a loading indicator, and
                                         Flux then wraps the whole
                                         SLOT in a span -- an SVG in
                                         a span is `display: block`,
                                         so the icon would stack
                                         ABOVE the label. The prop
                                         renders the icon OUTSIDE
                                         that span, so the two sit on
                                         one line. --}}
                                    <flux:button
                                        type="button"
                                        icon="plus"
                                        size="sm"
                                        variant="filled"
                                        class="shrink-0 whitespace-nowrap"
                                        wire:click="addAsRelated({{ (int) $host->id }})"
                                        wire:loading.attr="disabled"
                                        wire:target="addAsRelated"
                                        data-test="related-track-add"
                                    >
                                        {{ __('Add') }}
                                    </flux:button>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @else
                    <p
                        class="rounded-md border border-zinc-200 bg-zinc-50 p-3 text-sm text-zinc-500 dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-400"
                        data-test="related-track-empty"
                    >
                        @if ($hasTracks)
                            {{ __('No track matches your search.') }}
                        @else
                            {{ __('You have no tracks yet, so there is nothing to relate this track to.') }}
                        @endif
                    </p>
                @endif
            </div>

            <flux:error name="trackId" />

            <div class="flex justify-end">
                <flux:button icon="x-mark"
                    type="button"
                    variant="ghost"
                    wire:click="close"
                    data-test="related-track-close"
                >{{ __('Close') }}</flux:button>
            </div>
        </div>
    @endif
</flux:modal>
