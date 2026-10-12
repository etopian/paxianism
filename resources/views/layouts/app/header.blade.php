<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-white dark:bg-zinc-800">
        {{-- The top navigation bar.
             Pass the `sticky` prop ONLY on the upload page (a tall
             form -- without a sticky top bar the user has to scroll
             all the way back up to reach Stream / Upload / Library
             while filling in fields). The flux:header stub
             (resources/views/flux/header.blade.php) reacts to the
             prop by injecting `x-data` and `x-bind:style` so the
             element is pinned via `position: sticky; top: 0` with
             its actual `offsetTop`. Other pages keep the header in
             normal document flow -- there the bar scrolls off with
             the page, which is the more common pattern (keeps the
             visible content area larger on long streams / profiles).
             If sticky-on-upload needs to be extended to other routes
             in future, swap the `request()->routeIs()` call for
             an array of route names or a dedicated layout
             attribute.

             The menu items themselves come from
             App\Navigation\MainMenu -- one spec, two render paths
             (desktop navbar below, mobile sidebar further down).
             Editing MainMenu::appItems() is the only thing
             required to add / remove / reorder entries. --}}
        <flux:header
            container
            :sticky="request()->routeIs('tracks.upload')"
            class="min-h-14 border-b border-zinc-200 bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900"
        >
            <flux:sidebar.toggle class="lg:hidden mr-2" icon="bars-2" inset="left" />

            <x-app-logo href="{{ route('dashboard') }}" wire:navigate />

            <flux:navbar class="-mb-px max-lg:hidden">
                @foreach (\App\Navigation\MainMenu::appItems() as $item)
                    @continue(empty($item['children']) && empty($item['route']) && empty($item['external']))
                    @if (! empty($item['children']))
                        {{-- Library / dropdown trigger. The label is
                             rendered in the slot (the Flux navbar.item
                             stub reads `$slot`, not a `:label` prop),
                             and the trigger stays as an icon-only
                             button on desktop so the navbar doesn't
                             duplicate the "Library" text alongside the
                             other items' labels. --}}
                        <flux:dropdown position="bottom" align="start">
                            <flux:navbar.item icon="{{ $item['icon'] }}" />
                            <flux:menu>
                                @foreach ($item['children'] as $child)
                                    <flux:menu.item
                                        icon="{{ $child['icon'] }}"
                                        :href="route($child['route'])"
                                        :current="request()->routeIs($child['route'])"
                                        wire:navigate
                                    >
                                        {{ __($child['label']) }}
                                    </flux:menu.item>
                                @endforeach
                            </flux:menu>
                        </flux:dropdown>
                    @elseif (! empty($item['external']))
                        {{-- External items (Repository, Documentation):
                             open in a new tab. No wire:navigate --
                             Livewire's router would try to handle a
                             same-origin external link and fail. --}}
                        <flux:navbar.item
                            icon="{{ $item['icon'] }}"
                            href="{{ $item['external'] }}"
                            target="_blank"
                            class="max-lg:hidden"
                        >{{ __($item['label']) }}</flux:navbar.item>
                    @else
                        {{-- Internal items: wire:navigate for SPA-style
                             transitions, current-route check for the
                             "active" underline. The label goes in the
                             slot; passing it as a `:label` prop would
                             be dropped into the HTML attribute bag and
                             never rendered (the Flux stub reads the
                             slot, not `:label`). --}}
                        <flux:navbar.item
                            icon="{{ $item['icon'] }}"
                            :href="route($item['route'])"
                            :current="! empty($item['routes'])
                                ? request()->routeIs(...$item['routes'])
                                : request()->routeIs($item['route'])"
                            wire:navigate
                            class="max-lg:hidden"
                        >{{ __($item['label']) }}</flux:navbar.item>
                    @endif
                @endforeach
            </flux:navbar>

            <flux:spacer />

            <flux:navbar class="me-1.5 space-x-0.5 rtl:space-x-reverse py-0!">
                {{-- Search / Repository / Documentation tooltips on
                     the right side of the desktop bar. The Search
                     entry is the only one that is NOT a
                     MainMenu::appItems() entry today, because it
                     has no route (placeholder). The other two come
                     from MainMenu. --}}
                <flux:tooltip :content="__('Search')" position="bottom">
                    <flux:navbar.item class="!h-10 [&>div>svg]:size-5" icon="magnifying-glass" href="#" :label="__('Search')" />
                </flux:tooltip>
                @foreach (\App\Navigation\MainMenu::appItems() as $item)
                    @if (! empty($item['external']))
                        <flux:tooltip :content="__($item['label'])" position="bottom">
                            <flux:navbar.item
                                class="h-10 max-lg:hidden [&>div>svg]:size-5"
                                icon="{{ $item['icon'] }}"
                                href="{{ $item['external'] }}"
                                target="_blank"
                            >{{ __($item['label']) }}</flux:navbar.item>
                        </flux:tooltip>
                    @endif
                @endforeach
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
                    @foreach (\App\Navigation\MainMenu::appItems() as $item)
                        @continue(empty($item['children']) && empty($item['route']) && empty($item['external']))
                        @if (! empty($item['children']))
                            <flux:sidebar.group expandable :heading="__($item['label'])" class="grid">
                                @foreach ($item['children'] as $child)
                                    <flux:sidebar.item
                                        icon="{{ $child['icon'] }}"
                                        :href="route($child['route'])"
                                        :current="request()->routeIs($child['route'])"
                                        wire:navigate
                                    >
                                        {{ __($child['label']) }}
                                    </flux:sidebar.item>
                                @endforeach
                            </flux:sidebar.group>
                        @elseif (! empty($item['external']))
                            {{-- External items (Repository, Documentation)
                                 go in the sidebar footer below. The
                                 spec's `external` key is the single
                                 signal the renderer uses to route
                                 them there. --}}
                        @else
                            <flux:sidebar.item
                                icon="{{ $item['icon'] }}"
                                :href="route($item['route'])"
                                :current="! empty($item['routes'])
                                    ? request()->routeIs(...$item['routes'])
                                    : request()->routeIs($item['route'])"
                                wire:navigate
                            >
                                {{ __($item['label']) }}
                            </flux:sidebar.item>
                        @endif
                    @endforeach
                </flux:sidebar.group>

                @auth
                    {{-- "My profile" is authed-only and routes off the
                         current user's username; it's NOT in the
                         MainMenu spec because its href depends on
                         the authed user. Kept inline so the
                         dependency on auth()->user() is visible
                         at the call site. --}}
                    <flux:sidebar.item
                        icon="user"
                        :href="route('profile.show', ['user' => auth()->user()->username])"
                        :current="request()->routeIs('profile.show') && request()->route('user') === auth()->user()->username"
                        wire:navigate
                    >
                        {{ __('My profile') }}
                    </flux:sidebar.item>
                @endauth
            </flux:sidebar.nav>

            <flux:spacer />

            <flux:sidebar.nav>
                @foreach (\App\Navigation\MainMenu::appItems() as $item)
                    @if (! empty($item['external']))
                        <flux:sidebar.item
                            icon="{{ $item['icon'] }}"
                            href="{{ $item['external'] }}"
                            target="_blank"
                        >
                            {{ __($item['label']) }}
                        </flux:sidebar.item>
                    @endif
                @endforeach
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
