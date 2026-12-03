<div>
    @guest
        <section
            class="mb-8 overflow-hidden rounded-2xl bg-gradient-to-br from-rose-500 via-rose-600 to-zinc-900 px-6 py-10 text-white shadow-lg sm:px-10 sm:py-14"
            data-test="stream-hero"
        >
            <div class="max-w-2xl">
                <h1 class="text-3xl font-bold sm:text-4xl">{{ __('Listen now') }}</h1>
                <p class="mt-2 text-rose-50/90">
                    {{ __('Discover tracks from independent artists around the world. Upload your own, follow creators, and build your library.') }}
                </p>
                <div class="mt-6 flex flex-wrap gap-2">
                    <a
                        href="{{ route('register') }}"
                        wire:navigate
                        class="inline-flex items-center gap-2 rounded-md bg-white px-4 py-2 text-sm font-medium text-rose-600 hover:bg-rose-50"
                    >
                        {{ __('Create account') }}
                    </a>
                    <a
                        href="{{ route('login') }}"
                        wire:navigate
                        class="inline-flex items-center gap-2 rounded-md border border-white/30 bg-white/10 px-4 py-2 text-sm font-medium text-white hover:bg-white/20"
                    >
                        {{ __('Log in') }}
                    </a>
                </div>
            </div>
        </section>
    @endguest

    <section class="space-y-4">
        <header class="flex items-baseline justify-between">
            <h2 class="text-xl font-semibold">
                {{ $showsPromotedOnly ? __('Featured tracks') : __('Latest tracks') }}
            </h2>
            <span class="text-sm text-zinc-500 dark:text-zinc-400">
                {{ $this->tracks->total() }} {{ __('tracks') }}
            </span>
        </header>

        @if ($this->tracks->isEmpty())
            <p class="rounded-lg border border-dashed border-zinc-300 p-8 text-center text-sm text-zinc-500 dark:border-zinc-700 dark:text-zinc-400"
                data-test="stream-empty"
            >
                @if ($showsPromotedOnly)
                    {{ __('No featured tracks yet. Check back soon.') }}
                @else
                    {{ __('No tracks yet. Be the first to upload.') }}
                @endif
            </p>
        @else
            <div
                class="space-y-2"
                data-test="stream-grid"
                wire:loading.class="opacity-60"
                wire:target="gotoPage, nextPage, previousPage"
            >
                @foreach ($this->tracks as $track)
                    <x-track-card-soundcloud :track="$track" />
                @endforeach
            </div>

            <div class="mt-6">
                {{ $this->tracks->links() }}
            </div>
        @endif
    </section>
</div>