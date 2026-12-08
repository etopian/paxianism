<div x-on:header-search.window="$wire.show()">
    <flux:modal wire:model="open" class="w-full max-w-lg" data-test="search-modal">
        <div class="space-y-4">
            <flux:heading>{{ __('Search') }}</flux:heading>

            <input
                id="quick-search"
                wire:model.live.debounce.400ms="q"
                type="search"
                placeholder="{{ __('Search') }}"
                autofocus
                autocomplete="off"
                class="w-full rounded-md border border-zinc-200 bg-white px-2 py-1.5 text-[1.1375rem] focus:border-zinc-400 focus:outline-none dark:border-zinc-700 dark:bg-zinc-800"
                data-test="search-modal-input"
            />

            <div class="max-h-96 overflow-y-auto" wire:loading.class="opacity-60" wire:target="q">
                @if (trim($q) === '')
                    <p class="rounded-lg border border-dashed border-zinc-300 p-6 text-center text-sm text-zinc-500 dark:border-zinc-700 dark:text-zinc-400" data-test="search-modal-hint">
                        {{ __('Type to find tracks, people, and playlists.') }}
                    </p>
                @elseif (! $this->hasResults())
                    <p class="rounded-lg border border-dashed border-zinc-300 p-6 text-center text-sm text-zinc-500 dark:border-zinc-700 dark:text-zinc-400" data-test="search-modal-no-results">
                        {{ __('No matches.') }}
                    </p>
                @else
                    @if ($this->tracks->isNotEmpty())
                        <section class="mb-4">
                            <p class="mb-1 text-xs font-semibold uppercase tracking-wide text-zinc-500 dark:text-zinc-400">{{ __('Tracks') }}</p>
                            <ul class="space-y-1" data-test="search-modal-tracks">
                                @foreach ($this->tracks as $track)
                                    <li>
                                        <a
                                            href="{{ $this->trackUrlFor($track) }}"
                                            wire:navigate
                                            class="flex items-center gap-3 rounded-md p-2 transition hover:bg-zinc-50 dark:hover:bg-zinc-800/50"
                                        >
                                            @if ($track->cover_image_path)
                                                <img src="{{ \App\Support\StorageUrl::public($track->cover_image_path) }}" alt="{{ $track->title }}" class="h-10 w-10 shrink-0 rounded object-cover" />
                                            @else
                                                <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded bg-zinc-200 text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300">
                                                    <flux:icon.musical-note class="size-4" />
                                                </div>
                                            @endif
                                            <div class="min-w-0 flex-1">
                                                <p class="truncate text-sm font-medium">{{ $track->title }}</p>
                                                <p class="truncate text-xs text-zinc-500 dark:text-zinc-400">{{ $track->displayArtist() }}</p>
                                            </div>
                                        </a>
                                    </li>
                                @endforeach
                            </ul>
                        </section>
                    @endif

                    @if ($this->personas->isNotEmpty())
                        <section class="mb-4">
                            <p class="mb-1 text-xs font-semibold uppercase tracking-wide text-zinc-500 dark:text-zinc-400">{{ __('Personas') }}</p>
                            <ul class="space-y-1" data-test="search-modal-personas">
                                @foreach ($this->personas as $persona)
                                    <li>
                                        <a
                                            href="{{ route('persona.show', ['persona' => $persona->slug]) }}"
                                            wire:navigate
                                            class="flex items-center gap-3 rounded-md p-2 transition hover:bg-zinc-50 dark:hover:bg-zinc-800/50"
                                        >
                                            @if ($persona->avatar_path)
                                                <img src="{{ \App\Support\StorageUrl::public($persona->avatar_path, $persona->avatarVersion()) }}" alt="{{ $persona->name }}" class="h-10 w-10 rounded-full object-cover" />
                                            @else
                                                <div class="flex h-10 w-10 items-center justify-center rounded-full bg-rose-500 text-sm font-medium text-white">{{ $persona->initials() }}</div>
                                            @endif
                                            <div class="min-w-0 flex-1">
                                                <p class="truncate text-sm font-medium">{{ $persona->name }}</p>
                                                <p class="truncate text-xs text-zinc-500 dark:text-zinc-400">{{ $persona->type->label() }}</p>
                                            </div>
                                        </a>
                                    </li>
                                @endforeach
                            </ul>
                        </section>
                    @endif

                    @if ($this->playlists->isNotEmpty())
                        <section class="mb-4">
                            <p class="mb-1 text-xs font-semibold uppercase tracking-wide text-zinc-500 dark:text-zinc-400">{{ __('Playlists') }}</p>
                            <ul class="space-y-1" data-test="search-modal-playlists">
                                @foreach ($this->playlists as $playlist)
                                    <li>
                                        <a
                                            href="{{ route($playlist->is_album ? 'albums.show' : 'playlists.show', ['persona' => $playlist->persona->slug, 'playlist' => $playlist->slug]) }}"
                                            wire:navigate
                                            class="flex items-center gap-3 rounded-md p-2 transition hover:bg-zinc-50 dark:hover:bg-zinc-800/50"
                                        >
                                            @if ($playlist->banner_path)
                                                <img src="{{ \App\Support\StorageUrl::public($playlist->banner_path, $playlist->updated_at?->timestamp) }}" alt="{{ $playlist->title }}" class="h-10 w-10 shrink-0 rounded object-cover" />
                                            @else
                                                <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded bg-zinc-200 text-xs font-medium text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300">{{ \Illuminate\Support\Str::limit($playlist->title, 2, '') }}</div>
                                            @endif
                                            <div class="min-w-0 flex-1">
                                                <p class="truncate text-sm font-medium">{{ $playlist->title }}</p>
                                                <p class="truncate text-xs text-zinc-500 dark:text-zinc-400">{{ $playlist->is_album ? __('Album') : __('Playlist') }}</p>
                                            </div>
                                        </a>
                                    </li>
                                @endforeach
                            </ul>
                        </section>
                    @endif

                    <a
                        href="{{ $this->seeAllUrl() }}"
                        wire:navigate
                        class="block rounded-md p-2 text-center text-sm font-medium text-rose-600 hover:bg-zinc-50 dark:text-rose-400 dark:hover:bg-zinc-800/50"
                        data-test="search-modal-see-all"
                    >{{ __('See all results') }}</a>
                @endif
            </div>
        </div>
    </flux:modal>
</div>
