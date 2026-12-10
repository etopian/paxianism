{{-- The ONE app header.

     Every layout (public landing pages, the team-scoped in-app
     pages, the auth pages) renders this component, so there is a
     single navigation bar in the product instead of two hand-rolled
     ones that drifted apart.

     Layout of the bar:

         [logo + name] [primary items] ...... [search] [theme] [account]

     "Primary" items are the destinations people use most (Stream,
     Communities, Upload) and stay visible in the bar. Everything
     else (Dashboard, the Library pages, Notifications, Settings,
     Log out) lives in the "More" popup next to the avatar -- see
     `App\Livewire\Header\OverflowMenu`.

     Which items are primary and which are overflow is NOT decided
     here: `App\Navigation\MainMenu` is the single source of truth
     and tags every item with a `placement`.

     The header is SOLID (an opaque background, no backdrop blur) so
     long pages scrolling under it never bleed through. It is also
     sticky, so the navigation stays reachable while scrolling a
     long track list or comment thread.

     The `[grid-area:header]` class is not decoration. Flux turns
     any element that has a direct `flux:main` child into a CSS
     grid with named areas ("header header header" / "sidebar main
     aside" / ...). The in-app layout renders a `flux:main`, so
     the BODY becomes that grid -- and a grid item that does not
     declare an area is auto-placed, which pushed the header into
     the sidebar column and squeezed the page content into the
     right-hand `main` column. Declaring the area puts the header
     back on the top row. On the public landing layout there is no
     `flux:main`, so the body is not a grid and the class is
     ignored.

     Responsive behaviour: below the `md` breakpoint the primary
     items collapse to icons only, and the search box collapses to a
     link to the search page (which has its own input). That keeps
     the bar on one line at 375 px without duplicating the nav --
     every destination is still reachable exactly once. --}}
@props([
    // The team switcher only makes sense on the team-scoped
    // in-app pages, so it is opt-in.
    'showTeamSwitcher' => false,
])

@php
    $authenticated = auth()->check();
@endphp
<header
    class="sticky top-0 z-40 [grid-area:header] border-b border-zinc-200 bg-white dark:border-zinc-800 dark:bg-[#191919]"
    data-test="app-header"
    @if ($authenticated)
        {{-- The subscription hook for the account's own broadcast
             channel (`users.{id}`): the server announces every new
             notification there and the header's bell (and the
             messages icon) re-read their counts. ONE marker per
             page -- the JS module subscribes once. A guest gets no
             marker, so a guest never opens a socket. --}}
        data-broadcast-user="{{ auth()->id() }}"
    @endif
>
    {{-- The impersonation banner. It is INSIDE the header (so it
         sticks to the top of the viewport) and it is the only
         thing that tells the signed-in administrator that they are
         not in their own account -- without it, an administrator
         who is debugging somebody else's profile could act (and
         upload, like, comment) as that account without noticing.

         The "stop" button is a POST form: leaving the
         impersonation changes the session. --}}
    @if (is_impersonating())
        <div
            class="flex flex-wrap items-center justify-center gap-2 bg-amber-400 px-4 py-1.5 text-xs font-medium text-zinc-900"
            data-test="impersonation-banner"
        >
            <flux:icon.user-circle class="h-4 w-4" />
            <span>
                {{ __('You are signed in as :name.', ['name' => auth()->user()->name]) }}
            </span>
            <form method="POST" action="{{ route('impersonate.leave') }}" class="inline-flex">
                @csrf
                <button
                    type="submit"
                    class="inline-flex items-center gap-1 rounded-md bg-zinc-900 px-2 py-0.5 font-semibold text-white transition hover:bg-zinc-700"
                    data-test="impersonation-stop"
                >
                    <flux:icon.x-mark class="h-3 w-3" />
                    {{ __('Stop impersonating') }}
                </button>
            </form>
        </div>
    @endif

    <div class="mx-auto flex h-14 w-full max-w-[1240px] items-center gap-1 px-4 sm:gap-2">

        {{-- Brand. The dove mark plus the site name. --}}
        <a
            href="{{ route('home') }}"
            wire:navigate
            class="flex shrink-0 items-center gap-2 pe-1"
            data-test="header-brand"
        >
            <x-app-logo-icon class="size-7 object-contain" />
            <span class="hidden text-[1.3rem] leading-7 font-semibold md:inline">{{ config('app.name', 'Paxianism') }}</span>
        </a>

        {{-- Primary navigation. Labels collapse to icons on small
             screens; the links themselves are always present, so no
             destination is hidden behind the overflow popup.

             An item MAY point at the account's own public page
             (the persona it is acting as): its href then carries
             that persona's slug and its tooltip names the
             persona. No current item uses the mechanism -- the
             "Profile" bar entry was removed because the avatar
             popup already carries the persona's page ("View
             :persona") -- but the spec and the loop keep
             supporting it. --}}
        <nav class="flex items-center gap-0.5" data-test="landing-header-nav">
            @foreach (\App\Navigation\MainMenu::primaryItems() as $item)
                @continue(! \App\Navigation\MainMenu::isVisibleTo($item, $authenticated))

                @php
                    // The active persona, for the item that points
                    // at the account's own public page.
                    $activePersona = \App\Navigation\MainMenu::needsActivePersona($item) && $authenticated
                        ? auth()->user()->activePersona()
                        : null;
                @endphp

                @continue(\App\Navigation\MainMenu::needsActivePersona($item) && $activePersona === null)

                @php
                    $href = $activePersona !== null
                        ? route($item['route'], ['persona' => $activePersona])
                        : route($item['route']);

                    // The persona's own page is current when that
                    // persona's page is the one being viewed.
                    $isCurrent = $activePersona !== null
                        ? request()->routeIs('persona.show')
                            && request()->route('persona')?->slug === $activePersona->slug
                        : \App\Navigation\MainMenu::isCurrent($item);
                @endphp

                <a
                    href="{{ $href }}"
                    wire:navigate
                    @if ($isCurrent) aria-current="page" @endif
                    @if ($activePersona !== null) title="{{ __('View :persona', ['persona' => $activePersona->name]) }}" @endif
                    class="flex items-center gap-1.5 rounded-md px-2 py-1.5 text-[1.1375rem] leading-5 text-zinc-600 hover:bg-zinc-100 dark:text-zinc-300 dark:hover:bg-zinc-800"
                    data-test="header-nav-{{ $item['key'] }}"
                >
                    {{-- The icon is 30% bigger below `lg` -- that is
                         where the label is hidden and the icon IS
                         the whole button; the labelled desktop row
                         keeps the quiet size-4 glyph. --}}
                    <flux:icon :icon="$item['icon']" class="size-[1.3rem] lg:size-4 shrink-0" />
                    {{-- Every menu item shows its LABEL as the visible
                         text (the label is what the menu contract
                         promises). The persona entry names the
                         persona it points at in its tooltip and in
                         the screen-reader label on the narrow
                         screens, where there is no room for a
                         second word. --}}
                    <span class="hidden lg:inline">{{ __($item['label']) }}</span>
                    <span class="sr-only lg:hidden">
                        {{ $activePersona !== null
                            ? __(':label: :persona', ['label' => __($item['label']), 'persona' => $activePersona->name])
                            : __($item['label']) }}
                    </span>
                </a>
            @endforeach
        </nav>

        <div class="flex-1"></div>

        {{-- Search. ONE magnifying-glass button on every screen
             (with a tooltip -- it is icon-only). It dispatches the
             `header-search` window event; the quick-search modal
             (`livewire:search.search-modal`, mounted next to the
             lyrics / share modals) listens for it and opens itself
             -- the same wire protocol the auth modal uses. The
             results render INSIDE the modal, so a search never
             leaves the page. --}}
        <button
            type="button"
            class="inline-flex h-8 w-8 items-center justify-center rounded-md text-zinc-600 hover:bg-zinc-100 dark:text-zinc-300 dark:hover:bg-zinc-800"
            x-data
            x-on:click="$dispatch('header-search')"
            title="{{ __('Search') }}"
            aria-label="{{ __('Search') }}"
            data-test="header-search-button"
        >
            <flux:icon name="magnifying-glass" class="size-[1.625rem] lg:size-5" />
        </button>

        {{-- Notifications. The bell lights up (rose) while there
             are unread notifications, and opens a dropdown with
             the most recent ones plus a link to the notifications
             page. Like the messages icon it polls in the
             background, so a notification that arrives on another
             page lights the bell up without a reload. --}}
        @auth
            <livewire:notifications.bell />
        @endauth

        {{-- Messages. The badge counts the messages the user has
             not read yet (the `cmgmyr/messenger` package tracks
             that per participant). It is always visible in the bar
             -- unlike the account menu, an unread message is
             something the user has to act on.

             The icon is a Livewire component because it polls in
             the background: when a new message arrives while the
             user is on another page, the badge updates and a
             notification pops up under the icon. --}}
        @auth
            <livewire:messages.icon />
        @endauth

        {{-- Dark / light mode toggle. Persisted across
             `wire:navigate` transitions so the button (and the
             MutationObserver it owns) survives a page change. --}}
        {{-- Dark / light mode toggle. On MOBILE (signed-in) it
             lives in the account popup instead -- the bar has no
             room for it next to the icons -- so for an authed user
             the bar instance is hidden below `md` and the popup
             carries its own row (overflow-menu). For a GUEST the
             bar toggle stays at every width: a guest has no
             popup. The element stays IN THE DOM at every width
             (the MutationObserver it owns keeps working); only
             the display switches. --}}
        <div class="{{ $authenticated ? 'hidden md:block' : '' }}">
            @persist('appearance-toggle')
                <x-appearance-toggle />
            @endpersist
        </div>

        @if ($showTeamSwitcher)
            {{-- The current team. Hidden on the narrowest screens
                 because the button carries the team NAME and the
                 bar does not have room for it there -- the team
                 switcher is a niche feature, the navigation is
                 not. --}}
            <div class="hidden sm:block">
                <livewire:team-switcher />
            </div>
        @endif

        @auth
            {{-- The overflow popup: everything that is not a
                 primary destination. It is a Livewire component so
                 a persona switch re-renders it in place. --}}
            <livewire:header.overflow-menu />
        @else
            {{-- The front page's HERO banner. A visitor can dismiss
                 it (the decision lives in the local storage), so
                 once it is gone this little button brings it back.
                 It is only rendered for GUESTS -- a signed-in user
                 never sees the hero at all, so the button would
                 have nothing to restore.

                 The button is a LINK to the front page: on the front
                 page it only restores the banner, and from any
                 other page it takes the visitor there as well. The
                 state travels through the `streamHero` Alpine
                 store (resources/js/hero-banner.js), which the
                 banner itself reads. --}}
            <a
                href="{{ route('home') }}"
                wire:navigate
                x-on:click="$store.streamHero.restore()"
                x-show="$store.streamHero.dismissed"
                x-cloak
                x-transition:enter="transition ease-out duration-300"
                x-transition:enter-start="opacity-0 scale-90"
                x-transition:enter-end="opacity-100 scale-100"
                x-transition:leave="transition ease-in duration-200"
                x-transition:leave-start="opacity-100 scale-100"
                x-transition:leave-end="opacity-0 scale-90"
                class="inline-flex h-8 w-8 items-center justify-center rounded-md text-zinc-600 transition hover:bg-zinc-100 dark:text-zinc-300 dark:hover:bg-zinc-800"
                title="{{ __('Show the banner again') }}"
                aria-label="{{ __('Show the banner again') }}"
                data-test="header-show-hero"
            >
                <flux:icon.megaphone class="size-[1.625rem] lg:size-5" />
            </a>

            {{-- One "Account" button instead of two links. A guest
                 who clicks it gets the "sign in to continue" modal
                 (the same dialog every guest-gated control opens):
                 the delegated listener in auth-required.js turns the
                 click into the `auth-required` window event and the
                 modal -- mounted on the landing layout -- opens
                 itself. No wire:click on purpose: a guest's click
                 must not reach the server. --}}
            <button
                type="button"
                class="inline-flex items-center gap-1.5 rounded-md bg-zinc-900 px-2 py-1.5 text-[1.1375rem] leading-5 text-white hover:bg-zinc-700 dark:bg-white dark:text-zinc-900 dark:hover:bg-zinc-200 md:px-3"
                data-auth-required=""
                data-test="header-account-button"
            >
                <flux:icon.user-circle class="size-[1.3rem] lg:size-4 shrink-0" />
                {{-- Icon-only below the `lg` breakpoint (the same
                     pattern the primary nav items use): the visible
                     label collapses, the screen-reader label stays. --}}
                <span class="hidden lg:inline">{{ __('Account') }}</span>
                <span class="sr-only lg:hidden">{{ __('Account') }}</span>
            </button>
        @endauth
    </div>

    {{-- The "acting as" banner. It lives INSIDE the header, so it
         is a full-width strip directly under the navigation bar on
         EVERY page -- the public ones and the in-app ones alike.

         It used to be a SIBLING of the header, rendered by each
         layout. That put it in the wrong place on the in-app
         pages: the body there is a Flux grid (it has a
         `<flux:main>` child), so a grid item that declares no area
         is auto-placed -- and the banner landed in the SIDEBAR
         column, squeezed into a narrow strip beside the content
         (and inside the admin panel's side panel). Inside the
         header it inherits the header's `[grid-area:header]` area
         and spans the whole row.

         The header's own bottom border separates the banner from
         the page, so the banner does not draw a border of its own. --}}
    {{-- It is a Livewire component so a persona switch (a Livewire
         action on the personas page) updates the strip in place --
         no refresh needed. --}}
    <livewire:personas.banner />
</header>
