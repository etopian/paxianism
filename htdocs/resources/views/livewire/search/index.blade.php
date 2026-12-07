<div class="mx-auto w-full max-w-[1240px] space-y-6">
    <header>
        <h1 class="text-2xl font-semibold">
            @if (trim($query) === '')
                {{ __('Search') }}
            @else
                {{ __('Results for') }} "{{ $query }}"
            @endif
        </h1>
    </header>

    @if (trim($query) === '')
        <p class="rounded-lg border border-dashed border-zinc-300 p-8 text-center text-sm text-zinc-500 dark:border-zinc-700 dark:text-zinc-400">
            {{ __('Type something in the search bar to find tracks, people, and tags.') }}
        </p>
    @else
        @if ($this->tracks->isEmpty() && $this->personas->isEmpty() && $this->playlists->isEmpty() && $this->tags->isEmpty())
            <p class="rounded-lg border border-dashed border-zinc-300 p-8 text-center text-sm text-zinc-500 dark:border-zinc-700 dark:text-zinc-400">
                {{ __('No matches.') }}
            </p>
        @endif

        @if ($this->tracks->isNotEmpty())
            <section class="space-y-2">
                <x-section-heading icon="musical-note">{{ __('Tracks') }} <span class="text-zinc-300">&middot;</span> <span class="text-zinc-300">{{ $this->tracks->count() }}</span></x-section-heading>
                <div class="space-y-2" data-test="search-tracks">
                    @foreach ($this->tracks as $track)
                        <x-track-card-soundcloud :track="$track" />
                    @endforeach
                </div>
            </section>
        @endif

        @if ($this->personas->isNotEmpty())
            <section class="space-y-2">
                <x-section-heading icon="users">{{ __('Personas') }} <span class="text-zinc-300">&middot;</span> <span class="text-zinc-300">{{ $this->personas->count() }}</span></x-section-heading>
                <ul class="grid grid-cols-1 gap-1 sm:grid-cols-2" data-test="search-users">
                    @foreach ($this->personas as $persona)
                        <li class="flex items-center gap-3 rounded-md p-2 transition hover:bg-zinc-50 dark:hover:bg-zinc-800/50">
                            @if ($persona->avatar_path)
                                <img src="{{ \App\Support\StorageUrl::public($persona->avatar_path, $persona->avatarVersion()) }}" alt="{{ $persona->name }}" class="h-10 w-10 rounded-full object-cover" />
                            @else
                                <div class="flex h-10 w-10 items-center justify-center rounded-full bg-rose-500 text-sm font-medium text-white">{{ $persona->initials() }}</div>
                            @endif
                            <div class="min-w-0 flex-1">
                                <a href="/p/{{ $persona->slug }}" wire:navigate class="truncate text-sm font-medium hover:underline">{{ $persona->name }}</a>
                                <p class="truncate text-xs text-zinc-500 dark:text-zinc-400">{{ $persona->type->label() }}</p>
                            </div>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        @if ($this->playlists->isNotEmpty())
            <section class="space-y-2">
                <x-section-heading icon="rectangle-stack">{{ __('Playlists') }} <span class="text-zinc-300">&middot;</span> <span class="text-zinc-300">{{ $this->playlists->count() }}</span></x-section-heading>
                <ul class="grid grid-cols-1 gap-1 sm:grid-cols-2" data-test="search-playlists">
                    @foreach ($this->playlists as $playlist)
                        <li class="flex items-center gap-3 rounded-md p-2 transition hover:bg-zinc-50 dark:hover:bg-zinc-800/50">
                            @if ($playlist->banner_path)
                                <img src="{{ \App\Support\StorageUrl::public($playlist->banner_path, $playlist->updated_at?->timestamp) }}" alt="{{ $playlist->title }}" class="h-10 w-10 rounded object-cover" />
                            @else
                                <div class="flex h-10 w-10 items-center justify-center rounded bg-zinc-200 text-xs font-medium text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300">{{ \Illuminate\Support\Str::limit($playlist->title, 2, '') }}</div>
                            @endif
                            <div class="min-w-0 flex-1">
                                <a href="{{ route($playlist->is_album ? 'albums.show' : 'playlists.show', ['persona' => $playlist->persona->slug, 'playlist' => $playlist->slug]) }}" wire:navigate class="truncate text-sm font-medium hover:underline">{{ $playlist->title }}</a>
                                <p class="truncate text-xs text-zinc-500 dark:text-zinc-400">{{ $playlist->is_album ? __('Album') : __('Playlist') }}</p>
                            </div>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        @if ($this->tags->isNotEmpty())
            <section class="space-y-2">
                <x-section-heading icon="tag">{{ __('Tags') }}</x-section-heading>
                <div class="flex flex-wrap gap-2" data-test="search-tags">
                    @foreach ($this->tags as $tag)
                        <a
                            href="/tags/{{ $tag }}"
                            wire:navigate
                            class="rounded-full bg-zinc-100 px-3 py-1 text-sm text-zinc-700 hover:bg-zinc-200 dark:bg-zinc-800 dark:text-zinc-300 dark:hover:bg-zinc-700"
                        >#{{ $tag }}</a>
                    @endforeach
                </div>
            </section>
        @endif
    @endif
</div>