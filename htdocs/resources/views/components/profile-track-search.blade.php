@props([
    /**
     * `banner` renders the white-on-dark palette of the
     * banner-overlay hero, `stacked` the zinc/rose palette of the
     * stacked one. Both heroes are ALWAYS in the markup and only
     * one is visible at a time, so the box is rendered TWICE on
     * the page (the same shape as the "Add event" button).
     */
    'variant' => 'stacked',

    /**
     * The current search term (the component's `$trackSearch`,
     * trimmed by the caller). A non-empty term reveals the clear
     * button.
     */
    'search' => '',

    /**
     * The persona's name -- the accessible label of the input
     * ("Search X's tracks"), since the placeholder is not a
     * substitute for one.
     */
    'name' => '',
])

{{-- The profile's OWN TRACK SEARCH.

     Lives in the profile header (both heroes), on every tab. It
     filters the persona's own tracks on the three track tabs
     (All / Popular tracks / Tracks) and, typed on any other tab,
     takes the visitor to the Tracks tab (the component's
     `updatedTrackSearch()` does the redirect).

     The term travels through `wire:model` -- no Alpine state, so
     nothing here has to care about the CSP-safe Alpine build.

     Responsive: full width on a phone (the hero's own rows wrap),
     a fixed 18rem field from `sm:` up, right-aligned. --}}
<div
    @class([
        'w-full basis-full sm:w-72 sm:basis-auto',
        'sm:ml-auto' => $variant === 'stacked',
    ])
    data-test="profile-track-search"
>
    <div class="relative">
        <flux:icon.magnifying-glass
            class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 {{ $variant === 'banner' ? 'text-zinc-400' : 'text-zinc-400 dark:text-zinc-500' }}"
        />
        <input
            type="search"
            wire:model.live.debounce.400ms="trackSearch"
            placeholder="{{ __('Search tracks') }}"
            aria-label="{{ __('Search :name’s tracks', ['name' => $name]) }}"
            @class([
                'w-full rounded-full border py-1.5 pl-9 pr-9 text-sm placeholder:text-zinc-400 focus:outline-none focus-visible:ring-2 focus-visible:ring-rose-500',
                'border-white/40 bg-white/95 text-zinc-900 focus:border-white' => $variant === 'banner',
                'border-zinc-300 bg-white text-zinc-900 focus:border-zinc-400 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-100' => $variant === 'stacked',
            ])
            data-test="profile-track-search-input"
        />

        @if ($search !== '')
            <button
                type="button"
                wire:click="$set('trackSearch', '')"
                title="{{ __('Clear search') }}"
                aria-label="{{ __('Clear search') }}"
                @class([
                    'absolute right-2 top-1/2 flex h-6 w-6 -translate-y-1/2 items-center justify-center rounded-full transition focus:outline-none focus-visible:ring-2 focus-visible:ring-rose-500',
                    'text-zinc-500 hover:bg-zinc-200/70 hover:text-zinc-800' => $variant === 'banner',
                    'text-zinc-400 hover:bg-zinc-100 hover:text-zinc-700 dark:hover:bg-zinc-800 dark:hover:text-zinc-200' => $variant === 'stacked',
                ])
                data-test="profile-track-search-clear"
            >
                <flux:icon.x-mark class="h-3.5 w-3.5" />
            </button>
        @endif
    </div>
</div>
