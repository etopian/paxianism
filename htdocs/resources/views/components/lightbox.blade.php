{{-- The COVER LIGHTBOX.

     A lightbox for the cover images: the little "expand" button on
     the track card's cover and the track page's hero open the FULL
     cover in an overlay, and the arrows page through the covers of
     the page.

     It is the `alpine-tailwind-lightbox` plugin
     (https://github.com/oli-laban/alpine-tailwind-lightbox, MIT)
     with OUR OWN template. The plugin injects its own markup when
     no element with the id `#lightbox-{group}` exists -- so this
     component (the id `lightbox-covers`, the group `covers`) takes
     its place.

     Why our own template: the plugin's markup uses three
     expressions the CSP-safe build of Alpine cannot read -- an
     arrow function inside an `x-effect`, a template literal in an
     `aria-label` and optional chaining in an `x-show`. One
     unreadable expression throws in the browser, and the browser
     smoke tests fail on ANY console output. The differences from
     the plugin's template:
       - no `x-effect` (it only paused videos -- this lightbox
         shows images);
       - no optional chaining in the `x-show` (the `&&` does the
         same);
       - no template literal: the position of the image is
         rendered as text instead.

     The group is NAMED ("covers"), so every cover on the page
     joins the same lightbox and the arrows page through them. --}}
<div
    id="lightbox-covers"
    class="fixed inset-0 z-[9999] touch-pinch-zoom bg-black/90"
    style="display: none;"
    role="region"
    aria-modal="true"
    aria-roledescription="carousel"
    x-data="{ group: 'covers' }"
    x-show="$store.lightbox.show[group]"
    x-transition.opacity.duration.300ms
    x-trap.noscroll="$store.lightbox.show[group]"
    :aria-hidden="!$store.lightbox.show[group]"
    @touchstart="$store.lightbox.onTouchStart($event)"
    @touchend="$store.lightbox.onTouchEnd($event, group)"
    @keydown.esc="$store.lightbox.show[group] = null"
    @keydown.left="$store.lightbox.prev(group)"
    @keydown.right="$store.lightbox.next(group)"
    data-test="lightbox"
>
    <ul aria-live="polite" role="presentation" id="lightbox-list">
        <template x-for="(item, index) in $store.lightbox.items[group]" :key="item.id">
            <li
                class="absolute inset-0 flex items-center justify-center"
                role="group"
                aria-roledescription="slide"
                x-show="$store.lightbox.show[group] && $store.lightbox.show[group].id === item.id"
                x-transition.opacity.duration.300ms
                @click.self="$store.lightbox.show[group] = null"
            >
                <template x-if="item.type === 'image' && !item.loaded">
                    <div class="flex flex-col items-center gap-2">
                        <svg
                            class="h-9 w-9 animate-spin fill-white"
                            viewBox="0 0 24 24"
                            fill="none"
                            xmlns="http://www.w3.org/2000/svg"
                            aria-hidden="true"
                        >
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                        </svg>
                        <span class="sr-only">{{ __('Loading...') }}</span>
                    </div>
                </template>
                <template x-if="item.type === 'image' && item.loaded">
                    <img
                        class="h-auto w-auto max-h-screen max-w-screen"
                        :src="item.url"
                        :alt="item.alt || ''"
                        data-test="lightbox-image"
                    >
                </template>
            </li>
        </template>
    </ul>

    {{-- The position of the image ("2 / 5"). --}}
    <div
        class="pointer-events-none absolute inset-x-0 bottom-4 flex justify-center"
        aria-hidden="true"
    >
        <span
            class="rounded-full bg-black/50 px-3 py-1 text-xs font-medium text-white/90"
            x-show="$store.lightbox.items[group].length > 1"
            data-test="lightbox-counter"
        >
            <span x-text="$store.lightbox.position(group)"></span>
            /
            <span x-text="$store.lightbox.items[group].length"></span>
        </span>
    </div>

    <a
        href="#"
        class="absolute top-1/2 left-4 -translate-y-1/2 rounded bg-black/40 p-3 md:p-4"
        role="button"
        aria-controls="lightbox-list"
        aria-label="{{ __('Previous image') }}"
        x-show="$store.lightbox.items[group].length > 1"
        @click.prevent="$store.lightbox.prev(group)"
        data-test="lightbox-previous"
    >
        <svg
            class="h-4 w-4 fill-white md:h-5 md:w-5"
            viewBox="0 0 24 24"
            fill="currentColor"
            xmlns="http://www.w3.org/2000/svg"
            aria-hidden="true"
        >
            <path d="M15.75 19.5 8.25 12l7.5-7.5" />
        </svg>
    </a>
    <a
        href="#"
        class="absolute top-1/2 right-4 -translate-y-1/2 rounded bg-black/40 p-3 md:p-4"
        role="button"
        aria-controls="lightbox-list"
        aria-label="{{ __('Next image') }}"
        x-show="$store.lightbox.items[group].length > 1"
        @click.prevent="$store.lightbox.next(group)"
        data-test="lightbox-next"
    >
        <svg
            class="h-4 w-4 fill-white md:h-5 md:w-5"
            viewBox="0 0 24 24"
            fill="currentColor"
            xmlns="http://www.w3.org/2000/svg"
            aria-hidden="true"
        >
            <path d="M8.25 4.5 15.75 12l-7.5 7.5" />
        </svg>
    </a>
    <a
        href="#"
        class="absolute top-4 right-4 rounded bg-black/40 p-3 md:p-4"
        role="button"
        aria-controls="lightbox-list"
        aria-label="{{ __('Close') }}"
        @click.prevent="$store.lightbox.show[group] = null"
        data-test="lightbox-close"
    >
        <svg
            class="h-4 w-4 fill-white md:h-5 md:w-5"
            viewBox="0 0 24 24"
            fill="currentColor"
            xmlns="http://www.w3.org/2000/svg"
            aria-hidden="true"
        >
            <path d="M6 18 18 6M6 6l12 12" />
        </svg>
    </a>
</div>
