@props([
    /**
     * The album (a `playlists` row with the `is_album` flag).
     */
    'album',

    /**
     * The address of the album's page. Built from the album when it
     * is not passed.
     */
    'url' => null,

    /**
     * The prefix of the data-test markers.
     */
    'testPrefix' => 'trending-album',

    /**
     * Let the tile fill its cell instead of keeping the fixed width
     * of the scrolling row. The explore page renders a GRID, so it
     * passes `fluid`.
     */
    'fluid' => false,
])

@php
    $url ??= route('albums.show', [
        'persona' => $album->persona->slug,
        'playlist' => $album->slug,
    ]);

    // The tracks the play button queues: the PUBLIC ones, in the
    // album's order. The relation carries `Track`'s global scopes
    // (`processed`, `persona_not_blocked`), so a track that is
    // still being processed -- or that belongs to a blocked
    // persona -- never lands in the payload.
    //
    // The server re-checks the visibility anyway
    // (`GlobalPlayer::playTracksAsQueue()`), so the payload is only
    // a hint; it is what makes the button do nothing for an album
    // without a playable track (the button is not rendered then).
    $ids = ($album->relationLoaded('tracks')
        ? $album->tracks->where('is_public', true)->pluck('id')
        : $album->tracks()->where('is_public', true)->pluck('tracks.id'))
        ->map(fn ($id): int => (int) $id)
        ->values()
        ->all();
@endphp

{{-- One tile of the "Hear what's trending" row.

     A SQUARE cover (the album's own artwork), the title and the
     artist underneath, and a play button that REPLACES the queue
     with the album's tracks and starts the first one.

     The play button is a SIBLING of the cover link (a button
     inside a link is not valid HTML) and it only covers its own
     circle, so the cover still opens the album page.

     The payload travels as a JSON STRING: the CSP-safe build of
     Alpine has no `JSON` global, so `@js($array)` (which compiles
     to `JSON.parse(...)`) would throw and kill the whole scope.

     The root is a DIV (not a `<li>`): the front page wraps every
     tile in a `<flux:carousel.item>` (a `<li>` of the carousel's
     viewport), and the explore page sits the tiles in a plain
     grid div. --}}
<div
    class="@if ($fluid) w-full @else w-40 shrink-0 sm:w-44 @endif"
    data-test="{{ $testPrefix }}-tile"
>
    <div
        class="group relative"
        x-data="trendingAlbumTile({ idsJson: @js(json_encode($ids)) })"
    >
        <a
            href="{{ $url }}"
            wire:navigate
            class="block aspect-square overflow-hidden rounded-md bg-zinc-200 dark:bg-zinc-800"
            data-test="{{ $testPrefix }}-cover"
        >
            @if ($album->banner_path)
                <img
                    src="{{ \App\Support\StorageUrl::public($album->banner_path, $album->updated_at?->getTimestamp()) }}"
                    alt="{{ $album->title }}"
                    class="h-full w-full object-cover"
                />
            @else
                <span class="flex h-full w-full items-center justify-center text-zinc-400">
                    <flux:icon.rectangle-stack class="h-8 w-8" />
                </span>
            @endif
        </a>

        @if ($ids !== [])
            {{-- The dimming layer: decorative, and it must not eat
                 the click that belongs to the cover link. --}}
            <span
                class="pointer-events-none absolute inset-0 rounded-md bg-black/40 opacity-0 transition group-hover:opacity-100"
                aria-hidden="true"
            ></span>

            {{-- The play button. It is always visible on a touch
                 screen (there is no hover there) and revealed on
                 hover from `sm` up. --}}
            <button
                type="button"
                x-on:click="play()"
                class="absolute left-1/2 top-1/2 flex h-12 w-12 -translate-x-1/2 -translate-y-1/2 items-center justify-center rounded-full bg-rose-500 text-white shadow-lg transition hover:bg-rose-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-rose-500 focus-visible:ring-offset-2 sm:opacity-0 sm:group-hover:opacity-100 sm:focus:opacity-100"
                title="{{ __('Play') }}"
                aria-label="{{ __('Play :title', ['title' => $album->title]) }}"
                data-test="{{ $testPrefix }}-play"
            >
                <flux:icon.play class="h-6 w-6" />
            </button>
        @endif
    </div>

    <a
        href="{{ $url }}"
        wire:navigate
        class="mt-2 block truncate text-sm font-medium text-zinc-900 hover:underline dark:text-zinc-100"
        data-test="{{ $testPrefix }}-title"
    >{{ $album->title }}</a>

    <a
        href="{{ route('persona.show', ['persona' => $album->persona->slug]) }}"
        wire:navigate
        class="block truncate text-xs text-zinc-500 hover:underline dark:text-zinc-400"
        data-test="{{ $testPrefix }}-artist"
    >{{ $album->persona->name }}</a>
</div>
