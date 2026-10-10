<x-layouts::app.sidebar :title="$title ?? null">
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
    <flux:main class="pb-[calc(var(--player-height,6rem)+1rem)]">
        {{ $slot }}
    </flux:main>

    @persist('player')
        <livewire:player.global-player />
    @endpersist
</x-layouts::app.sidebar>
