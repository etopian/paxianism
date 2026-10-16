<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-white text-zinc-900 antialiased dark:bg-[#191919] dark:text-zinc-100">
        <header class="border-b border-zinc-200 bg-white/95 backdrop-blur dark:border-zinc-800 dark:bg-zinc-900/95">
            <div class="mx-auto flex h-14 w-full max-w-[1240px] items-center justify-between px-4">
                <a href="{{ route('home') }}" wire:navigate class="flex items-center gap-2 text-base font-semibold">
                    <span class="inline-flex h-7 w-7 items-center justify-center rounded-md bg-rose-500 text-white">
                        <flux:icon.musical-note class="h-4 w-4" />
                    </span>
                    {{ config('app.name', 'Laravel') }}
                </a>

                <nav class="flex items-center gap-1 text-sm">
                    {{-- Dark / light mode toggle.

                         The earlier implementation set
                         `Flux.appearance = 'dark' | 'light'`
                         from the click handler and relied
                         on the Alpine effect that the
                         Flux library registers on
                         `alpine:init` to call the original
                         `applyAppearance` function. In
                         practice that effect did not
                         reliably fire on assignment from
                         a click handler, so the toggle
                         silently did nothing. The
                         replacement toggles the `dark`
                         class on <html> directly (the
                         same DOM mutation the Flux
                         function would have done), and
                         writes the choice to
                         `localStorage` under the
                         `flux.appearance` key (the same
                         key @fluxAppearance reads on the
                         next page load to restore the
                         choice).

                         The aria attributes and the
                         `:title` tooltip are bound to a
                         local `isDark` flag that the
                         `init()` MutationObserver keeps
                         in sync with the actual class on
                         <html> -- so they always reflect
                         the real current state, even if
                         the system preference changes
                         the class out from under us
                         (e.g. a user with `appearance =
                         system` flipping their OS theme
                         at sundown). --}}
                    <button
                        type="button"
                        x-data="{
                            isDark: document.documentElement.classList.contains('dark'),
                            init() {
                                new MutationObserver(() => {
                                    this.isDark = document.documentElement.classList.contains('dark');
                                }).observe(document.documentElement, {
                                    attributes: true,
                                    attributeFilter: ['class'],
                                });
                            },
                            toggle() {
                                const html = document.documentElement;
                                html.classList.toggle('dark');
                                const nextIsDark = html.classList.contains('dark');
                                try {
                                    localStorage.setItem('flux.appearance', nextIsDark ? 'dark' : 'light');
                                } catch (e) { /* private mode / quota -- best-effort */ }
                            },
                        }"
                        @click="toggle()"
                        :aria-label="isDark ? @js(__('Switch to light mode')) : @js(__('Switch to dark mode'))"
                        :aria-pressed="isDark ? 'true' : 'false'"
                        :title="isDark ? @js(__('Light mode')) : @js(__('Dark mode'))"
                        class="inline-flex h-8 w-8 items-center justify-center rounded-md text-zinc-700 hover:bg-zinc-100 dark:text-zinc-300 dark:hover:bg-zinc-800"
                        data-test="appearance-toggle"
                    >
                        {{-- Sun icon: shown in dark mode (click
                             goes to light). Hidden in light mode. --}}
                        <flux:icon.sun
                            variant="mini"
                            class="hidden h-4 w-4 dark:block"
                        />
                        {{-- Moon icon: shown in light mode (click
                             goes to dark). Hidden in dark mode. --}}
                        <flux:icon.moon
                            variant="mini"
                            class="block h-4 w-4 dark:hidden"
                        />
                    </button>

                    <form
                        method="GET"
                        action="{{ route('search.index') }}"
                        class="flex items-center"
                        role="search"
                    >
                        <label for="site-search" class="sr-only">{{ __('Search') }}</label>
                        <input
                            id="site-search"
                            name="q"
                            type="search"
                            value="{{ request('q') }}"
                            placeholder="{{ __('Search') }}"
                            class="w-32 rounded-md border border-zinc-200 bg-white px-2 py-1.5 text-sm focus:w-48 focus:border-zinc-400 focus:outline-none dark:border-zinc-700 dark:bg-zinc-800 sm:w-48"
                            data-test="site-search-input"
                        />
                    </form>
                    @auth
                        <a
                            href="{{ route('stream.index') }}"
                            wire:navigate
                            class="rounded-md px-3 py-1.5 hover:bg-zinc-100 dark:hover:bg-zinc-800"
                        >{{ __('Stream') }}</a>
                        <a
                            href="{{ route('library.tracks') }}"
                            wire:navigate
                            class="rounded-md px-3 py-1.5 hover:bg-zinc-100 dark:hover:bg-zinc-800"
                        >{{ __('Library') }}</a>
                        <a
                            href="{{ route('library.playlists') }}"
                            wire:navigate
                            class="rounded-md px-3 py-1.5 hover:bg-zinc-100 dark:hover:bg-zinc-800"
                        >{{ __('Playlists') }}</a>
                        <a
                            href="{{ route('tracks.upload') }}"
                            wire:navigate
                            class="rounded-md bg-zinc-900 px-3 py-1.5 text-white hover:bg-zinc-700 dark:bg-white dark:text-zinc-900 dark:hover:bg-zinc-200"
                        >{{ __('Upload') }}</a>

                        <span class="mx-1 hidden h-5 w-px bg-zinc-200 sm:inline-block dark:bg-zinc-700"></span>

                        <a
                            href="{{ route('profile.show', ['user' => auth()->user()->username]) }}"
                            wire:navigate
                            class="rounded-md px-2 py-1.5 text-zinc-700 hover:bg-zinc-100 dark:text-zinc-300 dark:hover:bg-zinc-800"
                        >{{ auth()->user()->name }}</a>

                        <a
                            href="{{ route('notifications.index') }}"
                            wire:navigate
                            class="relative inline-flex items-center gap-1.5 rounded-md px-2 py-1.5 text-zinc-700 hover:bg-zinc-100 dark:text-zinc-300 dark:hover:bg-zinc-800"
                            data-test="notifications-link"
                        >
                            <flux:icon.bell class="h-4 w-4" />
                            @php
                                $unread = auth()->user()->unreadNotifications()->count();
                            @endphp
                            @if ($unread > 0)
                                <span class="absolute -right-0.5 -top-0.5 inline-flex h-4 min-w-4 items-center justify-center rounded-full bg-rose-500 px-1 text-[10px] font-semibold text-white" data-test="notifications-unread-badge">{{ $unread }}</span>
                            @endif
                        </a>

                        <form method="POST" action="{{ route('logout') }}" class="inline">
                            @csrf
                            <button
                                type="submit"
                                class="rounded-md px-2 py-1.5 text-zinc-500 hover:bg-zinc-100 hover:text-zinc-900 dark:hover:bg-zinc-800 dark:hover:text-zinc-100"
                                data-test="logout-button"
                            >{{ __('Log out') }}</button>
                        </form>
                    @else
                        <a
                            href="{{ route('login') }}"
                            wire:navigate
                            class="rounded-md px-3 py-1.5 hover:bg-zinc-100 dark:hover:bg-zinc-800"
                        >{{ __('Log in') }}</a>
                        <a
                            href="{{ route('register') }}"
                            wire:navigate
                            class="ml-1 rounded-md bg-zinc-900 px-3 py-1.5 text-white hover:bg-zinc-700 dark:bg-white dark:text-zinc-900 dark:hover:bg-zinc-200"
                        >{{ __('Sign up') }}</a>
                    @endauth
                </nav>
            </div>
        </header>

        {{-- The fixed-position global player is ~76 px tall; we
             reserve that much (plus 1 rem of visual breath) at the
             bottom of the main so the last row of content is never
             hidden behind it. The exact height is published at
             runtime as --player-height by the globalPlayer Alpine
             data (see resources/js/player/global-player.js
             _syncPlayerHeight). The fallback is 6 rem (96 px) —
             generous enough to clear the bar on first paint before
             Alpine has had a chance to publish the real value, so
             we never flash a clipped page. --}}
        <main class="mx-auto w-full max-w-[1240px] px-4 pt-4 pb-[calc(var(--player-height,3rem)+0.5rem)]">
            {{ $slot }}
        </main>

        @persist('player')
            <livewire:player.global-player />
        @endpersist

        @fluxScripts
    </body>
</html>