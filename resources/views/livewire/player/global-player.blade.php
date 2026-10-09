<div
    x-data="globalPlayer()"
    x-init="init()"
    @track-selected.window="load($event.detail)"
    @track-resumed.window="resume()"
    class="pointer-events-none fixed inset-x-0 bottom-0 z-40 flex justify-center px-4 pb-4"
>
    <template x-if="currentTrack">
        <div
            class="pointer-events-auto w-full max-w-3xl rounded-xl border border-zinc-200 bg-white/95 shadow-lg backdrop-blur focus-within:ring-2 focus-within:ring-rose-500 dark:border-zinc-700 dark:bg-zinc-900/95"
            data-test="global-player"
            role="region"
            aria-label="Audio player"
            tabindex="0"
            @keydown.space.prevent="togglePlay"
            @keydown.k.prevent="togglePlay"
            @keydown.arrow-left.prevent="seekBy(-5)"
            @keydown.arrow-right.prevent="seekBy(5)"
        >
            <div class="flex items-center gap-4 p-3">
                <button
                    type="button"
                    @click="togglePlay"
                    class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-zinc-900 text-white transition hover:bg-zinc-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-rose-500 dark:bg-white dark:text-zinc-900 dark:hover:bg-zinc-200"
                    :aria-label="isPlaying ? 'Pause' : 'Play'"
                    :aria-pressed="isPlaying ? 'true' : 'false'"
                    data-test="global-player-toggle"
                >
                    <svg x-show="! isPlaying" class="h-4 w-4" viewBox="0 0 24 24" fill="currentColor">
                        <path d="M8 5v14l11-7z"/>
                    </svg>
                    <svg x-show="isPlaying" x-cloak class="h-4 w-4" viewBox="0 0 24 24" fill="currentColor">
                        <path d="M6 5h4v14H6zm8 0h4v14h-4z"/>
                    </svg>
                </button>

                <div class="min-w-0 flex-1">
                    <div class="flex items-baseline gap-2 truncate">
                        <span class="truncate text-sm font-medium" x-text="currentTrack.title"></span>
                        <span class="truncate text-xs text-zinc-500 dark:text-zinc-400" x-text="currentTrack.artist"></span>
                    </div>

                    <div
                        x-ref="waveform"
                        class="mt-1 h-10 w-full"
                        role="img"
                        :aria-label="`Audio waveform for ${currentTrack.title}`"
                        data-test="global-player-waveform"
                    ></div>
                </div>

                <div class="shrink-0 text-xs tabular-nums text-zinc-500 dark:text-zinc-400" aria-live="polite">
                    <span x-text="formatTime(position)"></span>
                    <span> / </span>
                    <span x-text="formatTime(duration)"></span>
                </div>

                <button
                    type="button"
                    @click="stop"
                    class="shrink-0 rounded-md p-2 text-zinc-500 hover:bg-zinc-100 hover:text-zinc-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-rose-500 dark:text-zinc-400 dark:hover:bg-zinc-800 dark:hover:text-zinc-100"
                    aria-label="Close player"
                >
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 6l12 12M18 6L6 18"/>
                    </svg>
                </button>
            </div>
        </div>
    </template>
</div>