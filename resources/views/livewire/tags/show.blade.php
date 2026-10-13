<div class="mx-auto w-full max-w-[1240px] space-y-4">
    <header>
        <h1 class="text-2xl font-semibold">
            <span class="text-zinc-500">#</span>{{ $tag }}
        </h1>
        <p class="text-sm text-zinc-500 dark:text-zinc-400">
            {{ $this->tracks->total() }} {{ __('tracks') }}
        </p>
    </header>

    @if ($this->tracks->isEmpty())
        <p class="rounded-lg border border-dashed border-zinc-300 p-8 text-center text-sm text-zinc-500 dark:border-zinc-700 dark:text-zinc-400">
            {{ __('No public tracks tagged with this yet.') }}
        </p>
    @else
        <div class="grid grid-cols-1 gap-1 sm:grid-cols-2" data-test="tag-tracks">
            @foreach ($this->tracks as $track)
                <x-track-card :track="$track" />
            @endforeach
        </div>

        <div class="mt-4">
            {{ $this->tracks->links() }}
        </div>
    @endif
</div>