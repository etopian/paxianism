<x-layouts::app.sidebar :title="$title ?? null">
    <flux:main class="pb-24">
        {{ $slot }}
    </flux:main>

    @persist('player')
        <livewire:player.global-player />
    @endpersist
</x-layouts::app.sidebar>
