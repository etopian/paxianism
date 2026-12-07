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
            <span class="hidden text-base font-semibold md:inline">{{ config('app.name', 'Paxianism') }}</span>
        </a>

        {{-- Primary navigation. Labels collapse to icons on small
             screens; the links themselves are always present, so no
             destination is hidden behind the overflow popup.

             The "persona" entry is special: it points at the
             account's OWN public page -- the persona it is acting
             as right now -- so its href carries that persona's
             slug and its tooltip names that persona. It is skipped
             when the account has no active persona. --}}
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
                    class="flex items-center gap-1.5 rounded-md px-2 py-1.5 text-sm text-zinc-600 hover:bg-zinc-100 dark:text-zinc-300 dark:hover:bg-zinc-800"
                    data-test="header-nav-{{ $item['key'] }}"
                >
                    <flux:icon :icon="$item['icon']" class="size-4 shrink-0" />
                    {{-- Every menu item shows its LABEL as the visible
                         text (the label is what the menu contract
                         promises). The persona entry names the
                         persona it points at in its tooltip and in
                         the screen-reader label on the narrow
                         screens, where there is no room for a
                         second word. --}}
                    <span class="hidden md:inline">{{ __($item['label']) }}</span>
                    <span class="sr-only md:hidden">
                        {{ $activePersona !== null
                            ? __(':label: :persona', ['label' => __($item['label']), 'persona' => $activePersona->name])
                            : __($item['label']) }}
                    </span>
                </a>
            @endforeach
        </nav>

        <div class="flex-1"></div>

        {{-- Search. A real GET form (so the query string is
             shareable and the browser can restore it) on wider
             screens; a link to the search page on small ones. --}}
        <form
            method="GET"
            action="{{ route('search.index') }}"
            role="search"
            class="hidden sm:block"
        >
            <label for="site-search" class="sr-only">{{ __('Search') }}</label>
            <input
                id="site-search"
                name="q"
                type="search"
                value="{{ request('q') }}"
                placeholder="{{ __('Search') }}"
                class="w-28 rounded-md border border-zinc-200 bg-white px-2 py-1.5 text-sm focus:w-44 focus:border-zinc-400 focus:outline-none dark:border-zinc-700 dark:bg-zinc-800 sm:w-44"
                data-test="site-search-input"
            />
        </form>
        <a
            href="{{ route('search.index') }}"
            wire:navigate
            class="inline-flex h-8 w-8 items-center justify-center rounded-md text-zinc-600 hover:bg-zinc-100 sm:hidden dark:text-zinc-300 dark:hover:bg-zinc-800"
            aria-label="{{ __('Search') }}"
            data-test="header-search-link"
        >
            <flux:icon name="magnifying-glass" class="size-5" />
        </a>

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
        @persist('appearance-toggle')
            <x-appearance-toggle />
        @endpersist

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
                <flux:icon.megaphone class="size-5" />
            </a>

            <a
                href="{{ route('login') }}"
                wire:navigate
                class="rounded-md px-2 py-1.5 text-sm text-zinc-600 hover:bg-zinc-100 dark:text-zinc-300 dark:hover:bg-zinc-800"
                data-test="header-login-link"
            >{{ __('Log in') }}</a>
            <a
                href="{{ route('register') }}"
                wire:navigate
                class="rounded-md bg-zinc-900 px-3 py-1.5 text-sm text-white hover:bg-zinc-700 dark:bg-white dark:text-zinc-900 dark:hover:bg-zinc-200"
                data-test="header-register-link"
            >{{ __('Sign up') }}</a>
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
