<x-layouts::app.sidebar :title="$title ?? null">
    <flux:main>
        {{ $slot }}
    </flux:main>

    <livewire:player.global-player />
</x-layouts::app.sidebar>
