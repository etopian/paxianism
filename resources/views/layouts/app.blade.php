<x-layouts::app.sidebar :title="$title ?? null">
    <flux:main class="pb-24">
        {{ $slot }}
    </flux:main>

    <livewire:player.global-player />
</x-layouts::app.sidebar>
