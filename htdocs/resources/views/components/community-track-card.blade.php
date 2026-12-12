{{-- Inline music card for a community post that
     pins a track. Rendered inside
     `community-post.blade.php` (the feed)
     and `communities/posts/show.blade.php`
     (the post page) when the post has a
     `pinned_track_id`.

     The card is intentionally compact
     (single row, cover + title + artist
     on the left, a small play button
     + duration on the right) so it
     fits in a feed card without
     dominating the post's content. The
     card links to the canonical track
     page; clicking the play button
     dispatches the same `track-selected`
     window event the regular track
     cards use, so the global player
     picks it up without the page
     navigating.

     If the track has a description, a
     second row is rendered below the
     meta row: a line-clamped 2-line
     block of plain-text (whitespace
     preserved) that gives the reader
     a teaser of what the track is
     about. The clamp keeps the card
     compact on the feed; the full
     description lives on the track
     page (linked from the title).

     Props:
       - $track -- the pinned Track model
                   (eager-loaded via the
                   post's `pinnedTrack()`
                   relation) --}}

@props([
    'track',
])

@php
    /** @var \App\Models\Track $track */
@endphp

<div
    class="rounded-md border border-zinc-200 bg-zinc-50 p-3 dark:border-zinc-700 dark:bg-zinc-800/50"
    data-test="community-track-card"
    data-track-id="{{ $track->id }}"
    x-data="communityTrackCard({ trackId: @js($track->id) })"
>
    <div class="flex items-center gap-3">
        @if ($track->cover_image_path)
            <img
                src="{{ $track->coverThumbUrl() }}"
                alt="{{ $track->title }}"
                class="h-12 w-12 shrink-0 rounded object-cover"
                loading="lazy"
            />
        @else
            <div class="flex h-12 w-12 shrink-0 items-center justify-center rounded bg-zinc-200 dark:bg-zinc-700">
                <flux:icon.musical-note class="h-5 w-5 text-zinc-500 dark:text-zinc-400" />
            </div>
        @endif

        <div class="min-w-0 flex-1">
            <a
                href="{{ route('tracks.show', ['persona' => $track->persona->slug, 'track' => $track->slug]) }}"
                wire:navigate
                class="block truncate text-sm font-medium hover:underline"
                data-test="community-track-card-title"
            >
                {{ $track->title }}
            </a>
            <p class="truncate text-xs text-zinc-500 dark:text-zinc-400">
                <a
                    href="{{ route('persona.show', ['persona' => $track->persona->slug]) }}"
                    wire:navigate
                    class="hover:underline"
                    data-test="community-track-card-artist"
                >{{ $track->persona->name }}</a>
                @if ($track->duration_ms)
                    <span aria-hidden="true"> · </span>
                    <span class="tabular-nums" data-test="community-track-card-duration">
                        @php
                            $totalSeconds = (int) round($track->duration_ms / 1000);
                            $minutes = (int) floor($totalSeconds / 60);
                            $seconds = $totalSeconds % 60;
                        @endphp
                        {{ $minutes }}:{{ str_pad((string) $seconds, 2, '0', STR_PAD_LEFT) }}
                    </span>
                @endif
            </p>
        </div>

        <button
            type="button"
            x-on:click="onPlayClick({
                id: @js($track->id),
                slug: @js($track->slug),
                title: @js($track->title),
                artist: @js($track->persona->name),
                duration_ms: @js($track->duration_ms),
                cover_url: @js($track->coverThumbUrl()),
                stream_key: @js($track->stream_key),
audio_file_url: @js($track->audioFileUrl()),
                is_public: @js($track->is_public),
            })"
            class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-zinc-900 text-white hover:bg-zinc-700 dark:bg-white dark:text-zinc-900 dark:hover:bg-zinc-200"
            :aria-label="isLoading ? @js(__('Loading :title', ['title' => $track->title])) : (showPauseIcon ? @js(__('Pause :title', ['title' => $track->title])) : @js(__('Play :title', ['title' => $track->title])))"
            :aria-pressed="showPauseIcon ? 'true' : 'false'"
            aria-label="{{ __('Play :title', ['title' => $track->title]) }}"
            :title="isLoading ? @js(__('Loading')) : (showPauseIcon ? @js(__('Pause')) : @js(__('Play')))"
            data-test="community-track-card-play"
        >
            {{-- The button shows ONE icon at a
                 time: the play triangle when the
                 card's track is not the global
                 player's current track (or the
                 global player is paused), the
                 pause bars when it IS the current
                 track AND the global player is
                 actively playing. Mirrors the
                 SoundCloud track card's play
                 button. --}}
            <template x-if="isLoading">
                <svg class="h-4 w-4 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3"></circle>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v3a5 5 0 00-5 5H4z"></path>
                </svg>
            </template>
            <template x-if="! isLoading && ! showPauseIcon">
                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                    <path d="M8 5v14l11-7z"/>
                </svg>
            </template>
            <template x-if="! isLoading && showPauseIcon">
                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                    <path d="M6 5h4v14H6zm8 0h4v14h-4z"/>
                </svg>
            </template>
        </button>
    </div>

    {{-- Description teaser. Only rendered
         when the track has a non-empty
         description. The line-clamp
         keeps the card compact on the
         feed (max 2 lines, then
         ellipsis); whitespace is
         preserved so a short paragraph
         with newlines still reads
         correctly. The data-test marker
         is stable for the regression
         tests in
         tests/Feature/Community/
         CommunityTrackCardTest.php. --}}
    @if (! empty($track->description))
        <p
            class="mt-2 line-clamp-2 whitespace-pre-line break-words text-xs text-zinc-600 dark:text-zinc-300"
            data-test="community-track-card-description"
        >{{ $track->description }}</p>
    @endif
</div>
