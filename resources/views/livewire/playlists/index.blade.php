<div class="mx-auto w-full max-w-[1240px] space-y-4">
    <header class="flex flex-wrap items-baseline justify-between gap-3">
        <h1 class="text-2xl font-semibold">{{ __('Your playlists') }}</h1>
        <div class="flex items-center gap-2">
            {{-- The albums live on their own profile tab. --}}
            <a
                href="{{ route('persona.show', ['persona' => \App\Support\ActingPersona::current()?->slug, 'tab' => 'albums']) }}"
                wire:navigate
                class="inline-flex items-center gap-2 rounded-md border border-zinc-200 px-3 py-1.5 text-sm font-medium text-zinc-700 hover:bg-zinc-50 dark:border-zinc-700 dark:text-zinc-200 dark:hover:bg-zinc-800"
                data-test="library-albums-link"
            >
                <flux:icon.musical-note class="h-4 w-4" />
                {{ __('Your albums') }}
            </a>
            <a
                href="{{ route('playlists.create') }}"
                wire:navigate
                class="inline-flex items-center gap-2 rounded-md bg-zinc-900 px-3 py-1.5 text-sm font-medium text-white hover:bg-zinc-700 dark:bg-white dark:text-zinc-900 dark:hover:bg-zinc-200"
            >
                <flux:icon.plus class="h-4 w-4" />
                {{ __('New playlist') }}
            </a>
        </div>
    </header>

    @if ($this->playlists->isEmpty())
        <p class="rounded-lg border border-dashed border-zinc-300 p-8 text-center text-sm text-zinc-500 dark:border-zinc-700 dark:text-zinc-400">
            {{ __("You haven't created any playlists yet.") }}
            <a href="{{ route('playlists.create') }}" wire:navigate class="font-medium underline">{{ __('Create your first playlist') }}</a>
        </p>
    @else
        <ul class="grid grid-cols-1 gap-1 sm:grid-cols-2" data-test="playlists-grid">
            @foreach ($this->playlists as $playlist)
                <li class="flex items-center gap-3 rounded-md p-2 transition hover:bg-zinc-50 dark:hover:bg-zinc-800/50">
                    <div class="flex h-12 w-12 shrink-0 items-center justify-center rounded bg-rose-500 text-white">
                        <flux:icon.queue-list class="h-6 w-6" />
                    </div>
                    <div class="min-w-0 flex-1">
                        <a
                            href="{{ route('playlists.show', ['persona' => $playlist->persona->slug, 'playlist' => $playlist->slug]) }}"
                            wire:navigate
                            class="truncate text-sm font-medium hover:underline"
                        >{{ $playlist->title }}</a>
                        <p class="truncate text-xs text-zinc-500 dark:text-zinc-400">
                            {{ $playlist->tracks_count }} {{ __('tracks') }}
                            @if (! $playlist->is_public)
                                · <span class="text-amber-600 dark:text-amber-400">{{ __('Private') }}</span>
                            @endif
                        </p>
                    </div>
                </li>
            @endforeach
        </ul>

        <div class="mt-4">
            {{ $this->playlists->links() }}
        </div>
    @endif
</div>