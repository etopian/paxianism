@props([
    'track',
    'showUploader' => true,
    'size' => 'md', // sm | md
])

@php
    $sizeClasses = match ($size) {
        'sm' => 'h-12 w-12',
        default => 'h-16 w-16',
    };
@endphp

<div
    wire:key="track-card-{{ $track->id }}"
    class="group flex items-center gap-3 rounded-md p-2 transition hover:bg-zinc-50 dark:hover:bg-zinc-800/50"
    data-test="track-card"
    data-track-id="{{ $track->id }}"
>
    @if ($track->cover_image_path)
        <img
            src="{{ $track->coverThumbUrl() }}"
            alt="{{ $track->title }}"
            class="{{ $sizeClasses }} shrink-0 rounded object-cover"
            loading="lazy"
        />
    @else
        <div class="{{ $sizeClasses }} flex shrink-0 items-center justify-center rounded bg-zinc-200 text-zinc-500 dark:bg-zinc-800 dark:text-zinc-400">
            <flux:icon.musical-note class="h-6 w-6" />
        </div>
    @endif

    <div class="min-w-0 flex-1">
        <a
            href="{{ route('tracks.show', ['persona' => $track->persona->slug, 'track' => $track->slug]) }}"
            wire:navigate
            class="truncate text-sm font-medium text-zinc-900 hover:underline dark:text-zinc-100"
        >
            {{ $track->title }}
        </a>
        @if ($showUploader)
            <p class="truncate text-xs text-zinc-500 dark:text-zinc-400">
                <a
                    href="{{ route('persona.show', ['persona' => $track->persona->slug]) }}"
                    wire:navigate
                    class="hover:underline"
                >
                    {{ $track->persona->name }}
                </a>
            </p>
        @endif
    </div>

    <div class="flex shrink-0 items-center gap-2 text-xs text-zinc-500 dark:text-zinc-400">
        <span class="inline-flex items-center gap-0.5" title="{{ __('Likes') }}">
            <span class="text-rose-500">♥</span>
            <span class="tabular-nums">{{ $track->likes_count }}</span>
        </span>
        <span class="inline-flex items-center gap-0.5 tabular-nums" title="{{ __('Plays') }}">
            <flux:icon.play class="h-3 w-3" />
            <span>{{ $track->plays_count }}</span>
        </span>

        <button
            type="button"
            x-on:click="$dispatch('track-queued', {
                id: @js($track->id),
            })"
            class="inline-flex h-7 w-7 items-center justify-center rounded-full text-zinc-500 opacity-0 transition group-hover:opacity-100 focus:opacity-100 hover:bg-zinc-200 hover:text-zinc-900 dark:text-zinc-400 dark:hover:bg-zinc-700 dark:hover:text-zinc-100"
            aria-label="{{ __('Add :title to queue', ['title' => $track->title]) }}"
            title="{{ __('Add to queue') }}"
            data-test="track-card-add-to-queue"
        >
            <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="currentColor">
                <path d="M14 10H3v2h11v-2zm0-4H3v2h11V6zm4 8v-4h-2v4h-4v2h4v4h2v-4h4v-2h-4z"/>
            </svg>
        </button>

        <button
            type="button"
            x-on:click="$dispatch('track-selected', {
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
            class="inline-flex h-7 w-7 items-center justify-center rounded-full bg-zinc-900 text-white opacity-0 transition group-hover:opacity-100 focus:opacity-100 dark:bg-white dark:text-zinc-900"
            :aria-label="$store.playerPosition.loadingTrackId === @js($track->id) ? @js(__('Loading track')) : @js(__('Play track'))"
            aria-label="{{ __('Play track') }}"
            :title="$store.playerPosition.loadingTrackId === @js($track->id) ? @js(__('Loading')) : @js(__('Play'))"
            title="{{ __('Play') }}"
            data-test="track-card-play"
        >
            <template x-if="$store.playerPosition.loadingTrackId === @js($track->id)">
                <svg class="h-3 w-3 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3"></circle>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v3a5 5 0 00-5 5H4z"></path>
                </svg>
            </template>
            <template x-if="! ($store.playerPosition.loadingTrackId === @js($track->id))">
                <svg class="h-3 w-3" viewBox="0 0 24 24" fill="currentColor">
                    <path d="M8 5v14l11-7z"/>
                </svg>
            </template>
        </button>
    </div>
</div>