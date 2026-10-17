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

                <nav class="flex items-center gap-1 text-sm" data-test="landing-header-nav">
                    {{-- Dark / light mode toggle. The
                         button lives in
                         `resources/views/components/appearance-toggle.blade.php`
                         so the in-app header (dashboard,
                         library, etc.) can render the
                         same toggle -- the in-app pages
                         used to ship without one and the
                         user had to bounce to the landing
                         page to change mode. The toggle
                         is wrapped in @persist so it
                         survives Livewire's
                         wire:navigate SPA-style page
                         transitions without being
                         re-mounted (and losing the
                         MutationObserver). --}}
                    @persist('appearance-toggle')
                        <x-appearance-toggle />
                    @endpersist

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
                        {{-- Each landing-page nav link gets an
                             `aria-current="page"` when the current
                             request matches its target route (or
                             any of the alt routes for the link
                             that spans multiple URLs). The CSS in
                             `resources/css/app.css` (the
                             `a[aria-current='page']` rule) turns
                             that semantic mark-up into a
                             rose-tinted pill so the user can
                             see at a glance which surface they
                             are on. Screens readers announce
                             'current page' for the marked link.

                             The attribute is rendered with a
                             plain Blade @if/@else rather than
                             a `:aria-current` Alpine binding
                             (which would only fire AFTER
                             Alpine initialised and would
                             leave a flash of unstyled
                             content on first paint). --}}
                        <a
                            href="{{ route('stream.index') }}"
                            wire:navigate
                            @if (request()->routeIs('stream.index', 'home')) aria-current="page" @endif
                            class="rounded-md px-3 py-1.5 hover:bg-zinc-100 dark:hover:bg-zinc-800"
                            data-test="landing-stream-link"
                        >{{ __('Stream') }}</a>
                        <a
                            href="{{ route('communities.discover') }}"
                            wire:navigate
                            @if (request()->routeIs('communities.discover', 'communities.show', 'communities.submit', 'communities.settings', 'communities.mods', 'communities.modlog', 'communities.banned', 'community_posts.show')) aria-current="page" @endif
                            class="rounded-md px-3 py-1.5 hover:bg-zinc-100 dark:hover:bg-zinc-800"
                            data-test="landing-communities-link"
                        >{{ __('Communities') }}</a>
                        <a
                            href="{{ route('library.tracks') }}"
                            wire:navigate
                            @if (request()->routeIs('library.tracks')) aria-current="page" @endif
                            class="rounded-md px-3 py-1.5 hover:bg-zinc-100 dark:hover:bg-zinc-800"
                            data-test="landing-library-link"
                        >{{ __('Library') }}</a>
                        <a
                            href="{{ route('library.playlists') }}"
                            wire:navigate
                            @if (request()->routeIs('library.playlists', 'playlists.show', 'playlists.edit', 'playlists.create')) aria-current="page" @endif
                            class="rounded-md px-3 py-1.5 hover:bg-zinc-100 dark:hover:bg-zinc-800"
                            data-test="landing-playlists-link"
                        >{{ __('Playlists') }}</a>
                        <a
                            href="{{ route('tracks.upload') }}"
                            wire:navigate
                            @if (request()->routeIs('tracks.upload')) aria-current="page" @endif
                            class="rounded-md bg-zinc-900 px-3 py-1.5 text-white hover:bg-zinc-700 dark:bg-white dark:text-zinc-900 dark:hover:bg-zinc-200"
                            data-test="landing-upload-link"
                        >{{ __('Upload') }}</a>

                        <span class="mx-1 hidden h-5 w-px bg-zinc-200 sm:inline-block dark:bg-zinc-700"></span>

                        <a
                            href="{{ route('profile.show', ['user' => auth()->user()->username]) }}"
                            wire:navigate
                            @if (request()->routeIs('profile.show') && request()->route('user')?->username === auth()->user()->username) aria-current="page" @endif
                            class="rounded-md px-2 py-1.5 text-zinc-700 hover:bg-zinc-100 dark:text-zinc-300 dark:hover:bg-zinc-800"
                            data-test="landing-profile-link"
                        >{{ auth()->user()->name }}</a>

                        <a
                            href="{{ route('notifications.index') }}"
                            wire:navigate
                            @if (request()->routeIs('notifications.index')) aria-current="page" @endif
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
                            href="{{ route('communities.discover') }}"
                            wire:navigate
                            class="rounded-md px-3 py-1.5 hover:bg-zinc-100 dark:hover:bg-zinc-800"
                            data-test="landing-communities-link-guest"
                        >{{ __('Communities') }}</a>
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

        {{-- "Post to community" modal mounted at the
             layout level so the three-dot menu on any
             track card (Stream, Profile, Library, etc.)
             can open it. The component is a top-level
             Livewire component that listens for a
             `post-track-to-community` window event
             dispatched by the track card's "Post to
             community" item. --}}
        <livewire:communities.post-track-to-community-modal />

        @fluxScripts
    </body>
</html>