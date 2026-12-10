@props([
    /**
     * The playlist (or album -- it is the same row).
     */
    'playlist' => null,

    /**
     * The address of the playlist's page.
     */
    'url' => '',

    /**
     * The address of the editor -- null when the viewer may not
     * edit the playlist.
     */
    'editUrl' => null,

    /**
     * "playlist" or "album".
     */
    'noun' => 'playlist',

    /**
     * The prefix of the data-test markers.
     */
    'testPrefix' => 'profile-playlist',
])

{{-- One row of the profile's "Playlists" / "Albums" tab.

     The row shows the COVER (the playlist's banner), the title and
     the meta line, and it carries the two row actions: "Copy link"
     (client side, through the shared `window.copyToClipboard()`
     helper -- the delegated listener in `resources/js/app.js` does
     the copy) and "Edit" (the owner only -- the editor lives on
     the playlist's own page).

     The link to the page wraps the cover and the title; the
     actions sit NEXT to it, because a button inside a link is not
     valid HTML. --}}
<li
    class="flex items-center gap-3 rounded-md border border-zinc-200 p-3 hover:bg-zinc-50 dark:border-zinc-700 dark:hover:bg-zinc-800"
    data-test="{{ $testPrefix }}-row"
>
    <a
        href="{{ $url }}"
        wire:navigate
        class="flex min-w-0 flex-1 items-center gap-3"
    >
        @if ($playlist->banner_path)
            <img
                src="{{ \App\Support\StorageUrl::public($playlist->banner_path, $playlist->updated_at?->timestamp) }}"
                alt=""
                class="h-12 w-12 shrink-0 rounded-md object-cover"
                data-test="{{ $testPrefix }}-cover"
            />
        @else
            <span
                class="flex h-12 w-12 shrink-0 items-center justify-center rounded-md bg-zinc-100 text-xs font-medium uppercase text-zinc-500 dark:bg-zinc-800 dark:text-zinc-400"
                data-test="{{ $testPrefix }}-cover-placeholder"
            >
                {{ \Illuminate\Support\Str::substr($playlist->title, 0, 2) }}
            </span>
        @endif

        <div class="min-w-0 flex-1">
            <p class="truncate font-medium" data-test="{{ $testPrefix }}-title">{{ $playlist->title }}</p>

            @if ($noun === 'album')
                <p class="mt-0.5 truncate text-xs text-zinc-500 dark:text-zinc-400">
                    @if ($playlist->release_date)
                        <span data-test="{{ $testPrefix }}-release-date">{{ $playlist->release_date->format('Y') }}</span>
                        ·
                    @endif
                    {{ trans_choice(':count track|:count tracks', $playlist->tracks_count) }}
                </p>
            @else
                <p class="mt-0.5 truncate text-xs text-zinc-500 dark:text-zinc-400">
                    @if ($playlist->description)
                        <span class="truncate">{{ $playlist->description }}</span>
                    @endif
                    {{ trans_choice(':count track|:count tracks', $playlist->tracks_count) }}
                </p>
            @endif
        </div>
    </a>

    <div class="flex shrink-0 items-center gap-1">
        {{-- Copy link. Client side only -- the browser is the only
             one that can write to the clipboard. The delegated
             listener in `resources/js/app.js` does the copy (the
             CSP-safe Alpine build cannot call a global from an
             attribute). --}}
        <button
            type="button"
            data-copy-text="{{ $url }}"
            data-copy-message="{{ __(':Noun link copied to the clipboard.', ['noun' => \Illuminate\Support\Str::ucfirst($noun)]) }}"
            class="inline-flex h-8 w-8 items-center justify-center rounded text-zinc-600 transition hover:bg-zinc-100 hover:text-zinc-900 dark:text-zinc-400 dark:hover:bg-zinc-700 dark:hover:text-zinc-100"
            aria-label="{{ __('Copy the link to this :noun', ['noun' => $noun]) }}"
            title="{{ __('Copy link') }}"
            data-test="{{ $testPrefix }}-copy-link"
        >
            <flux:icon.link class="h-4 w-4" />
        </button>

        @if ($editUrl)
            <a
                href="{{ $editUrl }}"
                wire:navigate
                class="inline-flex h-8 w-8 items-center justify-center rounded text-zinc-600 transition hover:bg-zinc-100 hover:text-zinc-900 dark:text-zinc-400 dark:hover:bg-zinc-700 dark:hover:text-zinc-100"
                aria-label="{{ __('Edit this :noun', ['noun' => $noun]) }}"
                title="{{ __('Edit') }}"
                data-test="{{ $testPrefix }}-edit"
            >
                <flux:icon.pencil-square class="h-4 w-4" />
            </a>
        @endif
    </div>
</li>
