<div class="mx-auto w-full max-w-[1240px] space-y-4">
    <header>
        <h1 class="text-2xl font-semibold">{{ __('Your likes') }}</h1>
    </header>

    @if ($this->tracks->isEmpty())
        <p class="rounded-lg border border-dashed border-zinc-300 p-8 text-center text-sm text-zinc-500 dark:border-zinc-700 dark:text-zinc-400">
            {{ __("You haven't liked anything yet.") }}
            <a href="{{ route('stream.index') }}" wire:navigate class="font-medium underline">
                {{ __('Discover tracks') }}
            </a>
        </p>
    @else
        <div class="grid grid-cols-1 gap-1 sm:grid-cols-2" data-test="library-likes-grid">
            @foreach ($this->tracks as $track)
                <x-track-card :track="$track" />
            @endforeach
        </div>

        <div class="mt-4">
            {{ $this->tracks->links() }}
        </div>
    @endif
</div>