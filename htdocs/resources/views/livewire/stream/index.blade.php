<div>
    @guest
        {{-- The HERO of the logged-out front page.

             It carries the mission of the platform (the same
             message as the About page), the brand mark and a way
             into the mission statement -- a visitor who has not
             signed in yet is exactly the reader it is written for.

             The colours follow the LOGO: the dove's own gradient
             runs from orange through red and magenta into violet,
             so the panel goes from rose (the accent of the site)
             into violet. Everything on it is white on that
             gradient, which keeps the contrast high in both the
             light and the dark theme.

             It is DISMISSABLE: the state lives in the browser's
             local storage, so a visitor who closed it does not see
             it again on the next visit. The banner is hidden with
             `x-cloak` until Alpine has read the storage, so a
             dismissed banner never flashes on the screen. --}}
        <div
            x-data="{
                dismiss() {
                    $store.streamHero.dismiss();
                },
            }"
            x-show="! $store.streamHero.dismissed"
            x-cloak
            x-transition:enter="transition ease-out duration-500"
            x-transition:enter-start="opacity-0 translate-y-3"
            x-transition:enter-end="opacity-100 translate-y-0"
            x-transition:leave="transition ease-in duration-300"
            x-transition:leave-start="opacity-100 translate-y-0"
            x-transition:leave-end="opacity-0 -translate-y-3"
        >
            <section
                class="relative mb-8 overflow-hidden rounded-2xl bg-gradient-to-br from-violet-900 via-violet-800 to-rose-900 px-6 py-10 shadow-lg sm:px-10 sm:py-14"
                data-test="stream-hero"
            >
                {{-- A soft highlight in the corner -- the light
                     that falls across the dove's wing. Purely
                     decorative. --}}
                <div
                    class="pointer-events-none absolute -right-20 -top-24 size-72 rounded-full bg-white/10 blur-3xl"
                    aria-hidden="true"
                ></div>

                {{-- The dismiss button. It is in the corner of the
                     panel, so it never competes with the message.
                     An icon-only button carries a tooltip (the
                     icon says what it looks like, the title says
                     what it does). --}}
                <button
                    type="button"
                    x-on:click="dismiss()"
                    class="absolute right-3 top-3 inline-flex h-8 w-8 items-center justify-center rounded-full text-white/80 transition hover:bg-white/15 hover:text-white"
                    title="{{ __('Hide this banner') }}"
                    aria-label="{{ __('Hide this banner') }}"
                    data-test="stream-hero-dismiss"
                >
                    <flux:icon.x-mark class="size-4" />
                </button>

                <div class="relative max-w-2xl">
                    <div class="flex items-center gap-4">
                        <x-app-logo-icon
                            class="size-14 shrink-0 object-contain drop-shadow-sm sm:size-16"
                            alt="{{ __('The Paxianism logo') }}"
                            data-test="stream-hero-logo"
                        />

                        <div>
                            <p class="text-xs font-semibold uppercase tracking-widest text-white/80">
                                {{ __('Our mission') }}
                            </p>
                            <h1
                                class="mt-1 text-3xl font-bold leading-tight text-white sm:text-4xl"
                                data-test="stream-hero-title"
                            >
                                {{ __('Music with a conscience.') }}<br class="hidden sm:block" />
                                {{ __('Culture with a purpose.') }}
                            </h1>
                        </div>
                    </div>

                    <p class="mt-5 text-base leading-relaxed text-white/90" data-test="stream-hero-message">
                        {{ __('Paxianism is a music platform for artists who believe music should uplift rather than degrade — and for listeners who want to discover it on their own terms, without an algorithm deciding for them.') }}
                    </p>

                    <div class="mt-6 flex flex-wrap items-center gap-2">
                        <a
                            href="{{ route('register') }}"
                            wire:navigate
                            class="inline-flex items-center gap-2 rounded-md bg-white px-4 py-2 text-sm font-semibold text-rose-600 shadow-sm transition hover:bg-rose-50"
                            data-test="stream-hero-register"
                        >
                            <flux:icon.user-plus class="size-4" />
                            {{ __('Create account') }}
                        </a>
                        <a
                            href="{{ route('login') }}"
                            wire:navigate
                            class="inline-flex items-center gap-2 rounded-md border border-white/30 bg-white/10 px-4 py-2 text-sm font-semibold text-white transition hover:bg-white/20"
                            data-test="stream-hero-login"
                        >
                            <flux:icon.arrow-right-start-on-rectangle class="size-4" />
                            {{ __('Log in') }}
                        </a>
                        <a
                            href="{{ route('about') }}"
                            wire:navigate
                            class="inline-flex items-center gap-1.5 rounded-md px-3 py-2 text-sm font-semibold text-white underline decoration-white/40 underline-offset-4 transition hover:decoration-white"
                            data-test="stream-hero-about"
                        >
                            {{ __('Read our mission') }}
                            <flux:icon.arrow-right class="size-4" />
                        </a>
                    </div>
                </div>
            </section>
        </div>
    @endguest

    <section class="space-y-4">
        <header class="flex flex-wrap items-center justify-between gap-3">
            <x-section-heading icon="musical-note">
                {{ $showsPromotedOnly ? __('Featured tracks') : __('Latest tracks') }}
            </x-section-heading>
            <span class="text-sm text-zinc-500 dark:text-zinc-400">
                {{ $this->tracks->total() }} {{ __('tracks') }}
            </span>
        </header>

        @if ($this->tracks->isEmpty())
            <p class="rounded-lg border border-dashed border-zinc-300 p-8 text-center text-sm text-zinc-500 dark:border-zinc-700 dark:text-zinc-400"
                data-test="stream-empty"
            >
                @if ($showsPromotedOnly)
                    {{ __('No featured tracks yet. Check back soon.') }}
                @else
                    {{ __('No tracks yet. Be the first to upload.') }}
                @endif
            </p>
        @else
            <div
                class="space-y-2"
                data-test="stream-grid"
                wire:loading.class="opacity-60"
                wire:target="gotoPage, nextPage, previousPage"
            >
                @foreach ($this->tracks as $track)
                    <x-track-card-soundcloud :track="$track" />
                @endforeach
            </div>

            <div class="mt-6">
                {{ $this->tracks->links() }}
            </div>
        @endif
    </section>
</div>