<div class="mx-auto w-full max-w-[1240px] space-y-6">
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
                <div class="flex shrink-0 items-center gap-2">
                    <flux:modal.trigger name="add-track">
                        <flux:button
                            variant="primary"
                            icon="plus"
                            data-test="playlist-add-track"
                        >{{ __('Add track') }}</flux:button>
                    </flux:modal.trigger>

                    <a
                        href="{{ route('playlists.edit', ['playlist' => $playlist->slug]) }}"
                        wire:navigate
                        class="inline-flex items-center gap-1.5 rounded-md border border-zinc-200 px-3 py-1.5 text-sm font-medium hover:bg-zinc-50 dark:border-zinc-700 dark:hover:bg-zinc-800"
                    >{{ __('Edit details') }}</a>
                </div>
            @endif
        </div>
        @if ($playlist->description)
            <p class="text-sm text-zinc-700 dark:text-zinc-300">{{ $playlist->description }}</p>
        @endif
    </header>

    <section class="space-y-2">
        @if ($this->tracks->isEmpty())
            <p
                class="rounded-lg border border-dashed border-zinc-300 p-8 text-center text-sm text-zinc-500 dark:border-zinc-700 dark:text-zinc-400"
                data-test="playlist-empty-state"
            >
                @if ($isOwner)
                    {{ __('This playlist is empty. Click "Add track" to find public tracks.') }}
                @else
                    {{ __('This playlist is empty.') }}
                @endif
            </p>
        @else
            <ul class="space-y-2" data-test="playlist-tracks">
                @foreach ($this->tracks as $track)
                    <li class="flex items-center gap-2">
                        <div class="min-w-0 flex-1">
                            <x-track-card-soundcloud :track="$track" />
                        </div>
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


@if ($isOwner)
    <flux:modal
        name="add-track"
        focusable
        class="relative max-w-lg"
        data-test="add-track-modal"
    >
        {{-- Close button stays in the top-right corner --}}
        <div class="absolute right-4 top-4 z-20">
            <flux:modal.close>
                <flux:button
                    variant="filled"
                    type="button"
                    size="sm"
                >
                    {{ __('Close') }}
                </flux:button>
            </flux:modal.close>
        </div>

        {{-- Keep modal content below the close button --}}
        <div class="space-y-4 pt-10">
            <div>
                <flux:heading size="lg">
                    {{ __('Add a track') }}
                </flux:heading>

                <flux:subheading>
                    {{ __('Search public tracks by title.') }}
                </flux:subheading>
            </div>

            <flux:input
                wire:model.live.debounce.300ms="trackSearch"
                :label="__('Search')"
                type="search"
                placeholder="{{ __('Type a track title') }}"
                autofocus
                data-test="add-track-search"
            />

            @if (trim($trackSearch) === '')
                <p class="rounded-md border border-dashed border-zinc-300 p-4 text-center text-sm text-zinc-500 dark:border-zinc-700 dark:text-zinc-400">
                    {{ __('Start typing to find tracks.') }}
                </p>
            @elseif ($this->trackResults->isEmpty())
                <p
                    class="rounded-md border border-dashed border-zinc-300 p-4 text-center text-sm text-zinc-500 dark:border-zinc-700 dark:text-zinc-400"
                    data-test="add-track-no-results"
                >
                    {{ __('No public tracks match that title.') }}
                </p>
            @else
                <ul
                    class="max-h-80 space-y-1 overflow-y-auto"
                    data-test="add-track-results"
                >
                    @foreach ($this->trackResults as $track)
                        <li class="flex items-center gap-2">
                            <div class="min-w-0 flex-1">
                                <x-track-card-soundcloud
                                    :track="$track"
                                    :show-uploader="true"
                                />
                            </div>

                            <button
                                type="button"
                                wire:click="addTrack({{ $track->id }})"
                                class="shrink-0 rounded-md bg-zinc-900 px-3 py-1.5 text-xs font-medium text-white hover:bg-zinc-700 dark:bg-white dark:text-zinc-900 dark:hover:bg-zinc-200"
                                data-test="add-track-result-add"
                            >
                                {{ __('Add') }}
                            </button>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    </flux:modal>
@endif
</div>
