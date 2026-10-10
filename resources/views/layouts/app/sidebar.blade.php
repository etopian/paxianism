<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-white dark:bg-zinc-800">
        {{-- `sticky` on the flux sidebar adds `max-h-dvh
             overflow-y-auto overscroll-contain` internally. The
             `max-h-dvh` (100 dvh) lets the bottom of the sidebar
             extend behind the fixed global player, hiding the
             Repository / Documentation / user-menu items when
             the page is shorter than the viewport. We override
             the max-h with the same --player-height variable
             the main content uses, so the sidebar's scroll
             container is sized to `viewport − player − 1 rem`
             and its bottom nav items stay above the bar. The
             `!` prefix wins over the flux-emitted `max-h-dvh`
             regardless of utility-emission order. The fallback
             6 rem mirrors the main-content fallback so first
             paint is consistent. --}}
        <flux:sidebar sticky collapsible="mobile" class="!max-h-[calc(100dvh-var(--player-height,6rem)-1rem)] border-e border-zinc-200 bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900">
            <flux:sidebar.header>
                <x-app-logo :sidebar="true" href="{{ route('dashboard') }}" wire:navigate />
                <flux:sidebar.collapse class="lg:hidden" />
            </flux:sidebar.header>

            <livewire:team-switcher />

            <flux:sidebar.nav>
                <flux:sidebar.group :heading="__('Platform')" class="grid">
                    <flux:sidebar.item icon="home" :href="route('dashboard')" :current="request()->routeIs('dashboard')" wire:navigate>
                        {{ __('Dashboard') }}
                    </flux:sidebar.item>
                </flux:sidebar.group>

                <flux:sidebar.group :heading="__('Music')" class="grid">
                    <flux:sidebar.item icon="musical-note" :href="route('stream.index')" :current="request()->routeIs('stream.index', 'home')" wire:navigate>
                        {{ __('Stream') }}
                    </flux:sidebar.item>

                    <flux:sidebar.item icon="arrow-up-tray" :href="route('tracks.upload')" :current="request()->routeIs('tracks.upload')" wire:navigate>
                        {{ __('Upload') }}
                    </flux:sidebar.item>

                    @auth
                        <flux:sidebar.item icon="user" :href="route('profile.show', ['user' => auth()->user()->username])" :current="request()->routeIs('profile.show') && request()->route('user') === auth()->user()->username" wire:navigate>
                            {{ __('My profile') }}
                        </flux:sidebar.item>

                        <flux:sidebar.group expandable :heading="__('Library')" class="grid">
                            <flux:sidebar.item icon="queue-list" :href="route('library.tracks')" :current="request()->routeIs('library.tracks')" wire:navigate>
                                {{ __('Tracks') }}
                            </flux:sidebar.item>
                            <flux:sidebar.item icon="heart" :href="route('library.likes')" :current="request()->routeIs('library.likes')" wire:navigate>
                                {{ __('Likes') }}
                            </flux:sidebar.item>
                            <flux:sidebar.item icon="rectangle-stack" :href="route('library.playlists')" :current="request()->routeIs('library.playlists')" wire:navigate>
                                {{ __('Playlists') }}
                            </flux:sidebar.item>
                        </flux:sidebar.group>
                    @endauth
                </flux:sidebar.group>
            </flux:sidebar.nav>

            <flux:spacer />

            <flux:sidebar.nav>
                <flux:sidebar.item icon="folder-git-2" href="https://github.com/laravel/livewire-starter-kit" target="_blank">
                    {{ __('Repository') }}
                </flux:sidebar.item>

                <flux:sidebar.item icon="book-open-text" href="https://laravel.com/docs/starter-kits#livewire" target="_blank">
                    {{ __('Documentation') }}
                </flux:sidebar.item>
            </flux:sidebar.nav>

            <x-desktop-user-menu class="hidden lg:block" :name="auth()->user()->name" />
        </flux:sidebar>

        <!-- Mobile User Menu -->
        <flux:header class="lg:hidden">
            <flux:sidebar.toggle class="lg:hidden" icon="bars-2" inset="left" />

            <flux:spacer />

            <flux:dropdown position="top" align="end">
                <flux:profile
                    :initials="auth()->user()->initials()"
                    icon-trailing="chevron-down"
                />

                <flux:menu>
                    <flux:menu.radio.group>
                        <div class="p-0 text-sm font-normal">
                            <div class="flex items-center gap-2 px-1 py-1.5 text-start text-sm">
                                <flux:avatar
                                    :name="auth()->user()->name"
                                    :initials="auth()->user()->initials()"
                                />

                                <div class="grid flex-1 text-start text-sm leading-tight">
                                    <flux:heading class="truncate">{{ auth()->user()->name }}</flux:heading>
                                    <flux:text class="truncate">{{ auth()->user()->email }}</flux:text>
                                </div>
                            </div>
                        </div>
                    </flux:menu.radio.group>

                    <flux:menu.separator />

                    <flux:menu.radio.group>
                        <flux:menu.item :href="route('profile.edit')" icon="cog" wire:navigate>
                            {{ __('Settings') }}
                        </flux:menu.item>
                    </flux:menu.radio.group>

                    <flux:menu.separator />

                    <form method="POST" action="{{ route('logout') }}" class="w-full">
                        @csrf
                        <flux:menu.item
                            as="button"
                            type="submit"
                            icon="arrow-right-start-on-rectangle"
                            class="w-full cursor-pointer"
                            data-test="logout-button"
                        >
                            {{ __('Log out') }}
                        </flux:menu.item>
                    </form>
                </flux:menu>
            </flux:dropdown>
        </flux:header>

        {{ $slot }}

        <livewire:create-team-modal />

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts
    </body>
</html>
