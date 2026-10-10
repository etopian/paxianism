<x-layouts::app.sidebar :title="$title ?? null">
    {{-- The fixed-position global player is ~76 px tall; we
         reserve that much (plus 1 rem of visual breath) at the
         bottom of the main so the last row of content is never
         hidden behind it. The exact height is published at
         runtime as --player-height by the globalPlayer Alpine
         data (see resources/js/player/global-player.js
         _syncPlayerHeight), with a 0px default when no track
         is loaded so the padding collapses to a normal 1 rem. --}}
    <flux:main class="pb-[calc(var(--player-height,0px)+1rem)]">
        {{ $slot }}
    </flux:main>

    @persist('player')
        <livewire:player.global-player />
    @endpersist
</x-layouts::app.sidebar>
