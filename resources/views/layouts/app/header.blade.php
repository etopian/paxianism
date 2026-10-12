<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-white dark:bg-zinc-800">
        {{-- The top navigation bar.
             Pass the `sticky` prop ONLY on the upload page (a tall
             form — without a sticky top bar the user has to scroll
             all the way back up to reach Stream / Upload / Library
             while filling in fields). The flux:header stub
             (resources/views/flux/header.blade.php) reacts to the
             prop by injecting `x-data` and `x-bind:style` so the
             element is pinned via `position: sticky; top: 0` with
             its actual `offsetTop`. Other pages keep the header in
             normal document flow — there the bar scrolls off with
             the page, which is the more common pattern (keeps the
             visible content area larger on long streams / profiles).
             If sticky-on-upload needs to be extended to other routes
             in future, swap the `request()->routeIs()` call for
             an array of route names or a dedicated layout
             attribute. --}}
        <flux:header
            container
            :sticky="request()->routeIs('tracks.upload')"
            class="min-h-14 border-b border-zinc-200 bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900"
        >
            <flux:sidebar.toggle class="lg:hidden mr-2" icon="bars-2" inset="left" />

            <x-app-logo href="{{ route('dashboard') }}" wire:navigate />

            <flux:navbar class="-mb-px max-lg:hidden">
                <flux:navbar.item icon="layout-grid" :href="route('dashboard')" :current="request()->routeIs('dashboard')" wire:navigate>
                    {{ __('Dashboard') }}
                </flux:navbar.item>
                <flux:navbar.item icon="musical-note" :href="route('stream.index')" :current="request()->routeIs('stream.index', 'home')" wire:navigate>
                    {{ __('Stream') }}
                </flux:navbar.item>
                <flux:navbar.item icon="arrow-up-tray" :href="route('tracks.upload')" :current="request()->routeIs('tracks.upload')" wire:navigate>
                    {{ __('Upload') }}
                </flux:navbar.item>

                @auth
                    <flux:dropdown position="bottom" align="start">
                        <flux:navbar.item icon="rectangle-stack" :label="__('Library')" />
                        <flux:menu>
                            <flux:menu.item icon="queue-list" :href="route('library.tracks')" :current="request()->routeIs('library.tracks')" wire:navigate>
                                {{ __('Tracks') }}
                            </flux:menu.item>
                            <flux:menu.item icon="heart" :href="route('library.likes')" :current="request()->routeIs('library.likes')" wire:navigate>
                                {{ __('Likes') }}
                            </flux:menu.item>
                            <flux:menu.item icon="rectangle-stack" :href="route('library.playlists')" :current="request()->routeIs('library.playlists')" wire:navigate>
                                {{ __('Playlists') }}
                            </flux:menu.item>
                        </flux:menu>
                    </flux:dropdown>
                @endauth
            </flux:navbar>

            <flux:spacer />

            <flux:navbar class="me-1.5 space-x-0.5 rtl:space-x-reverse py-0!">
                <flux:tooltip :content="__('Search')" position="bottom">
                    <flux:navbar.item class="!h-10 [&>div>svg]:size-5" icon="magnifying-glass" href="#" :label="__('Search')" />
                </flux:tooltip>
                <flux:tooltip :content="__('Repository')" position="bottom">
                    <flux:navbar.item
                        class="h-10 max-lg:hidden [&>div>svg]:size-5"
                        icon="folder-git-2"
                        href="https://github.com/laravel/livewire-starter-kit"
                        target="_blank"
                        :label="__('Repository')"
                    />
                </flux:tooltip>
                <flux:tooltip :content="__('Documentation')" position="bottom">
                    <flux:navbar.item
                        class="h-10 max-lg:hidden [&>div>svg]:size-5"
                        icon="book-open-text"
                        href="https://laravel.com/docs/starter-kits#livewire"
                        target="_blank"
                        :label="__('Documentation')"
                    />
                </flux:tooltip>
            </flux:navbar>

            <x-desktop-user-menu :showTeam="false" />

            <div class="max-lg:hidden">
                <livewire:team-switcher />
            </div>
        </flux:header>

        <!-- Mobile Menu -->
        <flux:sidebar collapsible="mobile" sticky class="lg:hidden border-e border-zinc-200 bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900">
            <flux:sidebar.header>
                <x-app-logo :sidebar="true" href="{{ route('dashboard') }}" wire:navigate />
                <flux:sidebar.collapse class="in-data-flux-sidebar-on-desktop:not-in-data-flux-sidebar-collapsed-desktop:-mr-2" />
            </flux:sidebar.header>

            <livewire:team-switcher />

            <flux:sidebar.nav>
                <flux:sidebar.group :heading="__('Platform')">
                    <flux:sidebar.item icon="layout-grid" :href="route('dashboard')" :current="request()->routeIs('dashboard')" wire:navigate>
                        {{ __('Dashboard')  }}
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
        </flux:sidebar>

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
