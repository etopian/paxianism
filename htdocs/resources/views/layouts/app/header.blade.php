<!DOCTYPE html>
{{-- The `class` attribute is rendered from the
     `paxianism-appearance` cookie (a mirror of the
     visitor's saved choice, see
     `App\Support\Appearance`), NOT hardcoded:
     hardcoding `class="dark"` would force dark
     mode for users who picked light.

     It has to be server-rendered at all: Livewire's
     `wire:navigate` swap syncs the <html> element's
     attributes from the page it fetches, and the
     `dark` class is added by JavaScript at runtime
     -- so the fetched page's <html> tag would carry
     no class attribute and Livewire would REMOVE
     the live `dark` class for the duration of the
     swap. The new content is inserted (and
     style-computed) inside that window, so it
     briefly paints in light mode: a white flash
     over the page and the cards' borders animating
     back to dark.

     The inline @fluxAppearance script in
     `resources/views/partials/head.blade.php`
     still sets the class BEFORE the body paints
     (from `localStorage['flux.appearance']`, or the
     system preference for first-time visitors), so
     there is no flash on a full page load. --}}
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="{{ \App\Support\Appearance::htmlClass() }}">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-white dark:bg-[#191919]">
        {{-- The ONE header. The in-app layout and the public
             landing layout render the SAME component
             (`resources/views/components/app-header.blade.php`),
             so the navigation, the search box, the theme toggle
             and the "More" popup are identical everywhere.

             There is no second, mobile-only navigation drawer:
             the bar itself carries the primary destinations
             (as icons on narrow screens) and everything else is
             one tap away in the overflow popup. That keeps a
             single source of navigation truth in the product and
             stops the two surfaces from drifting apart. --}}
        <x-app-header show-team-switcher />

        {{-- The page content. `layouts/app.blade.php` already
             wraps the slot in a <flux:main> (with the player-bar
             padding), so the slot is rendered as-is here --
             wrapping it in a second <flux:main> would nest two
             grid-area:main boxes and collapse the content. --}}
        {{ $slot }}

        {{-- The fixed-position global player. It is mounted HERE
             and only here: the in-app layout used to mount a
             second copy inside its <flux:main> slot, which
             rendered TWO players on every in-app page -- two
             WaveSurfer instances playing the same audio twice,
             and two "Up next" panels stacked on top of each
             other. The public landing layout mounts its own
             copy (`layouts/landing.blade.php`), so there is
             exactly one player per page.

             It sits outside the <flux:main> grid area on
             purpose: the bar is `position: fixed`, so it must
             not be a grid item of the Flux body grid. --}}
        @persist('player')
            <livewire:player.global-player />
        @endpersist

        <livewire:create-team-modal />

        {{-- "Post to community" modal mounted at the
             layout level so the three-dot menu on any
             track card (Stream, Profile, Library, etc.)
             can open it. The component is a top-level
             Livewire component that listens for a
             `post-track-to-community` window event
             dispatched by the track card's "Post to
             community" item. --}}
        <livewire:communities.post-track-to-community-modal />

        {{-- The lyrics modal. Mounted at the layout level so
             the "Lyrics" button on the track page AND the one
             on any track card (stream, profile, playlist, ...)
             can open it from any page. --}}
        <livewire:tracks.lyrics-modal />

        {{-- The quick-search modal. The header's magnifying glass
             dispatches the `header-search` window event and THIS
             component opens: the results render in the modal, so a
             search never leaves the page. Mounted on BOTH layouts
             -- the search button is on every screen, for guests
             and signed-in users alike. --}}
        <livewire:search.search-modal />

        {{-- The share modal. Same story: the "Share" button on
             the track page AND the one on any track card open
             it from anywhere. --}}
        <livewire:tracks.share-modal />

        {{-- The "add to playlist" modal. Mounted at the layout
             level so the kebab menu on any track card (Stream,
             Profile, Library, a playlist, the search results,
             ...) can open it. It listens for a
             `show-track-playlist` window event dispatched by the
             card's "Add to playlist" item. --}}
        <livewire:playlists.add-track-modal />

        {{-- The "add as related track" modal. Same story as the
             "add to playlist" one above: the kebab menu on any
             track card opens it. It listens for a
             `show-track-related` window event dispatched by the
             card's "Add as related track" item. --}}
        <livewire:tracks.related-track-modal />

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        {{-- The "copied to the clipboard" confirmation. It is a
             CLIENT side message (only the browser can write to
             the clipboard), so it listens for the `app:copied`
             window event the copy helper dispatches. --}}
        <x-copy-toast />

        {{-- The cover LIGHTBOX: the track card's cover and the
             track page's hero open the full cover in it. It is
             ONE per page -- the plugin uses the element with the
             id `lightbox-covers` instead of injecting its own
             markup (see the component for why). --}}
        <x-lightbox />

        @fluxScripts
    </body>
</html>
