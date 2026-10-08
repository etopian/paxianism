<div class="mx-auto max-w-4xl space-y-6">
    <header class="space-y-1">
        <div class="flex items-start justify-between gap-4">
            <div>
                <h1 class="truncate text-2xl font-semibold">{{ $playlist->title }}</h1>
                <p class="text-sm text-zinc-500 dark:text-zinc-400">
                    {{ __('By') }}
                    <a href="/u/{{ $playlist->user->username }}" class="font-medium underline" wire:navigate>{{ $playlist->user->name }}</a>
                    · {{ $playlist->tracks_count }} {{ __('tracks') }}
                    @if (! $playlist->is_public)
                        · <span class="text-amber-600 dark:text-amber-400">{{ __('Private') }}</span>
                    @endif
                </p>
            </div>
            @if ($isOwner)
                <a
                    href="{{ route('playlists.edit', ['playlist' => $playlist->slug]) }}"
                    wire:navigate
                    class="inline-flex items-center gap-1.5 rounded-md border border-zinc-200 px-3 py-1.5 text-sm font-medium hover:bg-zinc-50 dark:border-zinc-700 dark:hover:bg-zinc-800"
                >{{ __('Edit') }}</a>
            @endif
        </div>
        @if ($playlist->description)
            <p class="text-sm text-zinc-700 dark:text-zinc-300">{{ $playlist->description }}</p>
        @endif
    </header>

    <section class="space-y-2">
        @if ($this->tracks->isEmpty())
            <p class="rounded-lg border border-dashed border-zinc-300 p-8 text-center text-sm text-zinc-500 dark:border-zinc-700 dark:text-zinc-400">
                @if ($isOwner)
                    {{ __('This playlist is empty. Add some tracks from the ') }}<a href="{{ route('stream.index') }}" wire:navigate class="font-medium underline">{{ __('stream') }}</a>.
                @else
                    {{ __('This playlist is empty.') }}
                @endif
            </p>
        @else
            <ul class="space-y-1" data-test="playlist-tracks">
                @foreach ($this->tracks as $track)
                    <li class="flex items-center gap-2">
                        <x-track-card :track="$track" />
                        @if ($isOwner)
                            <button
                                type="button"
                                wire:click="removeTrack({{ $track->id }})"
                                wire:confirm="{{ __('Remove this track from the playlist?') }}"
                                class="shrink-0 rounded-md p-2 text-zinc-500 hover:bg-zinc-100 hover:text-rose-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-rose-500 dark:hover:bg-zinc-800"
                                aria-label="{{ __('Remove from playlist') }}"
                                data-test="playlist-remove-track"
                            >
                                <flux:icon.x-mark class="h-4 w-4" />
                            </button>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
</div>