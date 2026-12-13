@props([
    /**
     * The accessible name of the carousel (the arrows and the
     * scroller both describe themselves with it).
     */
    'label' => null,
])

{{-- The app's OWN carousel component.

     The Flux Pro package is not installed, and the free Flux ships
     no carousel -- so this is ours, written to work like the Pro
     one: a SINGLE ROW of slides with native scrolling (touch and
     trackpad drag for free) and PREV / NEXT arrows that scroll one
     slide at a time and disappear at either end.

     The scroller state lives in the `fluxCarousel` Alpine factory
     (`resources/js/carousel.js`): the CSP-safe build of Alpine
     cannot parse an inline function body, and the scroll
     arithmetic needs the browser globals an inline expression
     cannot reach.

     The arrows start SERVER-DISABLED (the `disabled` attribute
     below) so nothing is clickable in the brief window before
     Alpine boots; the `:disabled` bindings take over the moment
     the scope initialises. Disabled arrows fade out entirely --
     an arrow with nowhere to go is visual noise.

     The arrows are hidden on phones: the row scrolls natively
     there, and an arrow floating over the artwork only eats
     screen. From `sm:` up they pin to the left / right edge,
     vertically centred.

     The slides are the `<flux:carousel.item>` children; each one
     is a `<li>` of this `<ul>`, so a page can carry any slide
     width it needs (pass the width classes on the item).

     Keyboard: the scroller is focusable and its LEFT / RIGHT keys
     walk the row (the handlers sit on the wrapper, where the
     keydown bubbles to). --}}
<div
    x-data="fluxCarousel"
    role="group"
    @if ($label) aria-label="{{ $label }}" @endif
    {{ $attributes->merge(['class' => 'relative']) }}
>
    <button
        type="button"
        x-on:click="prev()"
        :disabled="! canPrev"
        disabled
        title="{{ __('Previous') }}"
        aria-label="{{ __('Scroll back') }}"
        class="absolute left-0 top-1/2 z-10 hidden h-9 w-9 -translate-x-1/2 -translate-y-1/2 items-center justify-center rounded-full bg-white text-zinc-700 shadow-lg ring-1 ring-zinc-200 transition hover:bg-zinc-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-rose-500 disabled:pointer-events-none disabled:opacity-0 sm:flex dark:bg-zinc-800 dark:text-zinc-200 dark:ring-zinc-700 dark:hover:bg-zinc-700"
        data-flux-carousel-prev
    >
        <flux:icon.chevron-left class="h-5 w-5" />
    </button>

    <ul
        x-ref="viewport"
        tabindex="0"
        @class([
            'flex gap-4 overflow-x-auto pb-2 snap-x focus:outline-none focus-visible:ring-2 focus-visible:ring-rose-500 [scrollbar-width:none] [&::-webkit-scrollbar]:hidden',
        ])
        x-on:keydown.left.prevent="prev()"
        x-on:keydown.right.prevent="next()"
        data-flux-carousel-viewport
    >
        {{ $slot }}
    </ul>

    <button
        type="button"
        x-on:click="next()"
        :disabled="! canNext"
        disabled
        title="{{ __('Next') }}"
        aria-label="{{ __('Scroll forward') }}"
        class="absolute right-0 top-1/2 z-10 hidden h-9 w-9 -translate-y-1/2 translate-x-1/2 items-center justify-center rounded-full bg-white text-zinc-700 shadow-lg ring-1 ring-zinc-200 transition hover:bg-zinc-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-rose-500 disabled:pointer-events-none disabled:opacity-0 sm:flex dark:bg-zinc-800 dark:text-zinc-200 dark:ring-zinc-700 dark:hover:bg-zinc-700"
        data-flux-carousel-next
    >
        <flux:icon.chevron-right class="h-5 w-5" />
    </button>
</div>
