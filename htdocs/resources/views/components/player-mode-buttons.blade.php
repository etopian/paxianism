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

    // The BAR sits on the ROSE slab: its buttons are white
    // pills with rose glyphs, and an ACTIVE preference flips
    // the whole button to a deep-rose fill with a white glyph
    // so the state is unmistakable (the colours travel in the
    // ternary -- the static class carries none). The PANEL
    // floats over the page (not over the slab) and keeps its
    // ghost styling: text-colour states only. The focus ring
    // is white on the slab, rose on the page.
    //
    // The two ternaries below are written OUT twice (once per
    // context) instead of echoing the colours from a variable:
    // the CSP-safe guard parses the RAW Blade, and a ternary
    // whose branch is a Blade echo has no literal `:` for it to
    // read. Each branch must be a complete, literal expression.
    $focusRing = $isPanel ? 'focus-visible:ring-rose-500' : 'focus-visible:ring-white';
@endphp

<div {{ $attributes->merge(['class' => 'flex shrink-0 items-center gap-0.5']) }}>
    {{-- Shuffle: the next track is picked at random from the
         queue instead of walking it in order. --}}
    <button
        type="button"
        x-on:click="toggleShuffle()"
        @if ($isPanel)
            :class="shuffle ? 'text-rose-500' : 'text-zinc-600 hover:text-zinc-900 dark:text-zinc-300 dark:hover:text-white hover:bg-zinc-100 dark:hover:bg-zinc-800'"
        @else
            :class="shuffle ? 'bg-rose-900 text-white hover:bg-rose-800' : 'bg-white text-rose-600 hover:bg-rose-100'"
        @endif
        :aria-pressed="shuffle ? 'true' : 'false'"
        :aria-label="shuffle ? 'Shuffle on' : 'Shuffle off'"
        title="{{ __('Shuffle') }}"
        class="flex {{ $buttonSize }} items-center justify-center rounded-full transition focus:outline-none focus-visible:ring-2 {{ $focusRing }}"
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
        @if ($isPanel)
            :class="repeat !== 'off' ? 'text-rose-500' : 'text-zinc-600 hover:text-zinc-900 dark:text-zinc-300 dark:hover:text-white hover:bg-zinc-100 dark:hover:bg-zinc-800'"
        @else
            :class="repeat !== 'off' ? 'bg-rose-900 text-white hover:bg-rose-800' : 'bg-white text-rose-600 hover:bg-rose-100'"
        @endif
        :aria-pressed="repeat !== 'off' ? 'true' : 'false'"
        :aria-label="repeat === 'one' ? 'Repeat one' : (repeat === 'all' ? 'Repeat all' : 'Repeat off')"
        title="{{ __('Repeat') }}"
        class="flex {{ $buttonSize }} items-center justify-center rounded-full transition focus:outline-none focus-visible:ring-2 {{ $focusRing }}"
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
