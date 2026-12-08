{{-- Shuffle + repeat for the global player.

     Both are playback preferences, so they live in the Alpine
     player instance (`globalPlayer()`) and are shared by every
     place that shows them:

       - the player bar (right next to the Queue button)
       - the queue panel (in its header, next to "Clear")

     The component is rendered inside the player's `x-data`
     scope in both places, so it can call `toggleShuffle()` and
     `cycleRepeat()` directly.

     `$context` picks the sizes and the `data-test` markers, so
     a test (or a browser script) can address the bar's button
     and the panel's button separately. --}}
@props([
    'context' => 'bar',
])

@php
    $isPanel = $context === 'panel';

    $buttonSize = $isPanel ? 'h-7 w-7' : 'h-[1.95rem] w-[1.95rem] lg:h-6 lg:w-6';
    $iconSize = $isPanel ? 'h-4 w-4' : 'h-[1.1375rem] w-[1.1375rem] lg:h-3.5 lg:w-3.5';

    $shuffleTest = $isPanel ? 'queue-panel-shuffle' : 'global-player-shuffle';
    $repeatTest = $isPanel ? 'queue-panel-repeat' : 'global-player-repeat';

    // The BAR sits on the inverted slab (dark in light mode,
    // light in dark mode), so its buttons wear the play
    // button's filled palette; the text colour travels in the
    // Alpine ternary so the active rose state wins cleanly.
    // The PANEL floats over the page (not over the slab) and
    // keeps its ghost styling.
    $buttonFill = $isPanel
        ? 'hover:bg-zinc-100 dark:hover:bg-zinc-800'
        : 'bg-white hover:bg-zinc-200 dark:bg-zinc-900 dark:hover:bg-zinc-700';
    $idleText = $isPanel
        ? "'text-zinc-600 hover:text-zinc-900 dark:text-zinc-300 dark:hover:text-white'"
        : "'text-zinc-900 dark:text-white'";
@endphp

<div {{ $attributes->merge(['class' => 'flex shrink-0 items-center gap-0.5']) }}>
    {{-- Shuffle: the next track is picked at random from the
         queue instead of walking it in order. --}}
    <button
        type="button"
        x-on:click="toggleShuffle()"
        :class="shuffle ? 'text-rose-500' : {{ $idleText }}"
        :aria-pressed="shuffle ? 'true' : 'false'"
        :aria-label="shuffle ? 'Shuffle on' : 'Shuffle off'"
        title="{{ __('Shuffle') }}"
        class="flex {{ $buttonSize }} items-center justify-center rounded-full transition {{ $buttonFill }} focus:outline-none focus-visible:ring-2 focus-visible:ring-rose-500"
        data-test="{{ $shuffleTest }}"
    >
        <svg class="{{ $iconSize }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <polyline points="16 3 21 3 21 8"/>
            <line x1="4" y1="20" x2="21" y2="3"/>
            <polyline points="21 16 21 21 16 21"/>
            <line x1="15" y1="15" x2="21" y2="21"/>
            <line x1="4" y1="4" x2="9" y2="9"/>
        </svg>
    </button>

    {{-- Repeat: cycles through off -> all -> one. The icon
         changes for "repeat one" so the mode is visible without
         reading the label. --}}
    <button
        type="button"
        x-on:click="cycleRepeat()"
        :class="repeat !== 'off' ? 'text-rose-500' : {{ $idleText }}"
        :aria-pressed="repeat !== 'off' ? 'true' : 'false'"
        :aria-label="repeat === 'one' ? 'Repeat one' : (repeat === 'all' ? 'Repeat all' : 'Repeat off')"
        title="{{ __('Repeat') }}"
        class="flex {{ $buttonSize }} items-center justify-center rounded-full transition {{ $buttonFill }} focus:outline-none focus-visible:ring-2 focus-visible:ring-rose-500"
        data-test="{{ $repeatTest }}"
    >
        <template x-if="repeat !== 'one'">
            <svg class="{{ $iconSize }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <polyline points="17 1 21 5 17 9"/>
                <path d="M3 11V9a4 4 0 0 1 4-4h14"/>
                <polyline points="7 23 3 19 7 15"/>
                <path d="M21 13v2a4 4 0 0 1-4 4H3"/>
            </svg>
        </template>
        <template x-if="repeat === 'one'">
            <svg class="{{ $iconSize }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <polyline points="17 1 21 5 17 9"/>
                <path d="M3 11V9a4 4 0 0 1 4-4h14"/>
                <polyline points="7 23 3 19 7 15"/>
                <path d="M21 13v2a4 4 0 0 1-4 4H3"/>
                <text x="12" y="15.5" text-anchor="middle" font-size="10" font-weight="bold" fill="currentColor" stroke="none">1</text>
            </svg>
        </template>
    </button>
</div>
