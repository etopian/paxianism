<x-layouts::app.header :title="$title ?? null">
    {{-- The fixed-position global player is 48 px tall
         (h-12) plus a 1 px top border, so 49 px total. We
         reserve that much (plus 0.5 rem of visual breath)
         at the bottom of the main so the last row of
         content is never hidden behind it. The exact
         height is published at runtime as --player-height
         by the globalPlayer Alpine data (see
         resources/js/player/global-player.js
         _syncPlayerHeight). The fallback is 3 rem (48 px) —
         matches the h-12 bar so the first paint is already
         correctly padded before Alpine has a chance to
         publish the real value. --}}
    <flux:main class="pb-[calc(var(--player-height,3rem)+0.5rem)]">
        {{ $slot }}
    </flux:main>
    @persist('player')
        <livewire:player.global-player />
    @endpersist


</x-layouts::app.header>
