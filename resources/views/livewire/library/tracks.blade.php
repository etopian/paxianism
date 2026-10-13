<div class="mx-auto w-full max-w-[1240px] space-y-4">
    <header class="flex items-baseline justify-between">
        <h1 class="text-2xl font-semibold">{{ __('Your tracks') }}</h1>
        <a
            href="{{ route('tracks.upload') }}"
            wire:navigate
            class="inline-flex items-center gap-2 rounded-md bg-zinc-900 px-3 py-1.5 text-sm font-medium text-white hover:bg-zinc-700 dark:bg-white dark:text-zinc-900 dark:hover:bg-zinc-200"
        >
            <flux:icon.plus class="h-4 w-4" />
            {{ __('Upload') }}
        </a>
    </header>

    @if ($this->tracks->isEmpty())
        <p class="rounded-lg border border-dashed border-zinc-300 p-8 text-center text-sm text-zinc-500 dark:border-zinc-700 dark:text-zinc-400">
            {{ __("You haven't uploaded anything yet.") }}
            <a href="{{ route('tracks.upload') }}" wire:navigate class="font-medium underline">
                {{ __('Upload your first track') }}
            </a>
        </p>
    @else
        <div class="grid grid-cols-1 gap-1 sm:grid-cols-2" data-test="library-tracks-grid">
            @foreach ($this->tracks as $track)
                <x-track-card :track="$track" :show-uploader="false" />
            @endforeach
        </div>

        <div class="mt-4">
            {{ $this->tracks->links() }}
        </div>
    @endif
</div>