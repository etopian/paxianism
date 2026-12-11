<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="{{ \App\Support\Appearance::htmlClass() }}">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-white text-zinc-900 antialiased dark:bg-[#191919] dark:text-zinc-100">
        {{-- The ONE header. The public landing layout and the
             in-app layout render the same component, so the
             navigation can never drift apart between them. --}}
        <x-app-header />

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

        {{-- The "sign in to continue" modal. A guest who clicks a
             control that needs an account (the heart on a track
             card, the repost button, the follow button) gets this
             modal instead of a button that silently does nothing.
             It only lives on the PUBLIC layout: the in-app layout
             is behind `auth`, so a signed-in user never needs
             it. --}}
        <livewire:auth.auth-modal />

        {{-- The lyrics modal (see the in-app layout). --}}
        <livewire:tracks.lyrics-modal />

        {{-- The quick-search modal: the header's magnifying glass
             opens it on ANY page (see the in-app layout). --}}
        <livewire:search.search-modal />

        {{-- The share modal (see the in-app layout). --}}
        <livewire:tracks.share-modal />

        {{-- The "add to playlist" modal, mounted at the layout
             level so the kebab menu on any track card (Stream,
             Profile, Library, a playlist, the search results, ...)
             can open it. It listens for a `show-track-playlist`
             window event dispatched by the card's "Add to
             playlist" item. --}}
        <livewire:playlists.add-track-modal />

        {{-- The "add as related track" modal, mounted at the
             layout level too: the kebab menu on any track card
             (Stream, Profile, Library, a playlist, the search
             results, ...) can open it. It listens for a
             `show-track-related` window event dispatched by the
             card's "Add as related track" item. --}}
        <livewire:tracks.related-track-modal />

        {{-- The toast group. Flux renders the toasts here; the
             in-app layout has the same group. Without it, a
             `Flux::toast()` fired on a public page (the stream,
             a profile, ...) would have nowhere to render. --}}
        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        {{-- The "copied to the clipboard" confirmation (see the
             in-app layout). --}}
        <x-copy-toast />

        {{-- The cover LIGHTBOX (see the in-app layout). It is one
             per page -- the plugin looks for the element with the
             id `lightbox-covers` and uses it instead of injecting
             its own markup. --}}
        <x-lightbox />

        @fluxScripts
    </body>
</html>