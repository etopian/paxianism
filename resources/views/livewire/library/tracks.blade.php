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

    @if (! $this->tracks->isEmpty())
        <div class="space-y-2" data-test="library-tracks-grid">
            @foreach ($this->tracks as $track)
                <x-track-card-soundcloud :track="$track" :show-uploader="false" />
            @endforeach
        </div>

        <div class="mt-4">
            {{ $this->tracks->links() }}
        </div>
    @endif
</div>