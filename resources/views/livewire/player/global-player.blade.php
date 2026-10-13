<div
    x-data="globalPlayer({ queue: @js($initialQueue ?? []) })"
    x-init="init()"
    @track-selected.window="playTrack($event.detail)"
    @track-resumed.window="resume()"
    class="fixed inset-x-0 bottom-0 z-40"
>
    <template x-if="currentTrack">
        <div
            class="pointer-events-auto w-full border-t border-zinc-200 bg-white shadow-[0_-4px_12px_-4px_rgba(0,0,0,0.08)] dark:border-zinc-700 dark:bg-zinc-900"
            data-test="global-player"
            role="region"
            aria-label="Audio player"
            tabindex="0"
            @keydown.space.prevent="togglePlay"
            @keydown.k.prevent="togglePlay"
            @keydown.arrow-left.prevent="seekBy(-5)"
            @keydown.arrow-right.prevent="seekBy(5)"
        >
            <div class="mx-auto flex h-12 max-w-7xl items-center gap-2 px-3">
                <button
                    type="button"
                    @click="togglePlay"
                    class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-zinc-900 text-white transition hover:bg-zinc-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-rose-500 dark:bg-white dark:text-zinc-900 dark:hover:bg-zinc-200"
                    :aria-label="isPlaying ? 'Pause' : 'Play'"
                    :aria-pressed="isPlaying ? 'true' : 'false'"
                    data-test="global-player-toggle"
                >
                    {{-- Single icon at a time. `<template
                         x-if>` adds / removes the SVG from
                         the DOM based on `isPlaying`, so
                         the source markup is honest
                         (one icon, not two with the
                         inactive one `display: none`)
                         and there's no first-paint flash
                         of the play icon before Alpine
                         hydrates and evaluates `x-show`.
                         The same pattern is used on the
                         SoundCloud track card's play
                         button. --}}
                    <template x-if="! isPlaying">
                        <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                            <path d="M8 5v14l11-7z"/>
                        </svg>
                    </template>
                    <template x-if="isPlaying">
                        <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                            <path d="M6 5h4v14H6zm8 0h4v14h-4z"/>
                        </svg>
                    </template>
                </button>

                <button
                    type="button"
                    @click="previous()"
                    :disabled="currentIndex <= 0 && ! wavesurfer"
                    class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full text-zinc-700 transition hover:bg-zinc-100 disabled:opacity-30 disabled:hover:bg-transparent dark:text-zinc-300 dark:hover:bg-zinc-800"
                    aria-label="Previous track"
                    data-test="global-player-previous"
                >
                    <svg class="h-3 w-3" viewBox="0 0 24 24" fill="currentColor">
                        <path d="M6 6h2v12H6zm3.5 6l8.5 6V6z"/>
                    </svg>
                </button>

                <button
                    type="button"
                    @click="next()"
                    :disabled="currentIndex < 0 || currentIndex >= queue.length - 1"
                    class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full text-zinc-700 transition hover:bg-zinc-100 disabled:opacity-30 disabled:hover:bg-transparent dark:text-zinc-300 dark:hover:bg-zinc-800"
                    aria-label="Next track"
                    data-test="global-player-next"
                >
                    <svg class="h-3 w-3" viewBox="0 0 24 24" fill="currentColor">
                        <path d="M6 18l8.5-6L6 6v12zM16 6h2v12h-2z"/>
                    </svg>
                </button>

                <div class="min-w-0 flex-1">
                    <div class="flex items-baseline gap-2 truncate">
                        <span class="truncate text-sm font-medium" x-text="currentTrack.title"></span>
                        <span class="truncate text-xs text-zinc-500 dark:text-zinc-400" x-text="currentTrack.artist"></span>
                    </div>

                    <div
                        x-ref="waveform"
                        class="hidden"
                        data-test="global-player-waveform"
                        aria-hidden="true"
                    ></div>

                    <div class="mt-0.5 flex items-center gap-2" data-test="global-player-progress">
                        <span class="shrink-0 text-xs tabular-nums text-zinc-500 dark:text-zinc-400" x-text="formatTime(position)" data-test="global-player-progress-position"></span>

                        <div
                            class="group relative h-1 flex-1 cursor-pointer overflow-visible rounded-full bg-zinc-300 dark:bg-zinc-600"
                            role="slider"
                            :aria-valuemin="0"
                            :aria-valuemax="duration || 0"
                            :aria-valuenow="position || 0"
                            :aria-valuetext="`${formatTime(position)} of ${formatTime(duration)}`"
                            aria-label="Seek"
                            @click="_seekFromClick($event)"
                            data-test="global-player-progress-bar"
                        >
                            <div
                                class="absolute inset-y-0 left-0 rounded-full bg-rose-500"
                                :style="`width: ${progressPercent}%`"
                                data-test="global-player-progress-fill"
                            ></div>
                            <div
                                class="pointer-events-none absolute top-1/2 h-3 w-3 -translate-x-1/2 -translate-y-1/2 rounded-full border-2 border-rose-500 bg-white shadow-sm transition-transform group-hover:scale-110 dark:bg-zinc-900"
                                :style="`left: ${progressPercent}%`"
                                data-test="global-player-progress-handle"
                            ></div>
                        </div>

                        <span class="shrink-0 text-xs tabular-nums text-zinc-500 dark:text-zinc-400" x-text="formatTime(duration)" data-test="global-player-progress-duration"></span>
                    </div>
                </div>

                <button
                    type="button"
                    @click="openQueue()"
                    class="relative flex h-6 shrink-0 items-center gap-1 rounded-md border border-zinc-200 px-2 text-xs font-medium text-zinc-700 transition hover:bg-zinc-50 dark:border-zinc-700 dark:text-zinc-300 dark:hover:bg-zinc-800"
                    aria-label="Open queue"
                    data-test="global-player-queue-button"
                >
                    <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="currentColor">
                        <path d="M3 10h11v2H3zm0-4h11v2H3zm0 8h7v2H3zm14-1.5l5 3-5 3z"/>
                    </svg>
                    <span class="hidden sm:inline">Queue</span>
                    <span
                        x-show="queue.length > 0"
                        x-cloak
                        class="rounded-full bg-zinc-900 px-1.5 text-[10px] font-semibold tabular-nums text-white dark:bg-white dark:text-zinc-900"
                        x-text="queue.length"
                        data-test="global-player-queue-count"
                    ></span>
                </button>
            </div>
        </div>
    </template>

    {{-- Queue panel. Bound to `$wire.showQueue` so the modal
         opens/closes via Livewire state. Reads the queue from
         `$wire.queue` directly so it always shows the current
         server state, not the Alpine-mirrored copy. --}}
    <flux:modal wire:model="showQueue" class="max-w-lg" name="playlist-modal">
    <div data-test="queue-panel">
        <div class="mb-3 flex items-baseline justify-between">
            <flux:heading size="lg">Up next</flux:heading>
            <span class="text-xs text-zinc-500 dark:text-zinc-400" data-test="queue-panel-count">
                {{ count($queue) }} {{ count($queue) === 1 ? 'track' : 'tracks' }}
            </span>
        </div>

        @if (empty($queue))
            <p class="rounded-md border border-dashed border-zinc-200 p-6 text-center text-sm text-zinc-500 dark:border-zinc-700 dark:text-zinc-400" data-test="queue-panel-empty">
                Your queue is empty. Hit <span class="font-medium">Add to queue</span> on any track to start building one.
            </p>
        @else
            <ol class="max-h-96 space-y-1 overflow-y-auto pr-1" data-test="queue-panel-list">
                @foreach ($queue as $index => $item)
                    <li
                        wire:key="queue-item-{{ $item['queue_item_id'] ?? $item['id'] }}"
                        class="group flex items-center gap-2 rounded-md p-2 hover:bg-zinc-50 dark:hover:bg-zinc-800/50"
                        data-test="queue-panel-item"
                        data-track-id="{{ $item['id'] }}"
                    >
                        @if (! empty($item['cover_image_path']))
                            <img
                                src="{{ \App\Support\StorageUrl::public($item['cover_image_path']) }}"
                                alt="{{ $item['title'] }}"
                                class="h-10 w-10 shrink-0 rounded object-cover"
                                loading="lazy"
                            />
                        @else
                            <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded bg-zinc-200 text-zinc-500 dark:bg-zinc-800 dark:text-zinc-400">
                                <flux:icon.musical-note class="h-5 w-5" />
                            </div>
                        @endif

                        <button
                            type="button"
                            wire:click="playFromQueue({{ $item['id'] }})"
                            class="min-w-0 flex-1 text-left"
                            data-test="queue-panel-item-play"
                        >
                            <p class="truncate text-sm font-medium text-zinc-900 dark:text-zinc-100">
                                {{ $item['title'] }}
                            </p>
                            <p class="truncate text-xs text-zinc-500 dark:text-zinc-400">
                                {{ $item['artist'] }}
                            </p>
                        </button>

                        <div class="flex shrink-0 items-center gap-0.5 opacity-0 transition group-hover:opacity-100 focus-within:opacity-100">
                            <button
                                type="button"
                                wire:click="moveQueueItemUp({{ $item['queue_item_id'] ?? $item['id'] }})"
                                @disabled($index === 0)
                                class="flex h-7 w-7 items-center justify-center rounded text-zinc-600 hover:bg-zinc-200 disabled:opacity-30 disabled:hover:bg-transparent dark:text-zinc-400 dark:hover:bg-zinc-700"
                                aria-label="Move up"
                                data-test="queue-panel-item-up"
                            >
                                <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="currentColor">
                                    <path d="M7 14l5-5 5 5z"/>
                                </svg>
                            </button>

                            <button
                                type="button"
                                wire:click="moveQueueItemDown({{ $item['queue_item_id'] ?? $item['id'] }})"
                                @disabled($index === count($queue) - 1)
                                class="flex h-7 w-7 items-center justify-center rounded text-zinc-600 hover:bg-zinc-200 disabled:opacity-30 disabled:hover:bg-transparent dark:text-zinc-400 dark:hover:bg-zinc-700"
                                aria-label="Move down"
                                data-test="queue-panel-item-down"
                            >
                                <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="currentColor">
                                    <path d="M7 10l5 5 5-5z"/>
                                </svg>
                            </button>

                            <button
                                type="button"
                                wire:click="removeFromQueue({{ $item['queue_item_id'] ?? $item['id'] }})"
                                class="flex h-7 w-7 items-center justify-center rounded text-rose-600 hover:bg-rose-50 dark:text-rose-400 dark:hover:bg-rose-950/30"
                                aria-label="Remove from queue"
                                data-test="queue-panel-item-remove"
                            >
                                <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="currentColor">
                                    <path d="M19 13H5v-2h14v2z"/>
                                </svg>
                            </button>
                        </div>
                    </li>
                @endforeach
            </ol>
        @endif
    </div>
    </flux:modal>
</div>
