{{-- A compact, SoundCloud-style row for a track inside a playlist.

     SoundCloud renders a playlist as a numbered LIST of thin rows
     (artwork + play overlay, position, "uploader · title", play
     count, actions) instead of the big cards used in a feed. This
     component is that row.

     Props:
       - track     : the Track (with its user loaded)
       - position  : the 1-based position in the playlist
       - isOwner   : the viewer owns the playlist (the row then
                     gets the "remove from playlist" action)
       - liked     : the viewer already liked the track
       - reposted  : the viewer already reposted the track

     The play button dispatches the same `track-selected` window
     event the track cards use, so the global player picks it up
     and the track becomes the "now playing" item of the queue. --}}

@php
    $trackUrl = route('tracks.show', [
        'persona' => $track->persona->slug,
        'track' => $track->slug,
    ]);
@endphp

<li
    class="group flex items-center gap-3 border-b border-zinc-100 px-2 py-2 transition hover:bg-zinc-50 dark:border-zinc-800 dark:hover:bg-zinc-800/50"
    data-test="playlist-track-row"
>
    {{-- Artwork with the play overlay --}}
    <div class="relative h-12 w-12 shrink-0 overflow-hidden rounded bg-zinc-200 dark:bg-zinc-800">
        @if ($track->cover_image_path)
            <img
                src="{{ $track->coverThumbUrl() }}"
                alt="{{ $track->title }}"
                class="h-full w-full object-cover"
            >
        @else
            <span class="flex h-full w-full items-center justify-center text-zinc-400">
                <flux:icon.musical-note class="h-5 w-5" />
            </span>
        @endif

        <button
            type="button"
            x-on:click="$dispatch('track-selected', {
                id: @js($track->id),
                slug: @js($track->slug),
                title: @js($track->title),
                artist: @js($track->persona->name ?? ''),
                duration_ms: @js($track->duration_ms),
                cover_url: @js($track->coverThumbUrl()),
                stream_key: @js($track->stream_key),
audio_file_url: @js($track->audioFileUrl()),
                is_public: @js($track->is_public),
            })"
            class="absolute inset-0 flex items-center justify-center bg-black/40 opacity-0 transition group-hover:opacity-100 focus:opacity-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-rose-500"
            :aria-label="$store.playerPosition.loadingTrackId === @js($track->id) ? @js(__('Loading :title', ['title' => $track->title])) : @js(__('Play :title', ['title' => $track->title]))"
            aria-label="{{ __('Play :title', ['title' => $track->title]) }}"
            :title="$store.playerPosition.loadingTrackId === @js($track->id) ? @js(__('Loading')) : @js(__('Play'))"
            title="{{ __('Play') }}"
            data-test="playlist-track-row-play"
        >
            <span class="flex h-8 w-8 items-center justify-center rounded-full bg-white text-zinc-900 shadow">
                <template x-if="$store.playerPosition.loadingTrackId === @js($track->id)">
                    <svg class="h-4 w-4 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v3a5 5 0 00-5 5H4z"></path>
                    </svg>
                </template>
                <template x-if="! ($store.playerPosition.loadingTrackId === @js($track->id))">
                    <svg class="ml-0.5 h-4 w-4" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                        <path d="M8 5.14v13.72a1 1 0 0 0 1.52.86l11.14-6.86a1 1 0 0 0 0-1.72L9.52 4.28A1 1 0 0 0 8 5.14Z" />
                    </svg>
                </template>
            </span>
        </button>
    </div>

    {{-- The position --}}
    @if ($position !== null)
        <span class="w-6 shrink-0 text-right text-xs tabular-nums text-zinc-400" data-test="playlist-track-row-position">
            {{ $position }}
        </span>
    @endif

    {{-- Uploader · title --}}
    <div class="min-w-0 flex-1 truncate text-sm">
        <a
            href="{{ route('persona.show', ['persona' => $track->persona->slug]) }}"
            wire:navigate
            class="text-zinc-500 hover:text-zinc-900 hover:underline dark:text-zinc-400 dark:hover:text-zinc-100"
            data-test="playlist-track-row-uploader"
        >{{ $track->persona->name ?? __('Unknown') }}</a>
        <span class="px-1 text-zinc-300 dark:text-zinc-600" aria-hidden="true">·</span>
        <a
            href="{{ $trackUrl }}"
            wire:navigate
            class="font-medium text-zinc-900 hover:underline dark:text-zinc-100"
            data-test="playlist-track-row-title"
        >{{ $track->title }}</a>
    </div>

    {{-- The play count --}}
    <span class="hidden shrink-0 items-center gap-1 text-xs tabular-nums text-zinc-500 sm:flex dark:text-zinc-400" title="{{ __('Plays') }}">
        <svg class="h-3 w-3" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true"><path d="M12.32 7.58a.5.5 0 0 1 0 .85l-6.56 4.1A.5.5 0 0 1 5 12.1V3.9a.5.5 0 0 1 .77-.42l6.55 4.1Z"/></svg>
        <span class="sr-only">{{ __('Plays') }}</span>
        <span>{{ $track->plays_count }}</span>
    </span>

    {{-- The actions --}}
    <div class="flex shrink-0 items-center gap-0.5">
        {{-- Like --}}
        <button
            type="button"
            @if (auth()->id() === null)
                {{-- A guest gets the "sign in to continue" modal
                     instead of a like that does nothing. --}}
                data-auth-required="like"
            @else
                wire:click="toggleLike({{ $track->id }})"
            @endif
            @click.stop
            @class([
                'inline-flex h-7 w-7 items-center justify-center rounded transition',
                'text-rose-600 hover:bg-rose-50 dark:text-rose-400 dark:hover:bg-rose-950/40' => $liked,
                'text-zinc-500 hover:bg-zinc-100 hover:text-zinc-900 dark:text-zinc-400 dark:hover:bg-zinc-700 dark:hover:text-zinc-100' => ! $liked,
            ])
            @if (auth()->id() === null) aria-disabled="true" @endif
            aria-label="{{ __('Like :title', ['title' => $track->title]) }}"
            title="{{ __('Like') }}"
            data-test="playlist-track-row-like"
        >
            @if ($liked)
                <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 21.35l-1.45-1.32C5.4 15.36 2 12.28 2 8.5 2 5.42 4.42 3 7.5 3c1.74 0 3.41.81 4.5 2.09C13.09 3.81 14.76 3 16.5 3 19.58 3 22 5.42 22 8.5c0 3.78-3.4 6.86-8.55 11.54L12 21.35z"/></svg>
            @else
                <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true"><path d="M12 21.35l-1.45-1.32C5.4 15.36 2 12.28 2 8.5 2 5.42 4.42 3 7.5 3c1.74 0 3.41.81 4.5 2.09C13.09 3.81 14.76 3 16.5 3 19.58 3 22 5.42 22 8.5c0 3.78-3.4 6.86-8.55 11.54L12 21.35z"/></svg>
            @endif
        </button>

        {{-- Repost --}}
        <button
            type="button"
            @if (auth()->id() === null)
                {{-- A guest gets the "sign in to continue" modal
                     instead of a repost that does nothing. --}}
                data-auth-required="repost"
            @else
                wire:click="toggleRepost({{ $track->id }})"
            @endif
            @click.stop
            @if (\App\Support\ActingPersona::id() === (int) $track->persona_id) disabled @endif
            @class([
                'inline-flex h-7 w-7 items-center justify-center rounded transition',
                'text-emerald-600 hover:bg-emerald-50 dark:text-emerald-400 dark:hover:bg-emerald-950/40' => $reposted,
                'text-zinc-500 hover:bg-zinc-100 hover:text-zinc-900 dark:text-zinc-400 dark:hover:bg-zinc-700 dark:hover:text-zinc-100' => ! $reposted,
            ])
            @if (auth()->id() === null || \App\Support\ActingPersona::id() === (int) $track->persona_id) aria-disabled="true" @endif
            aria-label="{{ __('Repost :title', ['title' => $track->title]) }}"
            title="{{ __('Repost') }}"
            data-test="playlist-track-row-repost"
        >
            <svg class="h-3.5 w-3.5" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true"><path d="M7.08 5.72L4.05 2.69 1.02 5.72l1.06 1.06 1.22-1.22V9.75c0 1.52 1.23 2.75 2.75 2.75h2v-1.5h-2c-.69 0-1.25-.56-1.25-1.25V5.56l1.22 1.22L7.08 5.72ZM11.95 13.31 8.92 10.28l1.06-1.06 1.22 1.22V5.75c0-.69-.56-1.25-1.25-1.25h-2V3h2c1.52 0 2.75 1.23 2.75 2.75v4.69l1.22-1.22 1.06 1.06-3.03 3.03Z"/></svg>
        </button>

        {{-- Share --}}
        <button
            type="button"
            x-on:click="$dispatch('show-track-share', { id: @js($track->id) })"
            @click.stop
            class="inline-flex h-7 w-7 items-center justify-center rounded text-zinc-500 transition hover:bg-zinc-100 hover:text-zinc-900 dark:text-zinc-400 dark:hover:bg-zinc-700 dark:hover:text-zinc-100"
            aria-label="{{ __('Share :title', ['title' => $track->title]) }}"
            title="{{ __('Share') }}"
            data-test="playlist-track-row-share"
        >
            <x-share-nodes-icon class="h-3.5 w-3.5" />
        </button>

        {{-- Copy link. Hidden on the smallest screens so the
             track title keeps its room (SoundCloud hides it
             there too).

             The delegated listener in `resources/js/app.js` does
             the copy (the CSP-safe Alpine build cannot call a
             global from an attribute). --}}
        <button
            type="button"
            data-copy-text="{{ $trackUrl }}"
            data-copy-message="{{ __('Track link copied to the clipboard.') }}"
            @click.stop
            class="hidden h-7 w-7 items-center justify-center rounded text-zinc-500 transition hover:bg-zinc-100 hover:text-zinc-900 sm:inline-flex dark:text-zinc-400 dark:hover:bg-zinc-700 dark:hover:text-zinc-100"
            aria-label="{{ __('Copy link to :title', ['title' => $track->title]) }}"
            title="{{ __('Copy link') }}"
            data-test="playlist-track-row-copy-link"
        >
            <svg class="h-3.5 w-3.5" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true"><path d="M1 3.75A2.75 2.75 0 0 1 3.75 1h5.5a2.75 2.75 0 0 1 2.45 1.5H3.75c-.69 0-1.25.56-1.25 1.25v7.95A2.75 2.75 0 0 1 1 9.25v-5.5z"/><path d="M6.75 4A2.75 2.75 0 0 0 4 6.75v5.5A2.75 2.75 0 0 0 6.75 15h5.5A2.75 2.75 0 0 0 15 12.25v-5.5A2.75 2.75 0 0 0 12.25 4h-5.5zM5.5 6.75c0-.69.56-1.25 1.25-1.25h5.5c.69 0 1.25.56 1.25 1.25v5.5c0 .69-.56 1.25-1.25 1.25h-5.5c-.69 0-1.25-.56-1.25-1.25v-5.5z"/></svg>
        </button>

        {{-- Remove from the playlist (owner only) --}}
        @if ($isOwner)
            <button
                type="button"
                wire:click="removeTrack({{ $track->id }})"
                wire:confirm="{{ __('Remove this track from the playlist?') }}"
                @click.stop
                class="inline-flex h-7 w-7 items-center justify-center rounded text-zinc-500 transition hover:bg-rose-50 hover:text-rose-600 dark:text-zinc-400 dark:hover:bg-rose-950/40 dark:hover:text-rose-400"
                aria-label="{{ __('Remove from playlist') }}"
                title="{{ __('Remove from playlist') }}"
                data-test="playlist-remove-track"
            >
                <svg class="h-3.5 w-3.5" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true"><path d="M5.75 11.25V7.25H7.25V11.25H5.75Z"/><path d="M8.75 7.25V11.25H10.25V7.25H8.75Z"/><path d="M11.2388 3.5H14.5V5H13.25V12.25C13.25 13.7688 12.0188 15 10.5 15H5.5C3.98122 15 2.75 13.7688 2.75 12.25V5H1.5V3.5H4.76121C4.88752 2.09837 6.06549 1 7.5 1H8.5C9.93451 1 11.1125 2.09838 11.2388 3.5ZM4.25 5V12.25C4.25 12.9404 4.80964 13.5 5.5 13.5H10.5C11.1904 13.5 11.75 12.9404 11.75 12.25V5H4.25Z"/></svg>
            </button>
        @endif
    </div>
</li>
