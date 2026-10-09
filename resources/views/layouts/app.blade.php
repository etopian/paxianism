<x-layouts::app.sidebar :title="$title ?? null">
    {{-- pb-32 reserves enough vertical space below the content
         for the fixed-position global player (which is ~76 px
         tall: 1 px border + 12 px py-3 + 40 px content + 12 px
         py-3 + ~10 px safety margin) so the last row of the
         content is never hidden behind it. --}}
    <flux:main class="pb-32">
        {{ $slot }}
    </flux:main>

    @persist('player')
        <livewire:player.global-player />
    @endpersist
</x-layouts::app.sidebar>
