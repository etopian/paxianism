{{-- Modal: add a track to one of the user's playlists.

     Mounted at the bottom of `layouts/app/header.blade.php` and
     `layouts/landing.blade.php` as a top-level
     `<livewire:playlists.add-track-modal />`, so the "Add to
     playlist" item in the kebab menu of ANY track card can open
     it from anywhere.

     The opener dispatches a `show-track-playlist` window event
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

     The modal shows the track, the playlists of the ACTIVE
     persona and a field that creates a new playlist and puts the
     track straight into it. --}}

<flux:modal
    wire:model="open"
    focusable
    class="max-w-lg"
    x-on:show-track-playlist.window="$wire.openForTrack($event.detail.id)"
    data-test="add-track-to-playlist-modal"
>
    @if ($trackId !== null)
        <div class="space-y-5">
            <div>
                <flux:heading size="lg">{{ __('Add to a playlist') }}</flux:heading>
                <flux:subheading>{{ __('Save this track in one of your playlists.') }}</flux:subheading>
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
                    <p class="truncate text-sm font-medium" data-test="add-track-to-playlist-track-title">
                        {{ $trackTitle ?? __('Untitled track') }}
                    </p>
                    @if ($trackArtist !== null)
                        <p class="truncate text-xs text-zinc-500 dark:text-zinc-400">
                            {{ $trackArtist }}
                        </p>
                    @endif
                </div>
            </div>

            {{-- The playlists of the active persona. An album is
                 a playlist row with a flag, so it is listed here
                 too -- but an album only holds its own persona's
                 tracks, and those rows say so.

                 The search narrows the list down: an account with
                 a hundred playlists cannot scroll through them
                 all. --}}
            <div class="space-y-2">
                @if ($hasPlaylists)
                    <label for="add-track-to-playlist-search" class="text-sm font-medium">
                        {{ __('Your playlists') }}
                    </label>
                    <input
                        id="add-track-to-playlist-search"
                        type="search"
                        wire:model.live.debounce.300ms="search"
                        placeholder="{{ __('Search your playlists') }}"
                        class="w-full rounded-md border border-zinc-200 bg-white px-3 py-2 text-sm text-zinc-700 placeholder-zinc-400 focus:border-rose-500 focus:ring-rose-500 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-200"
                        data-test="add-track-to-playlist-search"
                    />
                @endif

                @if (count($playlists) > 0)
                    <ul
                        class="max-h-64 divide-y divide-zinc-100 overflow-y-auto rounded-md border border-zinc-200 dark:divide-zinc-800 dark:border-zinc-700"
                        data-test="add-track-to-playlist-list"
                    >
                        @foreach ($playlists as $playlist)
                            @php
                                $isAlbum = $playlist->isAlbum();
                                $added = in_array((int) $playlist->id, $addedPlaylistIds, true);
                            @endphp
                            <li
                                class="flex items-center gap-3 px-3 py-2"
                                data-test="add-track-to-playlist-row"
                            >
                                @if ($playlist->banner_path)
                                    <img
                                        src="{{ \App\Support\StorageUrl::public($playlist->banner_path, $playlist->updated_at?->timestamp) }}"
                                        alt=""
                                        class="h-10 w-10 shrink-0 rounded-md object-cover"
                                        data-test="add-track-to-playlist-cover"
                                    />
                                @else
                                    {{-- The icon is chosen with an
                                         `@if` and NOT with a dynamic
                                         component name
                                         (`<flux:icon.{{ $name }}>`):
                                         a dynamic Flux component name
                                         resolves to ITSELF and
                                         recurses forever (Xdebug
                                         catches it as an infinite
                                         loop). --}}
                                    <span
                                        class="flex h-10 w-10 shrink-0 items-center justify-center rounded-md bg-zinc-100 text-zinc-500 dark:bg-zinc-800 dark:text-zinc-400"
                                        data-test="add-track-to-playlist-cover-placeholder"
                                    >
                                        @if ($isAlbum)
                                            <flux:icon.rectangle-stack class="h-4 w-4" />
                                        @else
                                            <flux:icon.musical-note class="h-4 w-4" />
                                        @endif
                                    </span>
                                @endif
                                <div class="min-w-0 flex-1">
                                    <p class="truncate text-sm font-medium" data-test="add-track-to-playlist-title">
                                        {{ $playlist->title }}
                                    </p>
                                    <p class="truncate text-xs text-zinc-500 dark:text-zinc-400">
                                        @if ($isAlbum)
                                            {{ __('Album · :count tracks', ['count' => (int) $playlist->tracks_count]) }}
                                        @else
                                            {{ __('Playlist · :count tracks', ['count' => (int) $playlist->tracks_count]) }}
                                        @endif
                                    </p>
                                </div>
                                @if ($added)
                                    <span
                                        class="inline-flex shrink-0 items-center gap-1 rounded-md bg-rose-50 px-2 py-1 text-xs font-medium text-rose-600 dark:bg-rose-950/40 dark:text-rose-400"
                                        data-test="add-track-to-playlist-added"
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
                                        wire:click="addToPlaylist({{ (int) $playlist->id }})"
                                        wire:loading.attr="disabled"
                                        wire:target="addToPlaylist"
                                        data-test="add-track-to-playlist-add"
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
                        data-test="add-track-to-playlist-empty"
                    >
                        @if ($hasPlaylists)
                            {{ __('No playlist matches your search.') }}
                        @else
                            {{ __('You have no playlists yet. Name your first one below and the track goes straight into it.') }}
                        @endif
                    </p>
                @endif
            </div>

            {{-- Create a playlist and add the track to it in one
                 go --}}
            <div class="space-y-2 border-t border-zinc-200 pt-4 dark:border-zinc-700">
                <label for="add-track-to-playlist-new" class="text-sm font-medium">
                    {{ __('New playlist') }}
                </label>
                <div class="flex items-center gap-2">
                    <input
                        id="add-track-to-playlist-new"
                        type="text"
                        wire:model="newPlaylistTitle"
                        placeholder="{{ __('Name of the new playlist') }}"
                        maxlength="255"
                        class="min-w-0 flex-1 rounded-md border border-zinc-200 bg-white px-3 py-2 text-sm text-zinc-700 placeholder-zinc-400 focus:border-rose-500 focus:ring-rose-500 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-200"
                        data-test="add-track-to-playlist-new-title"
                    />
                    <flux:button
                        type="button"
                        icon="plus"
                        variant="primary"
                        class="shrink-0 whitespace-nowrap"
                        wire:click="createPlaylistAndAdd"
                        wire:loading.attr="disabled"
                        wire:target="createPlaylistAndAdd"
                        data-test="add-track-to-playlist-create"
                    >
                        {{ __('Create') }}
                    </flux:button>
                </div>
                <flux:error name="newPlaylistTitle" />
                <flux:error name="playlistId" />
            </div>

            <div class="flex justify-end">
                <flux:button icon="x-mark"
                    type="button"
                    variant="ghost"
                    wire:click="close"
                    data-test="add-track-to-playlist-close"
                >{{ __('Close') }}</flux:button>
            </div>
        </div>
    @endif
</flux:modal>
